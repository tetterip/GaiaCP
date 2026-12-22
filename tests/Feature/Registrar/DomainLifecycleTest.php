<?php

namespace Tests\Feature\Registrar;

use App\Actions\DomainLifecycle;
use App\Actions\RecordPayment;
use App\Actions\SetUpService;
use App\Console\Commands\SyncDomains;
use App\Enums\DomainRegistrationType;
use App\Enums\ServiceStatus;
use App\Filament\Resources\Services\Pages\EditService;
use App\Filament\Resources\Services\Pages\ListServices;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Domain;
use App\Models\Registrar;
use App\Models\Service;
use App\Models\User;
use App\Provisioning\ProvisioningException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\FakesRegistrar;
use Tests\Support\TestRegistrar\TestRegistrar;
use Tests\TestCase;

class DomainLifecycleTest extends TestCase
{
    use FakesRegistrar, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-09 10:00');
        $this->fakeRegistrar();
        config(['gaiacp.domains.nameservers' => ['ns1.host.gr', 'ns2.host.gr']]);
    }

    private function pendingDomain(DomainRegistrationType $type = DomainRegistrationType::Register, array $details = []): Service
    {
        $service = Service::factory()->domain()->create([
            'domain' => 'acme.gr',
            'status' => ServiceStatus::Pending,
            'start_date' => '2026-10-09',
            'next_due_date' => '2026-10-09',
        ]);
        $service->domainDetails()->create(['registration_type' => $type, ...$details]);

        return $service->refresh();
    }

    public function test_registering_a_pending_domain(): void
    {
        $service = $this->pendingDomain();

        app(DomainLifecycle::class)->activate($service);

        $this->assertSame([TestRegistrar::SYNC, TestRegistrar::REGISTER, TestRegistrar::SYNC, TestRegistrar::GET_NAMESERVERS], $this->registrarActions());
        $this->assertSame(['domain' => 'acme.gr', 'years' => '1', 'ns1' => 'ns1.host.gr', 'ns2' => 'ns2.host.gr', 'ns3' => '', 'ns4' => ''], array_intersect_key($this->registrarCalls[1][1], array_flip(['domain', 'years', 'ns1', 'ns2', 'ns3', 'ns4'])));
        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);
        $this->assertSame('2027-10-09', $service->domainDetails->expires_at->toDateString());
        $this->assertSame($this->testRegistrar->id, $service->domainDetails->registrar_id);
        // Read back at once, without waiting for Sync.
        $this->assertSame(['ns1.host.gr', 'ns2.host.gr'], $service->domainDetails->nameservers);
        $this->assertNotNull($service->domainDetails->last_synced_at);
        $this->assertTrue(ActivityLog::where('event', 'domain.registered')->exists());
    }

    public function test_a_failed_nameserver_read_after_registering_still_activates(): void
    {
        $service = $this->pendingDomain();
        $this->registrarFailures[TestRegistrar::GET_NAMESERVERS] = ['2400' => 'Command failed'];

        app(DomainLifecycle::class)->activate($service);

        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);
        $this->assertSame('2027-10-09', $service->domainDetails->expires_at->toDateString());
        $this->assertNull($service->domainDetails->nameservers);
    }

    public function test_the_domains_own_nameservers_win_over_the_defaults(): void
    {
        $service = $this->pendingDomain(details: ['nameservers' => ['NS1.Other.gr', 'ns2.other.gr']]);

        app(DomainLifecycle::class)->activate($service);

        $this->assertSame(['ns1.other.gr', 'ns2.other.gr'], $this->registrarDomains['acme.gr']['ns']);
    }

    public function test_a_retry_after_a_timeout_does_not_register_twice(): void
    {
        $service = $this->pendingDomain();
        $this->registrarAnswerLost = true;
        $this->refused($service);
        $this->registrarCalls = [];

        app(DomainLifecycle::class)->activate($service->fresh());

        $this->assertNotContains(TestRegistrar::REGISTER, $this->registrarActions());
        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);
    }

    /** Tries to set the domain up, which must fail; returns why. */
    private function refused(Service $service, bool $linkExisting = false): string
    {
        try {
            app(DomainLifecycle::class)->activate($service->fresh(), $linkExisting);
        } catch (ProvisioningException $e) {
            $this->assertSame(ServiceStatus::Pending, $service->fresh()->status);

            return $e->getMessage();
        }

        $this->fail('expected an exception');
    }

    public function test_a_domain_the_account_already_held_is_not_taken_for_the_services_own(): void
    {
        $this->registrarDomains['acme.gr'] = ['expires' => '2027-10-09'];

        foreach ([DomainRegistrationType::Register, DomainRegistrationType::Transfer] as $type) {
            $this->registrarCalls = [];
            $service = $this->pendingDomain($type, ['epp_code' => 'Wrong-1']);

            // Nor by the next try, which the Module queue makes by itself
            foreach (range(1, 2) as $try) {
                $this->assertStringContainsString('Test registrar already holds acme.gr, and not because of this service', $this->refused($service));
            }

            $this->assertSame([TestRegistrar::SYNC, TestRegistrar::SYNC], $this->registrarActions());
            $this->assertTrue($service->fresh()->foundThere());
            $service->forceDelete();
        }
    }

    public function test_an_admin_links_the_domain_the_account_already_holds(): void
    {
        $this->registrarDomains['acme.gr'] = ['expires' => '2027-10-09', 'ns' => ['ns1.host.gr', 'ns2.host.gr']];
        $service = $this->pendingDomain(DomainRegistrationType::Transfer);

        app(SetUpService::class)->handle($service, linkExisting: true);

        $this->assertNotContains(TestRegistrar::TRANSFER, $this->registrarActions());
        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);
        $this->assertSame($this->testRegistrar->id, $service->domainDetails->registrar_id);
        $this->assertSame('acme.gr was already at Test registrar and is linked to this service', ActivityLog::where('event', 'domain.linked')->sole()->description);
        $this->assertFalse(ActivityLog::where('event', 'domain.transfer_requested')->exists());
    }

    public function test_a_domain_that_comes_after_the_registrar_refused_us_is_not_our_own_either(): void
    {
        $service = $this->pendingDomain(DomainRegistrationType::Transfer, ['epp_code' => 'Wrong-1']);
        $this->registrarFailures[TestRegistrar::TRANSFER] = ['2202' => 'Invalid authorization information'];
        $this->assertStringContainsString('Invalid authorization', $this->refused($service));

        $this->registrarDomains['acme.gr'] = ['expires' => '2027-10-09']; // moved in by its owner meanwhile

        $this->assertStringContainsString('not because of this service', $this->refused($service));
    }

    public function test_nothing_is_asked_of_a_registrar_that_cannot_say_whether_it_holds_the_domain(): void
    {
        $this->registrarDomains['acme.gr'] = ['expires' => '2027-10-09'];
        $service = $this->pendingDomain(DomainRegistrationType::Transfer, ['epp_code' => 'Wrong-1']);
        $this->registrarUnreachable = [TestRegistrar::SYNC];

        $this->assertStringContainsString('Cannot reach Test registrar', $this->refused($service));
        $this->assertSame([TestRegistrar::SYNC], $this->registrarActions());

        $this->registrarUnreachable = [];
        $this->assertStringContainsString('not because of this service', $this->refused($service));
    }

    public function test_a_registration_without_an_expiry_date_yet_still_activates(): void
    {
        $service = $this->pendingDomain();
        $this->registrarNoExpiryYet = true; // easy.gr's 0000-00-00 for a .gr the registry has not confirmed

        app(DomainLifecycle::class)->activate($service);

        $details = $service->refresh()->domainDetails;
        $this->assertSame(ServiceStatus::Active, $service->status);
        $this->assertNull($details->expires_at); // left to the daily sync
        $this->assertNull($details->last_synced_at);
        $this->assertSame('2026-10-09', $details->registered_at->toDateString());
        $this->assertSame(['ns1.host.gr', 'ns2.host.gr'], $details->nameservers);
        $this->assertTrue(ActivityLog::where('event', 'domain.registered')->exists());
    }

    public function test_a_retry_of_a_domain_held_without_an_expiry_date_does_not_register_again(): void
    {
        $service = $this->pendingDomain();
        $this->registrarNoExpiryYet = $this->registrarIgnoresNameservers = $this->registrarAnswerLost = true;
        $this->refused($service);
        $this->registrarCalls = [];

        app(DomainLifecycle::class)->activate($service->fresh());

        $this->assertNotContains(TestRegistrar::REGISTER, $this->registrarActions());
        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);
        $this->assertNull($service->domainDetails->expires_at);
        // The registrar's placeholders are replaced by the default nameservers.
        $this->assertSame(['ns1.host.gr', 'ns2.host.gr'], $this->registrarDomains['acme.gr']['ns']);
        $this->assertSame(['ns1.host.gr', 'ns2.host.gr'], $service->domainDetails->nameservers);
    }

    public function test_nameservers_the_registrar_did_not_keep_are_set_again(): void
    {
        $service = $this->pendingDomain();
        $this->registrarIgnoresNameservers = true;

        app(DomainLifecycle::class)->activate($service);

        $this->assertSame([TestRegistrar::SYNC, TestRegistrar::REGISTER, TestRegistrar::SYNC, TestRegistrar::GET_NAMESERVERS, TestRegistrar::SAVE_NAMESERVERS], $this->registrarActions());
        $this->assertSame(['ns1.host.gr', 'ns2.host.gr'], $service->refresh()->domainDetails->nameservers);
    }

    public function test_a_refused_nameserver_change_after_registering_is_logged_and_still_activates(): void
    {
        $service = $this->pendingDomain();
        $this->registrarIgnoresNameservers = true;
        $this->registrarFailures[TestRegistrar::SAVE_NAMESERVERS] = ['2400' => 'Pending registration'];

        app(DomainLifecycle::class)->activate($service);

        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);
        $this->assertSame(['nodns1.easy.gr', 'nodns2.easy.gr'], $service->domainDetails->nameservers);
        $this->assertStringContainsString('Pending registration', ActivityLog::where('event', 'domain.nameservers_not_set')->value('description'));
    }

    public function test_sync_without_an_expiry_date_yet_keeps_the_stored_one(): void
    {
        $service = Service::factory()->domain()->create(['domain' => 'acme.gr', 'next_due_date' => '2026-11-01']);
        $service->domainDetails()->create(['expires_at' => '2026-11-05']);
        $this->registrarDomains['acme.gr'] = ['expires' => '0000-00-00 00:00:00', 'ns' => ['ns1.x.gr', 'ns2.x.gr']];

        try {
            app(DomainLifecycle::class)->sync($service);
            $this->fail('Expected a ProvisioningException');
        } catch (ProvisioningException $e) {
            $this->assertStringContainsString('no expiry date for acme.gr yet', $e->getMessage());
        }

        $this->assertSame('2026-11-05', $service->refresh()->domainDetails->expires_at->toDateString());
        $this->assertTrue(ActivityLog::where('event', 'provisioning.failed')->exists());
    }

    public function test_a_payment_does_not_renew_while_the_registrar_has_no_expiry_date(): void
    {
        $service = Service::factory()->domain()->create(['domain' => 'acme.gr', 'start_date' => '2025-11-01', 'next_due_date' => '2026-11-01']);
        $service->domainDetails()->create(['expires_at' => '2026-11-01']);
        $this->registrarDomains['acme.gr'] = ['expires' => '0000-00-00 00:00:00'];

        app(RecordPayment::class)->handle($service->refresh(), 1500, CarbonImmutable::parse('2026-10-09'), 'bank_transfer');

        $this->assertNotContains(TestRegistrar::RENEW, $this->registrarActions());
        $this->assertSame('2026-11-01', $service->refresh()->domainDetails->expires_at->toDateString());
    }

    public function test_known_expiry_drops_dates_that_are_not_real(): void
    {
        $this->assertNull(DomainLifecycle::knownExpiry(CarbonImmutable::parse('0000-00-00 00:00:00')));
        $this->assertNull(DomainLifecycle::knownExpiry(CarbonImmutable::createFromTimestamp(0)));
        $this->assertNull(DomainLifecycle::knownExpiry(null));
        $this->assertSame('2028-05-26', DomainLifecycle::knownExpiry(CarbonImmutable::parse('2028-05-26'))->toDateString());
    }

    public function test_a_failed_registration_leaves_the_domain_pending(): void
    {
        $service = $this->pendingDomain();
        $this->registrarFailures[TestRegistrar::REGISTER] = ['2302' => 'Object exists'];

        try {
            app(DomainLifecycle::class)->activate($service);
            $this->fail('Expected a ProvisioningException');
        } catch (ProvisioningException) {
        }

        $this->assertSame(ServiceStatus::Pending, $service->refresh()->status);
        $this->assertTrue(ActivityLog::where('event', 'provisioning.failed')->exists());
    }

    public function test_registration_needs_two_nameservers(): void
    {
        config(['gaiacp.domains.nameservers' => []]);
        $service = $this->pendingDomain();

        $this->expectExceptionMessage('at least two nameservers');

        app(DomainLifecycle::class)->activate($service);
    }

    public function test_transfer_sends_the_epp_code(): void
    {
        $service = $this->pendingDomain(DomainRegistrationType::Transfer, ['epp_code' => 'Secret-123']);

        app(DomainLifecycle::class)->activate($service);

        $this->assertSame([TestRegistrar::SYNC, TestRegistrar::TRANSFER], $this->registrarActions());
        $this->assertSame('Secret-123', $this->registrarCalls[1][1]['pw']);
        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);
        $this->assertTrue(ActivityLog::where('event', 'domain.transfer_requested')->exists());
    }

    public function test_transfer_without_an_epp_code_fails(): void
    {
        $service = $this->pendingDomain(DomainRegistrationType::Transfer);

        $this->expectExceptionMessage('EPP code');

        app(DomainLifecycle::class)->activate($service);
    }

    public function test_a_domain_registered_elsewhere_is_only_marked_active(): void
    {
        $service = $this->pendingDomain(DomainRegistrationType::External);

        app(DomainLifecycle::class)->activate($service);

        $this->assertSame([], $this->registrarCalls);
        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);
    }

    public function test_the_chosen_registrar_is_used_over_the_tld_match(): void
    {
        $other = Registrar::factory()->create(['module' => 'test', 'name' => 'Second account', 'is_default' => false]);
        $service = $this->pendingDomain(details: ['registrar_id' => $other->id]);

        app(DomainLifecycle::class)->activate($service);

        $this->assertSame($other->id, $service->refresh()->domainDetails->registrar_id);
        $this->assertStringContainsString('Second account', ActivityLog::where('event', 'domain.registered')->value('description'));
    }

    public function test_sync_reads_expiry_and_nameservers_and_leaves_the_due_date(): void
    {
        $service = Service::factory()->domain()->create(['domain' => 'acme.gr', 'next_due_date' => '2026-11-01']);
        $this->registrarDomains['acme.gr'] = ['expires' => '2026-11-05', 'ns' => ['ns1.x.gr', 'ns2.x.gr']];

        app(DomainLifecycle::class)->sync($service);

        $details = $service->refresh()->domainDetails;
        $this->assertSame('2026-11-05', $details->expires_at->toDateString());
        $this->assertSame(['ns1.x.gr', 'ns2.x.gr'], $details->nameservers);
        $this->assertSame('2026-11-01', $service->next_due_date->toDateString());
    }

    public function test_the_first_payment_after_registering_does_not_renew_again(): void
    {
        $service = $this->pendingDomain();
        app(DomainLifecycle::class)->activate($service);
        $this->registrarCalls = [];

        app(RecordPayment::class)->handle($service->refresh(), 1500, CarbonImmutable::parse('2026-10-09'), 'bank_transfer');

        $this->assertSame([], $this->registrarCalls);
        $this->assertSame('2027-10-09', $service->refresh()->next_due_date->toDateString());
    }

    public function test_the_next_years_payment_renews(): void
    {
        $service = Service::factory()->domain()->create(['domain' => 'acme.gr', 'start_date' => '2025-11-01', 'next_due_date' => '2026-11-01']);
        $service->domainDetails()->create(['expires_at' => '2026-11-01']);
        $this->registrarDomains['acme.gr'] = ['expires' => '2026-11-01'];

        app(RecordPayment::class)->handle($service->refresh(), 1500, CarbonImmutable::parse('2026-10-09'), 'bank_transfer');

        $this->assertSame([TestRegistrar::SYNC, TestRegistrar::RENEW], $this->registrarActions());
        $this->assertSame('2027-11-01', $service->refresh()->domainDetails->expires_at->toDateString());
    }

    public function test_the_registrar_menu_registers_from_the_service_page(): void
    {
        $this->actingAs(User::factory()->create());
        $service = $this->pendingDomain();

        Livewire::test(EditService::class, ['record' => $service->id])
            ->callAction('activateDomain')
            ->assertNotified('Done');

        $this->assertSame(ServiceStatus::Active, $service->refresh()->status);
    }

    public function test_the_service_form_saves_the_domain_details(): void
    {
        $this->actingAs(User::factory()->create());
        $service = Service::factory()->domain()->create(['domain' => 'acme.gr', 'status' => ServiceStatus::Pending]);

        Livewire::test(EditService::class, ['record' => $service->id])
            ->fillForm(['domainDetails.registration_type' => DomainRegistrationType::Transfer->value, 'domainDetails.epp_code' => 'Code-9'])
            ->call('save')
            ->assertHasNoFormErrors();

        $details = $service->refresh()->domainDetails;
        $this->assertSame(DomainRegistrationType::Transfer, $details->registration_type);
        $this->assertSame('Code-9', $details->epp_code);
    }

    public function test_the_domains_tab_lists_only_domains(): void
    {
        $this->actingAs(User::factory()->create());
        $domain = Service::factory()->domain()->create(['domain' => 'acme.gr']);
        $hosting = Service::factory()->create();

        Livewire::withQueryParams(['tab' => 'domains'])
            ->test(ListServices::class)
            ->assertCanSeeTableRecords([$domain])
            ->assertCanNotSeeTableRecords([$hosting]);

        $this->get('/admin/services?tab=domains')->assertOk()->assertSee('Domains')->assertSee('Other services');
    }

    public function test_daily_sync_command(): void
    {
        $service = Service::factory()->domain()->create(['domain' => 'acme.gr']);
        $this->registrarDomains['acme.gr'] = ['expires' => '2027-01-02'];

        $this->artisan('gaiacp:sync-domains')->assertSuccessful();

        $this->assertSame('2027-01-02', $service->refresh()->domainDetails->expires_at->toDateString());
    }

    public function test_the_daily_sync_reads_the_domains_in_batches_and_misses_none(): void
    {
        $count = SyncDomains::BATCH + 5;
        $client = Client::factory()->create();

        foreach (range(1, $count) as $i) {
            Service::factory()->domain()->for($client)->create(['domain' => "site{$i}.gr"]);
            $this->registrarDomains["site{$i}.gr"] = ['expires' => '2027-01-02'];
        }

        $this->artisan('gaiacp:sync-domains')->expectsOutputToContain("Synced {$count} domain(s), 0 failed.")->assertSuccessful();

        $this->assertSame($count, Domain::query()->whereOnDate('expires_at', '2027-01-02')->count());
    }

    public function test_a_tracked_domain_is_never_renewed_or_synced(): void
    {
        $service = Service::factory()->domain()->create(['domain' => 'acme.gr']);
        $service->domainDetails()->create(['registration_type' => DomainRegistrationType::External]);

        app(RecordPayment::class)->handle($service->refresh(), 1500, CarbonImmutable::parse('2026-10-09'), 'bank_transfer');
        $this->artisan('gaiacp:sync-domains')->assertSuccessful();

        $this->assertSame([], $this->registrarCalls);
    }

    public function test_at_most_four_nameservers(): void
    {
        $service = Service::factory()->domain()->create(['domain' => 'acme.gr']);
        $this->registrarDomains['acme.gr'] = ['expires' => '2027-01-02'];

        try {
            app(DomainLifecycle::class)->setNameservers($service, ['ns1.a.gr', 'ns2.a.gr', 'ns3.a.gr', 'ns4.a.gr', 'ns5.a.gr']);
            $this->fail('Expected a ProvisioningException');
        } catch (ProvisioningException $e) {
            $this->assertStringContainsString('at most 4', $e->getMessage());
        }

        $this->actingAs(User::factory()->create());
        Livewire::test(EditService::class, ['record' => $service->id])
            ->callAction('setNameservers', ['nameservers' => ['ns1.a.gr', 'ns2.a.gr', 'ns3.a.gr', 'ns4.a.gr', 'ns5.a.gr']])
            ->assertHasActionErrors(['nameservers' => 'max']);

        app(DomainLifecycle::class)->setNameservers($service, ['ns1.a.gr', 'ns2.a.gr', 'ns3.a.gr', 'ns4.a.gr']);
        $this->assertSame(['ns1.a.gr', 'ns2.a.gr', 'ns3.a.gr', 'ns4.a.gr'], $this->registrarDomains['acme.gr']['ns']);
    }
}
