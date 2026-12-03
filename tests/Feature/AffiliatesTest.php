<?php

namespace Tests\Feature;

use App\Actions\ClientSignup;
use App\Actions\RecordInvoicePayment;
use App\Actions\RecordPayment;
use App\Actions\RefundPayment;
use App\Actions\ReversePayment;
use App\Affiliates\Affiliates;
use App\Enums\CommissionStatus;
use App\Enums\CreditType;
use App\Enums\UserRole;
use App\Filament\Client\Pages\Affiliates as AffiliatesPage;
use App\Filament\Clusters\Settings\Pages\AffiliateSettings;
use App\Filament\Resources\AffiliateCommissions\AffiliateCommissionResource;
use App\Filament\Resources\AffiliateCommissions\Pages\ListAffiliateCommissions;
use App\Filament\Resources\Affiliates\AffiliateResource;
use App\Filament\Resources\Affiliates\Pages\ManageAffiliates;
use App\Invoices\GenerateInvoices;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** The affiliate program: join, the link's cookie, sign up through it, a commission on each service's first payment, its waiting days. */
class AffiliatesTest extends TestCase
{
    use RefreshDatabase;

    private Client $partner;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo('2026-12-03 10:00');
        config([
            'gaiacp.affiliates' => ['enabled' => true, 'commission_percent' => 10, 'cookie_days' => 30, 'hold_days' => 30],
            'gaiacp.client_area.signup' => true,
            'gaiacp.invoices.days_before' => 14,
            'gaiacp.tax' => ['enabled' => true, 'inclusive' => false, 'rules' => [['name' => 'VAT', 'rate' => 24, 'country' => null]]],
        ]);

        $this->partner = Client::factory()->create(['email' => 'partner@example.com']);
    }

    private function affiliate(): Affiliate
    {
        return app(Affiliates::class)->join($this->partner);
    }

    /** A client the affiliate brought, with a service due in a week. */
    private function referred(Affiliate $affiliate, int $price = 10000): Service
    {
        $client = Client::factory()->create(['affiliate_id' => $affiliate->id]);

        return Service::factory()->for($client)->create([
            'type' => 'other', 'server_id' => null, 'price_cents' => $price, 'start_date' => '2026-12-10', 'next_due_date' => '2026-12-10',
        ]);
    }

    /** Pays the service's payment notice (with its tax). */
    private function payNotice(Service $service): Payment
    {
        app(GenerateInvoices::class)->handle(CarbonImmutable::today());
        $notice = Invoice::query()->whereHas('items', fn ($q) => $q->where('service_id', $service->id))->whereNull('paid_on')->latest('id')->firstOrFail();

        app(RecordInvoicePayment::class)->handle($notice, CarbonImmutable::today(), 'bank_transfer');

        return Payment::query()->where('service_id', $service->id)->latest('id')->firstOrFail();
    }

    public function test_off_by_default_nothing_shows_and_links_count_nothing(): void
    {
        config(['gaiacp.affiliates.enabled' => false]);
        $this->assertFalse((require base_path('config/gaiacp.php'))['affiliates']['enabled']);

        $affiliate = $this->affiliate();
        $this->get('/?ref='.$affiliate->code)->assertCookieMissing(Affiliates::COOKIE);
        $this->assertSame(0, $affiliate->fresh()->clicks);

        $login = User::factory()->create(['role' => UserRole::Client, 'client_id' => Client::factory()->create()->id]);
        $this->actingAs($login, 'client');
        Filament::setCurrentPanel('client');
        $this->assertFalse(AffiliatesPage::canAccess());
    }

    public function test_a_client_joins_and_sees_their_link(): void
    {
        $login = User::factory()->create(['role' => UserRole::Client, 'client_id' => $this->partner->id]);
        $this->actingAs($login, 'client');
        Filament::setCurrentPanel('client');

        Livewire::test(AffiliatesPage::class)
            ->assertSee(__('Earn with your link'))
            ->assertSeeHtml('wire:partial="action-modals"') // Join's confirmation opens in it
            ->callAction('join')
            ->assertHasNoActionErrors()
            ->assertActionHidden('join');

        $affiliate = $this->partner->affiliate()->sole();
        $this->assertMatchesRegularExpression('/^[a-z0-9]{8}$/', $affiliate->code);
        $this->get(AffiliatesPage::getUrl())->assertOk()->assertSee(Affiliates::link($affiliate));
        $this->assertSame($affiliate->id, app(Affiliates::class)->join($this->partner)->id, 'joining twice changes nothing');
        $this->assertDatabaseHas('activity_logs', ['event' => 'affiliate.joined', 'client_id' => $this->partner->id]);
    }

    public function test_the_link_keeps_its_code_and_counts_a_browser_once(): void
    {
        $affiliate = $this->affiliate();

        $this->get('/?ref='.strtoupper($affiliate->code))->assertCookie(Affiliates::COOKIE, $affiliate->code);
        Cookie::flushQueuedCookies(); // a new request starts with none, as on a live site
        $this->withCookie(Affiliates::COOKIE, $affiliate->code)->get('/?ref='.$affiliate->code)->assertCookieMissing(Affiliates::COOKIE);
        $this->assertSame(1, $affiliate->fresh()->clicks);

        $this->get('/?ref=nosuchcode')->assertCookieMissing(Affiliates::COOKIE);

        $affiliate->update(['active' => false]);
        $this->get('/?ref='.$affiliate->code)->assertCookieMissing(Affiliates::COOKIE);
        $this->assertSame(1, $affiliate->fresh()->clicks);
    }

    public function test_signing_up_after_the_link_ties_the_client_to_the_affiliate(): void
    {
        $affiliate = $this->affiliate();
        $this->app->instance('request', Request::create('/signup', cookies: [Affiliates::COOKIE => $affiliate->code]));

        $user = app(ClientSignup::class)->register([
            'first_name' => 'Nikos', 'last_name' => 'Pappas', 'email' => 'nikos@example.com', 'country' => 'GR',
        ], 'Welcome2026x');

        $this->assertSame($affiliate->id, $user->client->affiliate_id);
        $this->assertSame(1, $affiliate->referrals()->count());
        $this->assertDatabaseHas('activity_logs', ['event' => 'affiliate.referred', 'client_id' => $this->partner->id]);

        // Nobody refers themselves, and without the cookie nobody is referred
        $this->assertNull(app(Affiliates::class)->referrer(Request::create('/', cookies: [Affiliates::COOKIE => $affiliate->code]), 'Partner@example.com'));
        $this->assertNull(app(Affiliates::class)->referrer(Request::create('/'), 'other@example.com'));
    }

    public function test_the_first_payment_of_a_service_earns_a_commission_without_tax_and_renewals_nothing(): void
    {
        $admin = User::factory()->create();
        $affiliate = $this->affiliate();
        $service = $this->referred($affiliate);

        $payment = $this->payNotice($service);
        $this->assertSame(12400, $payment->amount_cents, 'paid with its tax');

        $commission = AffiliateCommission::query()->sole();
        $this->assertSame([1000, 'EUR', CommissionStatus::Pending, '2027-01-02'], [$commission->amount_cents, $commission->currency, $commission->status, $commission->available_on->toDateString()]);
        $this->assertSame($payment->id, $commission->payment_id);
        $this->assertTrue($admin->notifications()->get()->contains(fn ($n) => ($n->data['title'] ?? '') === __('Affiliate commission: :name', ['name' => $this->partner->name])), 'the bell');

        // The renewal earns nothing
        $this->travelTo('2027-12-01');
        app(RecordPayment::class)->handle($service->fresh(), 10000, CarbonImmutable::today(), 'bank_transfer');
        $this->assertSame(1, AffiliateCommission::query()->count());
    }

    public function test_after_the_waiting_days_it_is_added_to_the_affiliates_credit_once(): void
    {
        $affiliate = $this->affiliate();
        $this->payNotice($this->referred($affiliate));

        $this->artisan('gaiacp:credit-affiliate-commissions', ['--date' => '2027-01-01'])->expectsOutputToContain('0 added to credit')->assertSuccessful();
        $this->artisan('gaiacp:credit-affiliate-commissions', ['--date' => '2027-01-02', '--dry-run' => true])->expectsOutputToContain('1 to add to credit')->assertSuccessful();
        $this->assertSame(0, (int) $this->partner->fresh()->credit_cents);

        $this->artisan('gaiacp:credit-affiliate-commissions', ['--date' => '2027-01-02'])->expectsOutputToContain('1 added to credit')->assertSuccessful();
        $this->artisan('gaiacp:credit-affiliate-commissions', ['--date' => '2027-01-03'])->expectsOutputToContain('0 added to credit')->assertSuccessful();

        $this->assertSame(1000, (int) $this->partner->fresh()->credit_cents);
        $this->assertSame(CreditType::Commission, $this->partner->creditTransactions()->sole()->type);
        $this->assertSame(CommissionStatus::Credited, AffiliateCommission::query()->sole()->status);
    }

    public function test_without_waiting_days_it_goes_to_credit_at_once(): void
    {
        config(['gaiacp.affiliates.hold_days' => 0, 'gaiacp.affiliates.commission_percent' => 5]);
        $this->affiliate()->update(['commission_percent' => 20]);

        $this->payNotice($this->referred($this->partner->affiliate));

        $this->assertSame(2000, (int) $this->partner->fresh()->credit_cents, 'their own 20%, not the default');
    }

    public function test_a_refund_or_reversal_cancels_a_waiting_commission(): void
    {
        $affiliate = $this->affiliate();
        $refunded = $this->payNotice($this->referred($affiliate));
        $reversed = $this->payNotice($this->referred($affiliate));
        $this->assertSame(2, AffiliateCommission::query()->where('status', CommissionStatus::Pending)->count());

        app(RefundPayment::class)->handle($refunded, RefundPayment::ELSEWHERE);
        app(ReversePayment::class)->handle($reversed);

        $this->assertSame([Affiliates::REFUNDED, Affiliates::REVERSED], AffiliateCommission::query()->orderBy('id')->pluck('cancel_reason')->all());
        $this->assertSame(0, AffiliateCommission::query()->where('status', '!=', CommissionStatus::Cancelled)->count());

        $this->artisan('gaiacp:credit-affiliate-commissions', ['--date' => '2027-06-01'])->assertSuccessful();
        $this->assertSame(0, (int) $this->partner->fresh()->credit_cents);
    }

    public function test_a_paused_affiliate_or_a_client_not_referred_earns_nothing(): void
    {
        $affiliate = $this->affiliate();
        $affiliate->update(['active' => false]);
        $this->payNotice($this->referred($affiliate));

        $own = Service::factory()->for(Client::factory()->create())->create(['type' => 'other', 'server_id' => null, 'price_cents' => 5000, 'start_date' => '2026-12-10', 'next_due_date' => '2026-12-10']);
        $this->payNotice($own);

        $this->assertSame(0, AffiliateCommission::query()->count());
    }

    public function test_admin_pages_settings_and_actions(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);
        $affiliate = $this->affiliate();
        $this->payNotice($this->referred($affiliate));
        $this->payNotice($second = $this->referred($affiliate));

        $this->get(AffiliateResource::getUrl())->assertOk()->assertSee($this->partner->name);
        $this->get(AffiliateCommissionResource::getUrl())->assertOk();
        $this->get(AffiliateSettings::getUrl())->assertOk();

        [$first, $other] = AffiliateCommission::query()->orderBy('id')->get()->all();
        Livewire::test(ListAffiliateCommissions::class)
            ->callAction(TestAction::make('credit')->table($first))
            ->callAction(TestAction::make('cancel')->table($other), data: ['reason' => ''])
            ->assertHasNoActionErrors();

        $this->assertSame(CommissionStatus::Credited, $first->fresh()->status);
        $this->assertSame([CommissionStatus::Cancelled, Affiliates::BY_ADMIN], [$other->fresh()->status, $other->fresh()->cancel_reason]);
        $this->assertSame(1000, (int) $this->partner->fresh()->credit_cents);

        // An admin adds a client to the program
        $client = Client::factory()->create();
        Livewire::test(ManageAffiliates::class)->callAction('add', data: ['client_id' => $client->id])->assertHasNoActionErrors();
        $this->assertTrue($client->affiliate()->exists());
    }
}
