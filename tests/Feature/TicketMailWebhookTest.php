<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Plugins\PluginManager;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Plugins\TicketMail\MailboxConnector;
use Plugins\TicketMail\TicketMailSettings;
use Tests\TestCase;

/** Email to ticket by webhook: a mail provider posts the raw email to a secret address and it becomes a ticket. */
class TicketMailWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'abcdefghijklmnopqrstuvwxyz0123456789ABCD';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['gaiacp.ticket_mail.inbound_token' => self::TOKEN, 'gaiacp.support.reply_to' => 'support@gaiacp.test']);
        Client::factory()->create(['email' => 'nikos@example.com']);
        $plugins = app(PluginManager::class);
        $plugins->enable($plugins->find('ticket-mail'));
    }

    private function email(string $id = 'one@mail.example.com', array $headers = []): string
    {
        return implode("\r\n", [...$headers, 'From: Nikos <nikos@example.com>', 'To: support@gaiacp.test', 'Subject: Email down', "Message-ID: <{$id}>",
            'MIME-Version: 1.0', 'Content-Type: text/plain; charset=utf-8', '', 'My email does not work.']);
    }

    private function url(string $token = self::TOKEN): string
    {
        return route('webhooks.ticket-mail', $token);
    }

    public function test_mailgun_sendgrid_postmark_and_a_raw_body_all_open_tickets_once(): void
    {
        $this->post($this->url(), ['body-mime' => $this->email('mailgun@x')])->assertOk()->assertJson(['outcome' => 'opened']);
        $this->post($this->url(), ['email' => $this->email('sendgrid@x')])->assertOk();
        $this->postJson($this->url(), ['RawEmail' => $this->email('postmark@x'), 'From' => 'nikos@example.com'])->assertOk();
        $this->call('POST', $this->url(), [], [], [], ['CONTENT_TYPE' => 'message/rfc822'], $this->email('raw@x'))->assertOk();

        // The provider posting the same email again
        $this->post($this->url(), ['body-mime' => $this->email('mailgun@x')])->assertOk()->assertJson(['outcome' => 'skipped']);

        $this->assertSame(4, Ticket::query()->count());
        $this->assertSame('My email does not work.', Ticket::query()->first()->messages()->sole()->body);
    }

    public function test_a_from_address_the_mail_server_found_forged_speaks_for_no_client(): void
    {
        config(['gaiacp.ticket_mail.unknown_senders' => 'open']);
        $client = Client::query()->where('email', 'nikos@example.com')->sole();

        // A "pass" the sender wrote themselves, under the receiving server's "fail"
        $forged = $this->email('forged@x', ['Authentication-Results: mx.gaiacp.test; spf=fail smtp.mailfrom=example.com; dmarc=fail header.from=example.com',
            'Authentication-Results: evil.example; dmarc=pass']);
        $this->post($this->url(), ['body-mime' => $forged])->assertOk()->assertJson(['outcome' => 'opened']);
        $this->assertNull(Ticket::query()->sole()->client_id);

        $signed = $this->email('signed@x', ['Authentication-Results: mx.gaiacp.test; spf=fail smtp.mailfrom=example.com; dkim=pass header.d=example.com']);
        $this->post($this->url(), ['body-mime' => $signed])->assertOk();
        $this->assertSame($client->id, Ticket::query()->latest('id')->first()->client_id);
    }

    public function test_a_signature_or_spf_pass_of_another_domain_and_a_softfail_dont_vouch_for_the_sender(): void
    {
        config(['gaiacp.ticket_mail.unknown_senders' => 'open']);

        foreach ([
            'other-dkim@x' => 'Authentication-Results: mx.gaiacp.test; spf=fail smtp.mailfrom=example.com; dkim=pass header.d=evil.example',
            'softfail@x' => 'Authentication-Results: mx.gaiacp.test; spf=softfail smtp.mailfrom=example.com',
            'look-alike@x' => 'Authentication-Results: mx.gaiacp.test; spf=fail smtp.mailfrom=example.com; dkim=pass header.d=notexample.com',
        ] as $id => $header) {
            $this->post($this->url(), ['body-mime' => $this->email($id, [$header])])->assertOk()->assertJson(['outcome' => 'opened']);
            $this->assertNull(Ticket::query()->latest('id')->first()->client_id, $id);
        }

        // A subdomain's signature is the same sender (DMARC's relaxed alignment)
        $this->post($this->url(), ['body-mime' => $this->email('sub@x', ['Authentication-Results: mx.gaiacp.test; spf=softfail smtp.mailfrom=example.com; dkim=pass header.d=mail.example.com'])])->assertOk();
        $this->assertNotNull(Ticket::query()->latest('id')->first()->client_id);
    }

    public function test_new_installs_trust_only_confirmed_senders_and_set_up_mailboxes_keep_the_old_check(): void
    {
        $this->assertSame('verified', config('gaiacp.ticket_mail.sender_check'));
        $migration = require database_path('migrations/2026_11_04_000200_keep_ticket_mail_sender_check.php');

        // Nothing set up yet: the new default stays
        $migration->up();
        $this->assertFalse(Setting::query()->where('key', 'ticket_mail.sender_check')->exists());

        // A mailbox set up before 1.3.0 keeps "forged"; one chosen by hand is left alone
        Settings::save(['ticket_mail.host' => 'imap.example.com']);
        $migration->up();
        $this->assertSame('forged', Setting::query()->where('key', 'ticket_mail.sender_check')->value('value'));

        Settings::save(['ticket_mail.sender_check' => 'verified']);
        $migration->up();
        $this->assertSame('verified', Setting::query()->where('key', 'ticket_mail.sender_check')->value('value'));
    }

    public function test_on_verified_only_what_the_receiving_server_confirmed_is_from_the_client(): void
    {
        config(['gaiacp.ticket_mail.unknown_senders' => 'open', 'gaiacp.ticket_mail.sender_check' => 'verified']);
        $client = Client::query()->where('email', 'nikos@example.com')->sole();

        // No result, or a "pass" the sender wrote below the receiving server's header
        $this->post($this->url(), ['body-mime' => $this->email('none@x')])->assertOk();
        $this->assertNull(Ticket::query()->latest('id')->first()->client_id);
        $this->post($this->url(), ['body-mime' => $this->email('below@x', ['Authentication-Results: mx.gaiacp.test; spf=none smtp.mailfrom=example.com', 'Authentication-Results: mx.gaiacp.test; dmarc=pass header.from=example.com'])])->assertOk();
        $this->assertNull(Ticket::query()->latest('id')->first()->client_id);

        foreach ([
            'dmarc@x' => 'Authentication-Results: mx.gaiacp.test; dmarc=pass (p=none) header.from=example.com',
            'dkim@x' => 'Authentication-Results: mx.gaiacp.test; dkim=pass header.i=@example.com',
            'spf@x' => 'Authentication-Results: mx.gaiacp.test; spf=pass smtp.mailfrom=bounce@example.com',
        ] as $id => $header) {
            $this->post($this->url(), ['body-mime' => $this->email($id, [$header])])->assertOk();
            $this->assertSame($client->id, Ticket::query()->latest('id')->first()->client_id, $id);
        }
    }

    public function test_with_our_servers_name_set_only_its_header_confirms_the_sender(): void
    {
        config(['gaiacp.ticket_mail.unknown_senders' => 'open', 'gaiacp.ticket_mail.sender_check' => 'verified',
            'gaiacp.ticket_mail.trusted_servers' => 'MX.gaiacp.test, mx2.gaiacp.test']);
        $client = Client::query()->where('email', 'nikos@example.com')->sole();
        $latest = fn () => Ticket::query()->latest('id')->first()->client_id;

        // Our server adds no header of its own: the sender's topmost "pass" under another name, or none, counts for nothing
        foreach ([
            'other-name@x' => ['Authentication-Results: evil.example; dmarc=pass header.from=example.com'],
            'no-name@x' => ['Authentication-Results: dmarc=pass header.from=example.com'],
            'look-alike@x' => ['Authentication-Results: mx.gaiacp.test.evil.example; dmarc=pass header.from=example.com'],
        ] as $id => $headers) {
            $this->post($this->url(), ['body-mime' => $this->email($id, $headers)])->assertOk();
            $this->assertNull($latest(), $id);
        }

        // Our server's header decides, wherever a relay put its own above it (case, comments and a version number don't matter)
        $this->post($this->url(), ['body-mime' => $this->email('ours@x', [
            'Authentication-Results: relay.example; dmarc=none',
            'Authentication-Results: Mx2.Gaiacp.Test 1 (our server); dkim=pass header.d=example.com',
            'Authentication-Results: mx.gaiacp.test; spf=none smtp.mailfrom=example.com',
        ])])->assertOk();
        $this->assertSame($client->id, $latest());

        // The topmost of ours says nothing: a "pass" the sender wrote with our name below it does not count
        $this->post($this->url(), ['body-mime' => $this->email('ours-none@x', [
            'Authentication-Results: mx.gaiacp.test; spf=none smtp.mailfrom=example.com',
            'Authentication-Results: mx.gaiacp.test; dmarc=pass header.from=example.com',
        ])])->assertOk();
        $this->assertNull($latest());

        // A "fail" still counts from any header
        $this->post($this->url(), ['body-mime' => $this->email('fail@x', [
            'Authentication-Results: mx.gaiacp.test; dkim=pass header.d=example.com',
            'Authentication-Results: evil.example; dmarc=fail header.from=example.com',
        ])])->assertOk();
        $this->assertNull($latest());
    }

    public function test_the_servers_name_is_saved_in_lower_case_once_each(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(TicketMailSettings::class)
            ->set('data.ticket_mail.trusted_servers', ' MX.gaiacp.test,mx.gaiacp.test  mx2.gaiacp.test ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('mx.gaiacp.test, mx2.gaiacp.test', Setting::query()->where('key', 'ticket_mail.trusted_servers')->value('value'));
    }

    public function test_another_mail_server_never_gets_the_mailboxs_saved_password(): void
    {
        $this->actingAs(User::factory()->create());
        Settings::save(['ticket_mail.host' => 'mail.gaiacp.test', 'ticket_mail.username' => 'support@gaiacp.test', 'ticket_mail.password' => 'saved-pass']);
        $this->mock(MailboxConnector::class)->shouldNotReceive('mailbox');

        Livewire::test(TicketMailSettings::class)
            ->fillForm(['ticket_mail' => ['host' => 'mail.other.test']])
            ->callAction('testConnection')
            ->assertNotified('Connection failed')
            ->call('save')
            ->assertHasErrors('data.ticket_mail.password')
            ->fillForm(['ticket_mail' => ['password' => 'other-pass']])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['mail.other.test', 'other-pass'], [config('gaiacp.ticket_mail.host'), config('gaiacp.ticket_mail.password')]);
    }

    public function test_a_wrong_token_or_the_plugin_off_finds_nothing(): void
    {
        $this->post($this->url('wrong'), ['body-mime' => $this->email()])->assertNotFound();

        config(['gaiacp.ticket_mail.inbound_token' => null]);
        $this->post($this->url(), ['body-mime' => $this->email()])->assertNotFound();

        config(['gaiacp.ticket_mail.inbound_token' => self::TOKEN]);
        app(PluginManager::class)->disable(app(PluginManager::class)->find('ticket-mail'));
        $this->post($this->url(), ['body-mime' => $this->email()])->assertNotFound();

        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_a_call_without_the_raw_email_is_refused(): void
    {
        $this->postJson($this->url(), ['From' => 'nikos@example.com', 'TextBody' => 'Hi'])->assertStatus(406);
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_the_address_is_made_shown_once_and_turned_off(): void
    {
        config(['gaiacp.ticket_mail.inbound_token' => null]);
        $this->actingAs(User::factory()->create());

        Livewire::test(TicketMailSettings::class)
            ->assertSee('Off: no webhook address yet.')
            ->callAction(TestAction::make('newWebhookAddress')->schemaComponent('webhookActions', 'form'))
            ->assertNotified('Webhook address made');

        $token = (string) config('gaiacp.ticket_mail.inbound_token');
        $this->assertSame(40, strlen($token));
        $this->assertNotSame($token, Setting::query()->find('ticket_mail.inbound_token')->value);

        // Saving the form keeps it, and it is never in the form
        Livewire::test(TicketMailSettings::class)
            ->assertDontSee($token)
            ->assertSet('data.ticket_mail.inbound_token', null)
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame($token, config('gaiacp.ticket_mail.inbound_token'));

        Livewire::test(TicketMailSettings::class)->callAction(TestAction::make('turnOffWebhook')->schemaComponent('webhookActions', 'form'));
        $this->assertNull(config('gaiacp.ticket_mail.inbound_token'));
    }
}
