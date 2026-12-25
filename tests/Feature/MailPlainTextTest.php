<?php

namespace Tests\Feature;

use App\Actions\Tickets;
use App\Enums\MailTemplate;
use App\Mail\ClientMail;
use App\Mail\NewClientMail;
use App\Mail\TicketMail;
use App\Models\Client;
use App\Models\User;
use App\Support\MailTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** What a client typed (a name, a ticket) is plain text in the emails GaiaCP sends: never a link, heading or picture. */
class MailPlainTextTest extends TestCase
{
    use RefreshDatabase;

    private const NAME = '[You won](https://evil.example) ![x](https://evil.example/x.png)';

    public function test_a_client_name_is_not_a_link_in_client_emails(): void
    {
        $client = Client::factory()->create(['first_name' => self::NAME, 'last_name' => '**Bold**']);
        $mail = new ClientMail(MailTemplate::EmailVerification, $client, ['verification_url' => 'https://clients.example.gr/verify?a_b=1&c_d=2']);
        $html = $mail->render();

        $this->assertStringNotContainsString('href="https://evil.example', $html);
        $this->assertStringNotContainsString('src="https://evil.example', $html);
        $this->assertStringNotContainsString('<strong>Bold', $html);
        // Shown as typed, and the template's own link still works
        $this->assertStringContainsString('[You won](https://evil.example)', html_entity_decode($html));
        $this->assertStringContainsString('href="https://clients.example.gr/verify?a_b=1&amp;c_d=2"', $html);
        $mail->assertSeeInText('[You won](https://evil.example)');
    }

    public function test_nor_in_the_admins_emails(): void
    {
        $client = Client::factory()->create(['first_name' => self::NAME, 'company' => self::NAME]);
        $html = (new NewClientMail($client, null))->render();

        $this->assertStringNotContainsString('href="https://evil.example', $html);
        $this->assertStringNotContainsString('src="https://evil.example', $html);
        $this->assertStringContainsString('[You won](https://evil.example)', html_entity_decode($html));
    }

    public function test_table_cells_are_plain_text_too(): void
    {
        $html = (string) Markdown::parse((string) MailTemplates::table(['Item', 'Amount'], [['[a](https://evil.example) | `b`', '€1.00']]));

        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringContainsString('<td align="left">[a](https://evil.example) | `b`</td>', html_entity_decode($html));
    }

    /** @return array<string, array{string}> */
    public static function values(): array
    {
        return [
            'heading' => ['# Heading'],
            'list' => ["- one\n- two"],
            'numbered list' => ["1. one\n2) two"],
            'rule and setext heading' => ["Title\n===\n---"],
            'code and emphasis' => ['`code` *a* _b_ ~~c~~ \\*d\\*'],
            'quote and html' => ["> quote\n<b>x</b> <https://evil.example>"],
            'reference' => ["[a]: https://evil.example\n[a]"],
            'apostrophe' => ["It's & \"that\""],
        ];
    }

    #[DataProvider('values')]
    public function test_a_value_comes_out_as_typed(string $value): void
    {
        $html = (string) Markdown::parse(MailTemplates::fill("{\$value}\n\nEnd", ['value' => $value]));

        $this->assertSame('<p>'.str_replace("\n", "<br>\n", $value)."</p>\n<p>End</p>\n", html_entity_decode($html, ENT_QUOTES));
        $this->assertSame(['p', 'br'], array_values(array_unique([...['p', 'br'], ...(preg_match_all('~<([a-z0-9]+)~', $html, $m) ? $m[1] : [])])));
    }

    public function test_a_value_the_template_shows_as_code_is_not_changed(): void
    {
        $html = (string) Markdown::parse(MailTemplates::fill("Password: `{\$password}` for {\$name}\n\n```\n{\$password}\n```\n\nit`s {\$name}", ['password' => 'a_b*c[1]#2', 'name' => '[x](https://evil.example)']));

        $this->assertStringContainsString('Password: <code>a_b*c[1]#2</code>', $html);
        $this->assertStringContainsString("<pre><code>a_b*c[1]#2\n</code></pre>", $html);
        $this->assertStringNotContainsString('<a ', $html);
    }

    public function test_a_ticket_reply_shows_as_typed(): void
    {
        Mail::fake();
        User::factory()->create();
        $client = Client::factory()->create();
        app(Tickets::class)->open($client, User::factory()->create(['client_id' => $client->id]), self::NAME, "Hello\n".self::NAME, asClient: true);
        $html = Mail::sent(TicketMail::class)->first()->render();

        $this->assertStringNotContainsString('href="https://evil.example', $html);
        $this->assertStringContainsString('[You won](https://evil.example)', html_entity_decode($html));
    }

    public function test_html_given_on_purpose_goes_in_as_written(): void
    {
        $this->assertSame('<b>x</b> [a](https://example.gr)', MailTemplates::fill('{$value}', ['value' => new HtmlString('<b>x</b> [a](https://example.gr)')]));
    }

    public function test_texts_that_are_links_on_purpose_still_are(): void
    {
        $this->assertStringContainsString('href="https://clients.example.gr/login"', ClientMail::sample(MailTemplate::SignupExistingAccount)->render());
        $this->assertStringContainsString('_3f1c2a.example.gr</code>', ClientMail::sample(MailTemplate::SslValidation)->render());
    }
}
