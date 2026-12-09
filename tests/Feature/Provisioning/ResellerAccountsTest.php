<?php

namespace Tests\Feature\Provisioning;

use App\Actions\ChangeProduct;
use App\Actions\CompareServerAccounts;
use App\Actions\ServiceLifecycle;
use App\Enums\ServiceStatus;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Services\Pages\CreateService;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Provisioning\AccountState;
use App\Provisioning\PackageOptions;
use App\Provisioning\ProvisioningException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\FakesDirectAdmin;
use Tests\FakesHestia;
use Tests\FakesPlesk;
use Tests\FakesWhm;
use Tests\TestCase;

/** A hosting service with `reseller` on is made a reseller on cPanel / WHM, Plesk and DirectAdmin. */
class ResellerAccountsTest extends TestCase
{
    use FakesDirectAdmin, FakesHestia, FakesPlesk, FakesWhm, RefreshDatabase;

    private ServiceLifecycle $lifecycle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lifecycle = app(ServiceLifecycle::class);
    }

    private function pending(Server $server, array $attributes = []): Service
    {
        return Service::factory()->for($server)->create([
            'client_id' => Client::factory()->create(['email' => 'maria@example.com'])->id,
            'status' => ServiceStatus::Pending,
            'domain' => 'agency.gr',
            'username' => null,
            'reseller' => true,
            ...$attributes,
        ]);
    }

    public function test_a_service_takes_reseller_and_its_privileges_from_its_product(): void
    {
        $product = Product::factory()->create(['reseller' => true, 'reseller_acl' => 'basic-reseller']);
        $plain = Product::factory()->create();

        $service = Service::factory()->create(['product_id' => $product->id]);
        $this->assertTrue($service->reseller);
        $this->assertSame('basic-reseller', $service->reseller_acl);

        $this->assertFalse(Service::factory()->create(['product_id' => $plain->id])->fresh()->reseller);
        // Set on the service itself, it stays
        $this->assertFalse(Service::factory()->create(['product_id' => $product->id, 'reseller' => false])->reseller);
    }

    public function test_cpanel_makes_a_reseller_with_its_privilege_list(): void
    {
        $this->fakeWhm();
        $server = Server::factory()->create();
        $service = $this->pending($server, ['package' => 'pro', 'reseller_acl' => 'basic-reseller']);

        $this->assertSame(['basic', 'pro'], PackageOptions::forServer($server->id, reseller: true));
        $this->assertSame(['basic-reseller', 'full'], PackageOptions::resellerPrivileges($server->id));

        $this->lifecycle->create($service);

        $service->refresh();
        $this->assertSame(ServiceStatus::Active, $service->status);
        $create = collect($this->whmCalls)->firstWhere(0, 'createacct')[1];
        $this->assertSame(['agency', 'pro', '1'], [$create['username'], $create['plan'], $create['reseller']]);
        $this->assertSame(['setupreseller', 'setacls'], array_values(array_intersect($this->whmFunctions(), ['setupreseller', 'setacls'])));
        $this->assertSame('basic-reseller', $this->whmResellers['agency']);
        $this->assertTrue(ActivityLog::where('description', 'Reseller account agency created on '.$server->name)->exists());

        // Its login opens WHM
        $this->assertStringContainsString(':2087/', $this->lifecycle->loginUrl($service, '203.0.113.9'));

        // A first try that made the account but failed on its privilege list is put right by the retry
        $this->whmResellers['agency'] = null;
        $service->update(['status' => ServiceStatus::Pending]);
        $this->lifecycle->create($service, sendWelcome: false);
        $this->assertSame('basic-reseller', $this->whmResellers['agency']);
        $this->assertCount(1, array_filter($this->whmFunctions(), fn ($function) => $function === 'createacct'));

        // Suspend and unsuspend act on the reseller and its accounts
        $this->lifecycle->suspend($service, 'Overdue');
        $this->assertContains('suspendreseller', $this->whmFunctions());
        $this->assertNotContains('suspendacct', $this->whmFunctions());
        $this->assertSame(ServiceStatus::Suspended, $service->refresh()->status);

        $this->lifecycle->unsuspend($service);
        $this->assertContains('unsuspendreseller', $this->whmFunctions());
        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);

        // A new privilege list goes with the package
        $service->reseller_acl = 'full';
        $this->lifecycle->changePackage($service, 'basic');
        $this->assertSame('full', $this->whmResellers['agency']);

        $this->lifecycle->terminate($service);
        $terminate = collect($this->whmCalls)->firstWhere(0, 'terminatereseller')[1];
        $this->assertSame(['agency', '1'], [$terminate['user'], $terminate['terminatereseller']]);
        $this->assertNotContains('removeacct', $this->whmFunctions());
        $this->assertArrayNotHasKey('agency', $this->whmAccounts);
    }

    public function test_a_plain_cpanel_account_does_not_become_a_reseller(): void
    {
        $this->fakeWhm();
        $service = $this->pending(Server::factory()->create(), ['reseller' => false]);

        $this->lifecycle->create($service);

        $this->assertArrayNotHasKey('reseller', collect($this->whmCalls)->firstWhere(0, 'createacct')[1]);
        $this->assertNotContains('setupreseller', $this->whmFunctions());
        $this->assertSame([], $this->whmResellers);
    }

    public function test_plesk_makes_a_reseller_from_a_reseller_plan(): void
    {
        $this->fakePlesk();
        $server = Server::factory()->plesk()->create();
        $service = $this->pending($server, ['package' => 'Reseller S']);

        $this->assertSame(['Reseller S', 'Reseller L'], PackageOptions::forServer($server->id, reseller: true));
        $this->assertSame([], PackageOptions::resellerPrivileges($server->id));

        $this->lifecycle->create($service);

        $service->refresh();
        $this->assertSame(ServiceStatus::Active, $service->status);
        $reseller = $this->pleskResellers[$service->username];
        $this->assertSame(['Reseller S', 'maria@example.com', $service->password], [$reseller['plan'], $reseller['email'], $reseller['passwd']]);
        // No customer or subscription of its own
        $this->assertSame([], $this->pleskCustomers);
        $this->assertSame([], $this->pleskWebspaces);

        // Created again (a retry after a timeout): its own reseller is found, nothing is added
        $this->lifecycle->create($service, sendWelcome: false);
        $this->assertSame(1, collect($this->pleskOperations())->filter(fn (string $op) => $op === 'reseller.add')->count());

        $this->lifecycle->suspend($service, 'Overdue');
        $this->assertSame(16, $this->pleskResellers[$service->username]['status']);
        $this->assertSame(AccountState::Suspended, $this->lifecycle->serverState($service, fresh: true));

        $this->lifecycle->unsuspend($service);
        $this->assertSame(0, $this->pleskResellers[$service->username]['status']);

        $this->lifecycle->changePassword($service, 'New-Pass-123');
        $this->assertSame('New-Pass-123', $this->pleskResellers[$service->username]['passwd']);

        $this->lifecycle->changePackage($service, 'Reseller L');
        $this->assertSame('Reseller L', $this->pleskResellers[$service->username]['plan']);

        $this->assertStringContainsString("-{$service->username}", $this->lifecycle->loginUrl($service, '203.0.113.9'));

        // Compare with the server finds it by its login
        $this->assertSame(1, app(CompareServerAccounts::class)->handle($server)['matching']);

        $this->expectException(ProvisioningException::class);
        try {
            $this->lifecycle->changePackage($service, 'No such plan');
        } finally {
            $this->lifecycle->terminate($service);
            $this->assertArrayNotHasKey($service->username, $this->pleskResellers);
        }
    }

    public function test_a_plesk_reseller_login_of_someone_else_is_not_taken_over(): void
    {
        $this->fakePlesk();
        $service = $this->pending(Server::factory()->plesk()->create(), ['package' => 'Reseller S', 'username' => 'agency']);
        $this->pleskResellers['agency'] = ['status' => 0, 'plan' => 'Reseller S', 'email' => 'other@example.com', 'passwd' => 'x', 'pname' => 'Other'];

        $this->expectException(ProvisioningException::class);
        $this->expectExceptionMessage('another Plesk reseller');

        try {
            $this->lifecycle->create($service);
        } finally {
            $this->assertSame(ServiceStatus::Pending, $service->refresh()->status);
        }
    }

    public function test_directadmin_makes_a_reseller_on_the_shared_ip(): void
    {
        $this->fakeDirectAdmin();
        $server = Server::factory()->directAdmin()->create(['hostname' => 'da.test']);
        $service = $this->pending($server, ['package' => 'reseller-s']);

        $this->assertSame(['reseller-s', 'reseller-l'], PackageOptions::forServer($server->id, reseller: true));

        $this->lifecycle->create($service);

        $service->refresh();
        $this->assertSame(ServiceStatus::Active, $service->status);
        [, , $params] = collect($this->daCalls)->firstWhere(0, 'ACCOUNT_RESELLER');
        $this->assertSame(['reseller-s', 'shared', 'agency.gr'], [$params['package'], $params['ip'], $params['domain']]);
        $this->assertNotContains('ACCOUNT_USER', $this->daCommands());
        $this->assertSame('reseller', $this->daUsers[$service->username]['usertype']);
        $this->assertSame(AccountState::Active, $this->lifecycle->serverState($service, fresh: true));

        $this->lifecycle->changePackage($service, 'reseller-l');
        $this->assertContains('MODIFY_RESELLER', $this->daCommands());
        $this->assertSame('reseller-l', $this->daUsers[$service->username]['package']);

        $this->lifecycle->suspend($service, 'Overdue');
        $this->assertSame('yes', $this->daUsers[$service->username]['suspended']);

        $this->assertSame(1, app(CompareServerAccounts::class)->handle($server)['matching'] + count(app(CompareServerAccounts::class)->handle($server)['different']));

        $this->lifecycle->terminate($service);
        $this->assertArrayNotHasKey($service->username, $this->daUsers);
    }

    public function test_a_panel_without_resellers_refuses_one(): void
    {
        $this->fakeHestia();
        $service = $this->pending(Server::factory()->hestia()->create());

        $this->assertSame([], PackageOptions::forServer($service->server_id, reseller: true));

        try {
            $this->lifecycle->create($service);
            $this->fail('A HestiaCP reseller was created.');
        } catch (ProvisioningException $e) {
            $this->assertStringContainsString("can't make reseller accounts", $e->getMessage());
        }

        $this->assertSame(ServiceStatus::Pending, $service->refresh()->status);
        $this->assertTrue(ActivityLog::where('event', 'provisioning.failed')->exists());
    }

    public function test_upgrades_move_only_between_reseller_products(): void
    {
        $reseller = Product::factory()->create(['reseller' => true, 'reseller_acl' => 'basic-reseller']);
        $biggerReseller = Product::factory()->create(['reseller' => true]);
        Product::factory()->create();

        $service = Service::factory()->create(['product_id' => $reseller->id]);

        $this->assertSame([$biggerReseller->id], ChangeProduct::products($service)->pluck('id')->all());
    }

    public function test_the_product_form_saves_a_reseller_product_with_its_privileges(): void
    {
        $this->fakeWhm();
        $this->actingAs(User::factory()->create());
        $server = Server::factory()->create();

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Reseller Start',
                'type' => 'hosting',
                'servers' => [$server->id],
                'reseller' => true,
            ])
            ->assertFormFieldVisible('reseller_acl')
            ->fillForm([
                'package' => 'pro',
                'reseller_acl' => 'full',
                'billing_cycle' => 'monthly',
                'prices.monthly.enabled' => true,
                'prices.monthly.price_cents' => '30',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::query()->where('name', 'Reseller Start')->sole();
        $this->assertSame([true, 'pro', 'full'], [$product->reseller, $product->package, $product->reseller_acl]);

        // A new service from it is a reseller too
        Livewire::test(CreateService::class)
            ->fillForm(['product_id' => $product->id])
            ->assertSchemaStateSet(['reseller' => true, 'reseller_acl' => 'full', 'package' => 'pro']);
    }

    public function test_a_product_of_another_type_is_never_a_reseller(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Care plan',
                'type' => 'hosting',
                'reseller' => true,
            ])
            ->fillForm([
                'type' => 'maintenance',
                'billing_cycle' => 'monthly',
                'prices.monthly.enabled' => true,
                'prices.monthly.price_cents' => '30',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertFalse(Product::query()->where('name', 'Care plan')->sole()->reseller);
    }
}
