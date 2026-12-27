<?php

namespace Tests\Feature;

use App\Enums\AdminArea;
use App\Enums\MailTemplate;
use App\Filament\Clusters\Settings\Pages\MailSettings as SettingsPage;
use App\Mail\ClientMail;
use App\Mail\TestMail;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function form(array $mail = []): array
    {
        return [
            'confirm_password' => 'password',
            'mail' => $mail + ['smtp' => true, 'host' => 'mail.acme.gr', 'port' => '465', 'encryption' => 'ssl', 'username' => 'billing@acme.gr', 'password' => 's3cret'],
        ];
    }

    public function test_smtp_settings_are_saved_with_the_password_encrypted_and_drive_the_mailer(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(SettingsPage::class)
            ->fillForm($this->form())
            ->call('save')
            ->assertHasNoFormErrors();

        $stored = Setting::query()->find('mail.password')->value;
        $this->assertNotSame('s3cret', $stored);
        $this->assertSame('s3cret', Crypt::decryptString($stored));

        // A fresh request loads them over the .env mailer.
        config(['mail.default' => 'array', 'gaiacp.mail.password' => null]);
        Settings::apply();

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('mail.acme.gr', config('mail.mailers.smtp.host'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('billing@acme.gr', config('mail.mailers.smtp.username'));
        $this->assertSame('s3cret', config('mail.mailers.smtp.password'));
    }

    public function test_a_blank_password_keeps_the_stored_one_and_is_never_sent_to_the_form(): void
    {
        $this->actingAs(User::factory()->create());
        Settings::save(['mail.host' => 'mail.acme.gr', 'mail.password' => 'old-secret']);

        Livewire::test(SettingsPage::class)
            ->assertSet('data.mail.password', null)
            ->fillForm($this->form(['password' => '', 'encryption' => 'tls', 'port' => '587']))
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('old-secret', Crypt::decryptString(Setting::query()->find('mail.password')->value));
        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
        $this->assertTrue(config('mail.mailers.smtp.auto_tls'));
    }

    public function test_smtp_off_leaves_the_env_mailer(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(SettingsPage::class)
            ->fillForm($this->form(['smtp' => false, 'host' => '']))
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('array', config('mail.default'));
    }

    public function test_changing_the_mail_server_asks_for_your_password_and_the_layout_does_not(): void
    {
        $this->actingAs(User::factory()->create());
        Settings::save(['mail.smtp' => true, 'mail.host' => 'mail.acme.gr', 'mail.port' => 587, 'mail.encryption' => 'tls', 'mail.username' => 'billing@acme.gr', 'mail.password' => 'old-secret']);

        // Only the footer: nothing is asked, nobody is told
        Mail::fake();
        Livewire::test(SettingsPage::class)
            ->assertFormFieldHidden('confirm_password')
            ->fillForm(['mail.footer' => 'Thank you'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Thank you', config('gaiacp.mail.footer'));
        Mail::assertNothingSent();

        foreach ([['host' => 'mail.other.gr'], ['port' => 2525], ['encryption' => 'none'], ['username' => 'someone@acme.gr'], ['password' => 'new-secret'], ['smtp' => false]] as $change) {
            $fields = collect($change)->mapWithKeys(fn ($value, string $key) => ["mail.{$key}" => $value])->all();

            Livewire::test(SettingsPage::class)->fillForm($fields)->call('save')->assertHasFormErrors(['confirm_password' => 'required']);
            Livewire::test(SettingsPage::class)->fillForm($fields + ['confirm_password' => 'wrong'])->call('save')->assertHasFormErrors(['confirm_password']);
        }

        $this->assertEquals(['smtp' => true, 'host' => 'mail.acme.gr', 'port' => 587, 'encryption' => 'tls', 'username' => 'billing@acme.gr', 'password' => 'old-secret'],
            Arr::only(config('gaiacp.mail'), ['smtp', 'host', 'port', 'encryption', 'username', 'password']));
        Mail::assertNothingSent();
    }

    public function test_the_super_admins_hear_of_a_new_mail_server_through_the_old_one(): void
    {
        $owner = User::factory()->create(['email' => 'owner@acme.gr']);
        $quiet = User::factory()->create(['email' => 'quiet@acme.gr', 'system_emails' => false]);
        $admin = User::factory()->limitedTo([AdminArea::EmailSettings])->create(['email' => 'mail-admin@acme.gr']);
        Settings::save(['mail.smtp' => true, 'mail.host' => 'mail.acme.gr', 'mail.port' => 587, 'mail.encryption' => 'tls']);
        $sent = $this->catchEmails();

        $this->actingAs($admin);
        Livewire::test(SettingsPage::class)
            ->fillForm(['mail.host' => 'mail.other.gr', 'confirm_password' => 'password'])
            ->call('save')->assertHasNoFormErrors()
            ->assertSet('data.confirm_password', null);

        $this->assertSame([['mail.acme.gr', 'owner@acme.gr']], $sent->map(fn (array $mail) => [$mail['host'], $mail['to']])->all());
        $this->assertStringContainsString('mail.other.gr', $sent[0]['html']);
        $this->assertStringContainsString('mail-admin@acme.gr', $sent[0]['html']);
        $this->assertSame('mail.other.gr', config('mail.mailers.smtp.host'));
        $this->assertDatabaseHas('activity_logs', ['event' => 'mail.server_changed', 'description' => 'Mail server changed from mail.acme.gr to mail.other.gr by mail-admin@acme.gr']);
    }

    public function test_when_the_old_server_does_not_answer_they_hear_through_the_new_one(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'owner@acme.gr']));
        Settings::save(['mail.smtp' => true, 'mail.host' => 'mail.acme.gr', 'mail.port' => 587, 'mail.encryption' => 'tls']);
        $sent = $this->catchEmails(down: 'mail.acme.gr');

        Livewire::test(SettingsPage::class)
            ->fillForm(['mail.host' => 'mail.other.gr', 'confirm_password' => 'password'])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame([['mail.other.gr', 'owner@acme.gr']], $sent->map(fn (array $mail) => [$mail['host'], $mail['to']])->all());
        $this->assertDatabaseMissing('activity_logs', ['event' => 'email.failed']);
    }

    /** @return Collection<int, array{host: string, to: string, html: string}> what is sent from now on, filled as it goes; nothing leaves */
    private function catchEmails(?string $down = null): Collection
    {
        $sent = collect();

        Event::listen(MessageSending::class, function (MessageSending $event) use ($sent, $down) {
            $host = (string) config('mail.mailers.smtp.host');
            throw_if($host === $down, new RuntimeException('Connection refused'));
            $sent->push(['host' => $host, 'to' => $event->message->getTo()[0]->getAddress(), 'html' => (string) $event->message->getHtmlBody()]);

            return false;
        });

        return $sent;
    }

    public function test_the_saved_password_is_only_tried_on_its_own_server(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create());
        Settings::save(['mail.smtp' => true, 'mail.host' => 'mail.acme.gr', 'mail.port' => 587, 'mail.encryption' => 'tls', 'mail.username' => 'billing@acme.gr', 'mail.password' => 'old-secret']);
        $test = TestAction::make('sendTestEmail')->schemaComponent('mailActions', 'form');

        Livewire::test(SettingsPage::class)
            ->fillForm(['mail.host' => 'mail.other.gr'])
            ->callAction($test, data: ['to' => 'me@acme.gr'])
            ->assertNotified(__('The test email was not sent'));
        Mail::assertNothingSent();
        $this->assertNotSame('mail.other.gr', config('mail.mailers.smtp.host'));

        // The same server with another port keeps it
        Livewire::test(SettingsPage::class)
            ->fillForm(['mail.port' => 465, 'mail.encryption' => 'ssl'])
            ->callAction($test, data: ['to' => 'me@acme.gr'])
            ->assertNotified('Test email sent to me@acme.gr');
        $this->assertSame('old-secret', config('mail.mailers.smtp.password'));
    }

    public function test_another_mail_server_is_saved_only_with_its_own_password(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create(['password' => 'my-password']));
        Settings::save(['mail.smtp' => true, 'mail.host' => 'mail.acme.gr', 'mail.port' => 587, 'mail.encryption' => 'tls', 'mail.username' => 'billing@acme.gr', 'mail.password' => 'old-secret']);

        Livewire::test(SettingsPage::class)
            ->fillForm(['mail.host' => 'mail.other.gr', 'confirm_password' => 'my-password'])
            ->call('save')
            ->assertHasErrors('data.mail.password')
            ->fillForm(['mail.password' => 'new-secret'])
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(['mail.other.gr', 'new-secret'], [config('gaiacp.mail.host'), config('gaiacp.mail.password')]);

        // The same server, written another way or on another port, keeps it
        Livewire::test(SettingsPage::class)
            ->fillForm(['mail.host' => ' Mail.Other.gr ', 'mail.port' => 465, 'confirm_password' => 'my-password'])
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('new-secret', config('gaiacp.mail.password'));
    }

    public function test_a_mail_server_without_a_login_forgets_the_password_of_the_old_one(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create(['password' => 'my-password']));
        Settings::save(['mail.smtp' => true, 'mail.host' => 'mail.acme.gr', 'mail.port' => 587, 'mail.encryption' => 'tls', 'mail.username' => 'billing@acme.gr', 'mail.password' => 'old-secret']);

        Livewire::test(SettingsPage::class)
            ->fillForm(['mail.host' => 'relay.other.gr', 'mail.username' => '', 'confirm_password' => 'my-password'])
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('relay.other.gr', config('gaiacp.mail.host'));
        $this->assertNull(config('gaiacp.mail.password'));
        $this->assertNull(Setting::query()->find('mail.password')->value);
    }

    public function test_smtp_on_needs_a_host(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(SettingsPage::class)
            ->fillForm($this->form(['host' => '']))
            ->call('save')
            ->assertHasFormErrors(['mail.host']);
    }

    public function test_client_emails_get_the_header_footer_and_logo(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('branding/logo.png', UploadedFile::fake()->image('logo.png', 200, 60)->getContent());
        Settings::save([
            'company.name' => 'Acme Hosting',
            'company.logo' => 'branding/logo.png',
            'mail.header' => 'Γεια σας {$client_first_name},',
            'mail.footer' => '**ACME** support: {$company_name}',
        ]);

        $html = ClientMail::sample(MailTemplate::HostingWelcome)->render();

        $this->assertStringContainsString('Γεια σας Γιώργος,', $html);
        $this->assertStringContainsString('>ACME</strong> support: Acme Hosting', $html);
        $this->assertStringContainsString('src="data:image/png;base64,', $html);
        $this->assertLessThan(strpos($html, 'support: Acme Hosting'), strpos($html, 'Γεια σας Γιώργος'));

        // Sent for real, the logo is embedded once (cid:), shared by the HTML and text parts.
        Mail::mailer('array')->to('client@example.gr')->send(ClientMail::sample(MailTemplate::HostingWelcome));
        /** @var Email $sent */
        $sent = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertCount(1, $sent->getAttachments());
        $this->assertStringContainsString('src="cid:', $sent->getHtmlBody());
    }

    public function test_without_a_logo_the_company_name_heads_the_email(): void
    {
        Settings::save(['company.name' => 'Acme Hosting']);

        $html = ClientMail::sample(MailTemplate::HostingWelcome)->render();

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('Acme Hosting', $html);
        $this->assertStringNotContainsString('laravel.com', $html);
    }

    public function test_send_test_email_uses_the_unsaved_form_values(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create(['email' => 'me@acme.gr']));

        Livewire::test(SettingsPage::class)
            ->fillForm($this->form(['host' => 'smtp.example.net', 'footer' => 'Unsaved footer']))
            ->callAction(TestAction::make('sendTestEmail')->schemaComponent('mailActions', 'form'), data: ['to' => 'me@acme.gr'])
            ->assertNotified('Test email sent to me@acme.gr');

        Mail::assertSent(TestMail::class, fn (TestMail $mail) => $mail->hasTo('me@acme.gr'));
        $this->assertSame('smtp.example.net', config('mail.mailers.smtp.host'));
        $this->assertSame(0, Setting::count(), 'testing saves nothing');
        $this->assertTrue(ActivityLog::query()->where('event', 'email.test')->exists());
        $this->assertStringContainsString('Unsaved footer', (new TestMail)->render());
    }

    public function test_a_failing_test_email_shows_the_error(): void
    {
        $this->actingAs(User::factory()->create());

        // Nothing listens on port 1 locally: the connection is refused straight away.
        Livewire::test(SettingsPage::class)
            ->fillForm($this->form(['host' => '127.0.0.1', 'port' => '1', 'encryption' => 'none']))
            ->callAction(TestAction::make('sendTestEmail')->schemaComponent('mailActions', 'form'), data: ['to' => 'me@acme.gr'])
            ->assertNotified('The test email was not sent');

        $this->assertTrue(ActivityLog::query()->where('event', 'email.failed')->exists());
    }
}
