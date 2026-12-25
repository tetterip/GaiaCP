<?php

namespace Tests\Feature;

use App\Actions\ClientEmailChange;
use App\Enums\AdminArea;
use App\Enums\ChangeRequestStatus;
use App\Enums\UserRole;
use App\Filament\Client\Pages\Auth\EditProfile;
use App\Filament\Resources\Clients\Pages\EditClient;
use App\Mail\ClientChangeRequestMail;
use App\Mail\PasswordResetMail;
use App\Mail\SecurityNoticeMail;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Client area: the client edits the phone at once and the email once its link is opened; name, company, tax details and address need an admin's approval. */
class ClientProfileTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->admin = User::factory()->create(['email' => 'admin@example.com']);
        $this->client = Client::factory()->create([
            'first_name' => 'Maria', 'last_name' => 'Papa', 'email' => 'maria@example.gr', 'phone' => '+30 2100000000',
            'company' => null, 'vat_number' => '094014201', 'city' => 'Athens', 'country' => 'GR',
        ]);
        $this->user = User::factory()->create([
            'role' => UserRole::Client, 'client_id' => $this->client->id, 'email' => 'maria@example.gr', 'password' => 'secret-password',
        ]);
    }

    private function profile(): Testable
    {
        Filament::setCurrentPanel('client');
        $this->actingAs($this->user, 'client');

        return Livewire::test(EditProfile::class);
    }

    /** Asks for a new email on the profile; the link it emailed, null when none was sent. */
    private function askForEmail(string $email): ?string
    {
        $this->profile()
            ->fillForm(['email' => $email, 'currentPassword' => 'secret-password'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(__('Open the link we emailed you'))
            ->assertFormSet(['email' => $this->client->email]);

        $mail = Mail::sent(PasswordResetMail::class, fn (PasswordResetMail $mail) => $mail->hasTo(strtolower($email)))->last();

        return $mail?->notice()->actionUrl;
    }

    public function test_the_phone_saves_at_once(): void
    {
        $this->profile()->fillForm(['phone' => '+30 6900000000'])->call('save')->assertHasNoFormErrors()->assertNotified();

        $this->assertSame('+30 6900000000', $this->client->refresh()->phone);
        $this->assertSame(0, $this->client->changeRequests()->count());
        Mail::assertNothingSent();
    }

    public function test_a_new_email_counts_once_its_link_is_opened_and_the_old_address_is_told(): void
    {
        $link = $this->askForEmail('Maria@New.gr');

        $this->assertSame('maria@example.gr', $this->client->refresh()->email);
        $this->assertSame('maria@example.gr', $this->user->refresh()->email);
        Mail::assertSentCount(1);

        $this->get($link)->assertRedirect(EditProfile::getUrl(panel: 'client'));

        $this->assertSame('maria@new.gr', $this->client->refresh()->email);
        $this->assertSame('maria@new.gr', $this->user->refresh()->email);
        Mail::assertSent(SecurityNoticeMail::class, fn (SecurityNoticeMail $mail) => $mail->hasTo('maria@example.gr') && str_contains($mail->render(), 'maria@new.gr'));
        Mail::assertSentCount(2);
        $this->assertDatabaseHas('activity_logs', ['event' => 'client.email_changed', 'client_id' => $this->client->id, 'description' => 'Maria Papa changed their email address from maria@example.gr to maria@new.gr']);

        // Used: opening it again changes nothing and tells nobody
        $this->get($link)->assertRedirect(EditProfile::getUrl(panel: 'client'));
        Mail::assertSentCount(2);
    }

    public function test_the_email_link_needs_the_same_login_and_stops_working(): void
    {
        $link = $this->askForEmail('maria@new.gr');
        $this->assertNotNull($link);

        // Logged out: the login page first, so a mail scanner that opens it changes nothing
        auth('client')->logout();
        $this->get($link)->assertRedirect(Filament::getPanel('client')->getLoginUrl());

        // Another client's login
        $nikos = Client::factory()->create(['email' => 'nikos@example.gr']);
        $this->actingAs(User::factory()->create(['role' => UserRole::Client, 'client_id' => $nikos->id, 'email' => 'nikos@example.gr']), 'client')->get($link);
        $this->assertSame('nikos@example.gr', $nikos->refresh()->email);

        $this->actingAs($this->user->refresh(), 'client');
        $this->get(str_replace('new.gr', 'other.gr', $link));   // not the address it was made for
        $this->travel(61)->minutes();
        $this->get($link);                                      // too late
        $this->travelBack();
        $this->user->forceFill(['password' => 'another-password'])->save();
        $this->get($link);                                      // the password changed since

        $this->assertSame('maria@example.gr', $this->client->refresh()->email);
        Mail::assertSentCount(1);
    }

    public function test_an_address_someone_else_has_is_not_taken_and_not_told(): void
    {
        Client::factory()->create(['email' => 'Nikos@example.gr', 'first_name' => 'Nikos']);

        // The page says the same as for a free address; the address itself hears about it
        $this->assertNull($this->askForEmail('nikos@example.gr'));
        Mail::assertSent(SecurityNoticeMail::class, fn (SecurityNoticeMail $mail) => $mail->hasTo('nikos@example.gr') && ! str_contains($mail->render(), 'maria'));
        Mail::assertSentCount(1);

        // An admin's address gets nothing
        $this->assertNull($this->askForEmail('admin@example.com'));
        Mail::assertSentCount(1);
        $this->assertSame('maria@example.gr', $this->client->refresh()->email);
    }

    public function test_an_address_taken_after_the_link_was_sent_is_refused(): void
    {
        $link = $this->askForEmail('maria@new.gr');
        $this->assertNotNull($link);
        Client::factory()->create(['email' => 'maria@new.gr']);

        $this->get($link);

        $this->assertSame('maria@example.gr', $this->client->refresh()->email);
        $this->assertDatabaseMissing('activity_logs', ['event' => 'client.email_changed']);
    }

    public function test_only_a_few_links_an_hour(): void
    {
        foreach (range(1, ClientEmailChange::PER_HOUR) as $i) {
            $this->travel(2)->minutes();
            $this->askForEmail("maria{$i}@new.gr");
        }

        $this->travel(2)->minutes();
        $this->profile()->fillForm(['email' => 'maria@new.gr', 'currentPassword' => 'secret-password'])->call('save')
            ->assertNotified(__('Too many requests for a new email address. Try again in an hour.'));
        Mail::assertSentCount(ClientEmailChange::PER_HOUR);
    }

    public function test_a_failed_email_is_told_to_the_client(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Connection refused'));

        $this->profile()->fillForm(['email' => 'maria@new.gr', 'currentPassword' => 'secret-password'])->call('save')
            ->assertNotified(__('The email could not be sent. Try again later or contact us.'));
        $this->assertDatabaseHas('activity_logs', ['event' => 'email.failed', 'client_id' => $this->client->id]);
    }

    public function test_a_new_email_needs_the_current_password(): void
    {
        $this->profile()
            ->fillForm(['email' => 'maria@new.gr'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword' => 'required']);

        $this->assertSame('maria@example.gr', $this->client->refresh()->email);
    }

    public function test_an_unconfirmed_login_can_not_open_the_profile(): void
    {
        $this->user->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($this->user, 'client')->get('/profile')->assertRedirect(Filament::getPanel('client')->getEmailVerificationPromptUrl());
    }

    public function test_changing_details_asks_the_admins_instead_of_saving(): void
    {
        $limited = User::factory()->limitedTo([AdminArea::Billing])->create(['email' => 'billing@example.com']);
        $quiet = User::factory()->create(['email' => 'quiet@example.com', 'system_emails' => false]);

        $this->profile()
            ->fillForm(['details.last_name' => 'Papadopoulou', 'details.company' => 'Papa SA'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(__('Saved'));

        $this->assertSame('Papa', $this->client->refresh()->last_name);
        $request = $this->client->changeRequests()->sole();
        $this->assertSame(ChangeRequestStatus::Pending, $request->status);
        $this->assertEquals(['last_name' => ['Papa', 'Papadopoulou'], 'company' => [null, 'Papa SA']], $request->fields); // any key order
        $this->assertTrue(ActivityLog::query()->where('event', 'client.change_requested')->exists());

        Mail::assertSent(ClientChangeRequestMail::class, fn (ClientChangeRequestMail $mail) => $mail->hasTo('admin@example.com')
            && str_contains($mail->render(), 'Papadopoulou'));
        Mail::assertNotSent(ClientChangeRequestMail::class, fn ($mail) => $mail->hasTo($limited->email) || $mail->hasTo($quiet->email));

        // The profile shows what is waiting
        $this->profile()
            ->assertSee(__('Waiting for approval'))
            ->assertFormSet(['details.last_name' => 'Papadopoulou']);
    }

    public function test_asking_again_replaces_the_pending_request_and_going_back_withdraws_it(): void
    {
        $this->profile()->fillForm(['details.city' => 'Patra'])->call('save');
        $this->profile()->fillForm(['details.city' => 'Volos'])->call('save');

        $this->assertSame(['city' => ['Athens', 'Volos']], $this->client->changeRequests()->sole()->fields);

        $this->profile()->fillForm(['details.city' => 'Athens'])->call('save');

        $this->assertSame(0, $this->client->changeRequests()->count());
    }

    public function test_asking_for_the_same_again_tells_the_admins_once_whatever_order_the_database_keeps(): void
    {
        $this->profile()->fillForm(['details.last_name' => 'Papadopoulou', 'details.company' => 'Papa SA'])->call('save');
        $request = $this->client->changeRequests()->sole();

        // MySQL's JSON columns give an object's keys back in an order of their own
        DB::table('client_change_requests')->where('id', $request->id)
            ->update(['fields' => json_encode(array_reverse($request->fields, true))]);
        Mail::fake();

        $this->profile()->fillForm(['details.last_name' => 'Papadopoulou', 'details.company' => 'Papa SA'])->call('save');

        $this->assertSame(1, $this->client->changeRequests()->count());
        Mail::assertNothingSent();
        $this->assertSame(1, ActivityLog::query()->where('event', 'client.change_requested')->count());
    }

    public function test_the_email_switch_in_automation_settings_stops_the_admin_email(): void
    {
        config(['gaiacp.automation.change_request_email' => false]);

        $this->profile()->fillForm(['details.city' => 'Patra'])->call('save');

        $this->assertSame(1, $this->client->changeRequests()->count());
        Mail::assertNothingSent();
    }

    public function test_an_admin_approves_the_changes_on_the_client_page(): void
    {
        $this->profile()->fillForm(['details.first_name' => 'Marianna', 'details.vat_number' => '999999999'])->call('save')->assertHasNoFormErrors();

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'web');
        Livewire::test(EditClient::class, ['record' => $this->client->getRouteKey()])
            ->assertActionVisible('reviewChangeRequest')
            ->callAction('reviewChangeRequest')
            ->assertRedirect();

        $this->client->refresh();
        $this->assertSame('Marianna', $this->client->first_name);
        $this->assertSame('999999999', $this->client->vat_number);
        $this->assertSame('Marianna Papa', $this->user->refresh()->name);

        $request = $this->client->changeRequests()->sole();
        $this->assertSame(ChangeRequestStatus::Approved, $request->status);
        $this->assertSame($this->admin->id, $request->decided_by);
    }

    public function test_an_admin_declines_the_changes(): void
    {
        $this->profile()->fillForm(['details.city' => 'Patra'])->call('save');

        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin, 'web');
        Livewire::test(EditClient::class, ['record' => $this->client->getRouteKey()])
            ->callAction([['name' => 'reviewChangeRequest'], ['name' => 'declineChangeRequest']]);

        $this->assertSame('Athens', $this->client->refresh()->city);
        $this->assertSame(ChangeRequestStatus::Rejected, $this->client->changeRequests()->sole()->status);

        $this->profile()->assertSee(__('Your changes were declined'));
    }
}
