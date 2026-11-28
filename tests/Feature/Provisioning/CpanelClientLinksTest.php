<?php

namespace Tests\Feature\Provisioning;

use App\Actions\ServiceLifecycle;
use App\Enums\ServiceStatus;
use App\Enums\UserRole;
use App\Filament\Client\Resources\Services\Pages\ViewService;
use App\Filament\Resources\Services\Pages\EditService;
use App\Filament\Resources\Services\Pages\ListServices;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Provisioning\ProvisioningException;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\FakesPlesk;
use Tests\FakesWhm;
use Tests\TestCase;

/** The client area's links inside a client's cPanel (WHM integration links): on a new account, from Account and in bulk. */
class CpanelClientLinksTest extends TestCase
{
    use FakesPlesk, FakesWhm, RefreshDatabase;

    private ServiceLifecycle $lifecycle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeWhm();
        $this->lifecycle = app(ServiceLifecycle::class);
        config(['gaiacp.company.name' => 'Acme Hosting', 'gaiacp.support.client_tickets' => true]);
    }

    private function account(array $attributes = []): Service
    {
        $this->whmAccounts['maria'] = false;

        return Service::factory()->create(['username' => 'maria', 'domain' => 'maria.gr', ...$attributes]);
    }

    public function test_a_new_account_gets_the_links_in_the_clients_language(): void
    {
        $client = Client::factory()->create(['locale' => 'el']);
        $service = Service::factory()->for($client)->create(['status' => ServiceStatus::Pending, 'username' => null, 'domain' => 'shop.gr']);

        $this->lifecycle->create($service);

        $this->assertSame(['gaiacp' => 'Acme Hosting'], $this->whmLinkGroups['shop']);
        $links = $this->whmLinks['shop'];
        $this->assertSame(['gaiacp_notices', 'gaiacp_tickets', 'gaiacp_profile'], array_keys($links));

        $notices = $links['gaiacp_notices'];
        $this->assertSame('Ειδοποιήσεις πληρωμής', $notices['label']);
        $this->assertSame(route('filament.client.resources.payment-notices.index'), $notices['url']);
        $this->assertSame(['gaiacp', '1', 'billing', (string) $service->id], [$notices['group_id'], $notices['order'], $notices['implements'], $notices['subscriber_unique_id']]);
        $this->assertNotEmpty($notices['token']);
        $this->assertArrayNotHasKey('autologin_token_url', $notices);
        $this->assertSame(['support', route('filament.client.resources.tickets.create')], [$links['gaiacp_tickets']['implements'], $links['gaiacp_tickets']['url']]);
        $this->assertSame('customer_service', $links['gaiacp_profile']['implements']);

        $this->assertDatabaseHas('activity_logs', ['event' => 'account.client_links', 'service_id' => $service->id]);
    }

    public function test_no_links_when_the_setting_is_off(): void
    {
        config(['gaiacp.client_area.panel_links' => false]);
        $service = Service::factory()->create(['status' => ServiceStatus::Pending, 'username' => null, 'domain' => 'shop.gr']);

        $this->lifecycle->create($service);

        $this->assertNotContains('create_integration_link', $this->whmFunctions());
    }

    public function test_a_refused_link_never_undoes_the_account(): void
    {
        // A reseller login without "Manage cPanel Integration Links"
        $this->whmFailures['create_integration_group'] = 'Permission denied';
        $service = Service::factory()->create(['status' => ServiceStatus::Pending, 'username' => null, 'domain' => 'shop.gr']);

        $this->lifecycle->create($service);

        $this->assertSame(ServiceStatus::Active, $service->fresh()->status);
        $this->assertArrayHasKey('shop', $this->whmAccounts);
        $this->assertTrue(ActivityLog::query()->where('event', 'provisioning.failed')->where('description', 'like', 'account.client_links failed: WHM create_integration_group: Permission denied')->exists());
    }

    public function test_links_left_out_are_removed_and_the_others_replaced(): void
    {
        $service = $this->account();
        $this->lifecycle->linkClientArea($service);
        $this->assertArrayHasKey('gaiacp_tickets', $this->whmLinks['maria']);

        config(['gaiacp.support.client_tickets' => false, 'gaiacp.company.name' => 'Acme']);
        $labels = $this->lifecycle->linkClientArea($service);

        $this->assertSame(['gaiacp_notices', 'gaiacp_profile'], array_keys($this->whmLinks['maria']));
        $this->assertSame(['Payment notices', 'My profile'], $labels);
        $this->assertSame('Acme', $this->whmLinkGroups['maria']['gaiacp']);
    }

    public function test_upgrade_opens_the_package_change_on_the_service_page(): void
    {
        $basic = Product::factory()->create(['name' => 'Hosting Basic']);
        Product::factory()->priced(12000)->create(['name' => 'Hosting Pro', 'package' => 'pro']);
        $service = $this->account(['product_id' => $basic->id]);

        $this->lifecycle->linkClientArea($service);

        $this->assertSame(
            route('filament.client.resources.services.view', ['record' => $service, 'action' => 'requestUpgrade']),
            $this->whmLinks['maria']['gaiacp_upgrade']['url'],
        );

        // The client area opens the Upgrade / downgrade window straight away
        Filament::setCurrentPanel('client');
        $this->actingAs(User::factory()->create(['role' => UserRole::Client, 'client_id' => $service->client_id]), 'client');
        Livewire::withQueryParams(['action' => 'requestUpgrade'])
            ->test(ViewService::class, ['record' => $service->getRouteKey()])
            ->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'requestUpgrade');
    }

    public function test_only_for_accounts_on_a_panel_with_such_links(): void
    {
        $this->expectException(ProvisioningException::class);

        $this->lifecycle->linkClientArea($this->account(['status' => ServiceStatus::Terminated]));
    }

    public function test_plesk_has_no_such_links(): void
    {
        $this->fakePlesk();
        $service = Service::factory()->for(Server::factory()->plesk())->create(['username' => 'maria']);

        $this->assertFalse($this->lifecycle->linksClientArea($service));
        $this->assertTrue($this->lifecycle->linksClientArea($this->account()));
    }

    public function test_the_account_menu_adds_them(): void
    {
        $this->actingAs(User::factory()->create());
        $service = $this->account();

        Livewire::test(EditService::class, ['record' => $service->id])
            ->assertActionVisible('clientLinks')
            ->callAction('clientLinks')
            ->assertNotified(__('Links added'));
        $this->assertArrayHasKey('gaiacp_notices', $this->whmLinks['maria']);

        $this->whmFailures['create_integration_group'] = 'Permission denied';
        Livewire::test(EditService::class, ['record' => $service->id])
            ->callAction('clientLinks')
            ->assertNotified(__('Failed'));

        $service->update(['status' => ServiceStatus::Pending]);
        Livewire::test(EditService::class, ['record' => $service->id])->assertActionHidden('clientLinks');
    }

    public function test_the_bulk_action_skips_the_ones_it_cannot_apply_to(): void
    {
        $this->actingAs(User::factory()->create());
        $active = $this->account();
        $cancelled = Service::factory()->create(['status' => ServiceStatus::Cancelled, 'username' => 'old']);

        Livewire::test(ListServices::class)
            ->selectTableRecords([$active->id, $cancelled->id])
            ->callAction(TestAction::make('clientLinks')->table()->bulk());

        $this->assertArrayHasKey('maria', $this->whmLinks);
        $this->assertArrayNotHasKey('old', $this->whmLinks);
    }
}
