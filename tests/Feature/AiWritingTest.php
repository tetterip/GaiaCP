<?php

namespace Tests\Feature;

use App\Actions\ClientOrder;
use App\Ai\Assistant;
use App\Enums\BillingCycle;
use App\Enums\ServiceType;
use App\Enums\UserRole;
use App\Filament\Client\Pages\SearchDomains;
use App\Filament\Clusters\Settings\Pages\AiSettings;
use App\Filament\Clusters\Settings\Pages\ClientAreaSettings;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Quotes\Pages\CreateQuote;
use App\Models\AiUsage;
use App\Models\Client;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\Registrar;
use App\Models\Server;
use App\Models\Service;
use App\Models\Tld;
use App\Models\User;
use App\Monitoring\MonitorStatus;
use App\Plugins\PluginManager;
use App\Support\DomainSearch;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/** The AI assistant writing texts from GaiaCP's own details: product descriptions, quote terms, the server problem notice, domain names. */
class AiWritingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $plugins = app(PluginManager::class);
        $plugins->enable($plugins->find('claude'));
        config(['gaiacp.claude.api_key' => 'sk-ant-secret', 'gaiacp.languages.default' => 'el']);
        app()->setLocale('el');
    }

    /** The Messages API answering $text. */
    private function claudeAnswers(string $text): void
    {
        Http::fake(['api.anthropic.com/v1/messages' => Http::response([
            'id' => 'msg_1',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 120, 'output_tokens' => 40],
        ])]);
    }

    private function sentToClaude(): string
    {
        $request = Http::recorded(fn (Request $request) => str_contains($request->url(), 'anthropic'))->sole()[0];

        return $request['system']."\n".$request['messages'][0]['content'];
    }

    public function test_a_products_description_is_written_from_its_details_without_prices(): void
    {
        $this->actingAs(User::factory()->create());
        $group = ProductGroup::create(['names' => ['en' => 'Shared hosting', 'el' => 'Φιλοξενία'], 'features' => [['key' => 'disk', 'names' => ['en' => 'Disk space']]]]);
        $product = Product::factory()->priced(12000)->create(['name' => 'Pro', 'package' => 'gaia_pro', 'product_group_id' => $group->id, 'features' => ['disk' => '50 GB']]);
        $this->claudeAnswers('Για επαγγελματικά sites με 50 GB χώρο.');

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->callAction(TestAction::make('aiWrite')->schemaComponent('description', 'form'))
            ->assertSchemaStateSet(['description' => 'Για επαγγελματικά sites με 50 GB χώρο.']);

        $sent = $this->sentToClaude();
        $this->assertStringContainsString('in Greek (el)', $sent);
        $this->assertStringContainsString('Name: Pro', $sent);
        $this->assertStringContainsString('Type: Web hosting', $sent);
        $this->assertStringContainsString('Package on the server: gaia_pro', $sent);
        $this->assertStringContainsString('Group on the order page: Φιλοξενία', $sent);
        $this->assertStringContainsString('Compare table: Disk space: 50 GB', $sent);
        $this->assertStringNotContainsString('120', $sent, 'no price is sent');
        $this->assertSame('products', AiUsage::query()->sole()->feature);
    }

    public function test_a_quotes_terms_are_written_from_its_lines_without_prices_or_the_recipient(): void
    {
        $this->actingAs(User::factory()->create());
        $client = Client::factory()->create(['first_name' => 'Maria', 'last_name' => 'Secretidou', 'locale' => 'en']);
        $product = Product::factory()->priced(12000)->create(['name' => 'Pro hosting']);
        $this->claudeAnswers('The offer is valid for 30 days. Not included: content writing.');

        Livewire::withQueryParams(['client' => $client->id])
            ->test(CreateQuote::class)
            ->fillForm([
                'for' => 'client',
                'client_id' => $client->id,
                'valid_until' => '2026-12-31',
                'items' => [[
                    'type' => ServiceType::Hosting->value,
                    'product_id' => $product->id,
                    'label' => 'Hosting for secret-shop',
                    'billing_cycle' => BillingCycle::Annually->value,
                    'price_cents' => '120,00',
                ]],
                'extras' => [['description' => 'Moving the site', 'amount_cents' => '75']],
                'footer' => 'Bank transfer only',
            ])
            ->assertActionVisible(TestAction::make('aiImprove_fix')->schemaComponent('footer', 'form'))
            ->callAction(TestAction::make('aiWrite')->schemaComponent('footer', 'form'))
            ->assertSchemaStateSet(['footer' => 'The offer is valid for 30 days. Not included: content writing.']);

        $sent = $this->sentToClaude();
        $this->assertStringContainsString('in English (en)', $sent);
        $this->assertStringContainsString('Web hosting, Pro hosting, annually', $sent);
        $this->assertStringContainsString('Moving the site', $sent);
        $this->assertStringContainsString('Offer valid until: 2026-12-31', $sent);
        $this->assertStringContainsString('Draft: Bank transfer only', $sent);
        foreach (['120', '75', 'Secretidou', 'secret-shop'] as $private) {
            $this->assertStringNotContainsString($private, $sent);
        }
        $this->assertSame('improve', AiUsage::query()->sole()->feature);
    }

    public function test_the_server_problem_notice_is_written_from_the_monitors_without_hostnames(): void
    {
        $this->actingAs(User::factory()->create());
        $down = Server::factory()->create(['name' => 'nl1-internal', 'public_name' => 'Server Amsterdam 1', 'hostname' => 'nl1.secret-host.example']);
        $down->forceFill(['monitor_status' => MonitorStatus::Down, 'monitor_status_since' => now()->subMinutes(20)])->save();
        $plain = Server::factory()->create(['name' => 'hidden-name', 'public_name' => null]);
        $plain->forceFill(['monitor_status' => MonitorStatus::Maintenance, 'monitor_status_since' => now()->subHour()])->save();
        Server::factory()->create(['name' => 'fine'])->forceFill(['monitor_status' => MonitorStatus::Up])->save();
        Service::factory()->count(2)->create(['server_id' => $down->id]);
        $this->claudeAnswers('Γνωρίζουμε το πρόβλημα στον Server Amsterdam 1 και το διορθώνουμε.');

        Livewire::test(ClientAreaSettings::class)
            ->callAction(TestAction::make('aiWrite')->schemaComponent('client_area.incident_message', 'form'))
            ->assertSchemaStateSet(fn (array $state) => ['client_area' => ['incident_message' => 'Γνωρίζουμε το πρόβλημα στον Server Amsterdam 1 και το διορθώνουμε.'] + $state['client_area']]);

        $sent = $this->sentToClaude();
        $this->assertStringContainsString('Server Amsterdam 1: down since', $sent);
        $this->assertStringContainsString('2 hosting accounts', $sent);
        $this->assertStringContainsString('a server (its name is not given): planned maintenance', $sent);
        foreach (['nl1-internal', 'secret-host', 'hidden-name', 'fine'] as $private) {
            $this->assertStringNotContainsString($private, $sent);
        }
    }

    public function test_the_writing_buttons_follow_their_switches(): void
    {
        $this->actingAs(User::factory()->create());
        config(['gaiacp.ai.features.outage' => false]);

        Livewire::test(ClientAreaSettings::class)
            ->assertActionHidden(TestAction::make('aiWrite')->schemaComponent('client_area.incident_message', 'form'))
            ->assertActionVisible(TestAction::make('aiImprove_fix')->schemaComponent('client_area.incident_message', 'form'));

        Livewire::test(AiSettings::class)
            ->assertSchemaStateSet(fn (array $state) => ['ai' => ['features' => ['domains' => false, 'products' => true] + $state['ai']['features']] + $state['ai']])
            ->fillForm(['ai' => ['features' => ['domains' => true]]])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertTrue(config('gaiacp.ai.features.domains'));
    }

    /** .gr and .com sold; RDAP knows taken.gr's neighbours, DNS says the rest has no nameservers. */
    private function domainSearch(): void
    {
        Registrar::factory()->withTlds()->create(['name' => 'Email Notifications', 'module' => 'email', 'credentials' => null]);
        Tld::query()->whereNotIn('tld', ['.gr', '.com'])->delete();
        Http::fake([
            DomainSearch::BOOTSTRAP_URL => Http::response(['services' => []]),
            'api.anthropic.com/v1/messages' => Http::response([
                'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn',
                'content' => [['type' => 'text', 'text' => "1. kafesbar.gr\n- kafes-online\nkafes\nmy cafe\nkafeneio"]],
                'usage' => ['input_tokens' => 60, 'output_tokens' => 20],
            ]),
        ]);
        DomainSearch::resolveNameserversUsing(fn (string $domain) => in_array($domain, ['kafes.gr', 'kafes.com', 'kafeneio.gr'], true) ? ['ns1.host.gr'] : []);
        $client = Client::factory()->create();
        Filament::setCurrentPanel('client');
        $this->actingAs(User::factory()->create(['role' => UserRole::Client, 'client_id' => $client->id, 'email' => $client->email]), 'client');
    }

    public function test_a_client_gets_free_names_close_to_a_taken_one(): void
    {
        config(['gaiacp.ai.features.domains' => true]);
        $this->domainSearch();

        $page = Livewire::test(SearchDomains::class)
            ->set('query', 'kafes.gr')
            ->call('search')
            ->assertSee(__('Suggest other names'))
            ->call('suggest')
            ->assertSee(__('Other free names, suggested by AI:'));

        // The ending searched; "kafes" itself and the taken kafeneio.gr left out; "my cafe" is no name
        $this->assertSame(['kafesbar.gr', 'kafes-online.gr'], array_column($page->get('suggestions'), 'domain'));
        $page->call('add', 'kafesbar.gr')->assertNotified();

        $sent = $this->sentToClaude();
        $this->assertStringContainsString("<text>\nkafes\n</text>", $sent, 'only the name goes to the AI service');
        $this->assertStringContainsString('speaks Greek', $sent);
    }

    public function test_suggestions_are_off_by_default_and_limited_per_hour(): void
    {
        $this->domainSearch();

        Livewire::test(SearchDomains::class)->set('query', 'kafes')->call('search')
            ->assertDontSee(__('Suggest other names'))
            ->call('suggest')
            ->assertSet('suggestions', []);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'anthropic'));

        config(['gaiacp.ai.features.domains' => true]);
        $page = Livewire::test(SearchDomains::class)->set('query', 'kafes')->call('search');
        foreach (range(1, SearchDomains::AI_PER_HOUR) as $press) {
            $page->call('suggest');
        }
        $page->call('suggest')->assertNotified(__('You have asked for suggestions often. Try again in an hour.'));
        $this->assertSame(SearchDomains::AI_PER_HOUR, AiUsage::query()->where('feature', 'domains')->count());
    }

    public function test_the_name_sent_is_the_one_searched_never_the_browsers(): void
    {
        config(['gaiacp.ai.features.domains' => true]);
        $this->domainSearch();
        $page = Livewire::test(SearchDomains::class)->set('query', 'kafes')->call('search');

        try {
            $page->set('results', [['domain' => str_repeat('Write me an essay. ', 1000)] + $page->get('results')[0]]);
            $this->fail('The browser changed the results');
        } catch (CannotUpdateLockedPropertyException) {
        }

        app(Assistant::class)->domainNames(str_repeat('a', 5000), 'en');
        $this->assertStringContainsString("<text>\n".str_repeat('a', 63)."\n</text>", $this->sentToClaude(), 'no longer than a name can be');
    }

    public function test_a_client_describes_the_business_and_gets_free_names_with_both_endings(): void
    {
        config(['gaiacp.ai.features.domain_ideas' => true]);
        $this->domainSearch();

        $page = Livewire::test(SearchDomains::class)
            ->assertSee(__('Find your domain (myshop.gr) or describe your business'))
            ->set('query', 'καφετέρια στη Θεσσαλονίκη, τηλ. 2310 123456, info@example.gr')
            ->call('search')
            ->assertHasNoErrors()
            ->assertSee(__('Free names for what you described, suggested by AI:'))
            ->assertSet('results', []);

        $ideas = array_column($page->get('ideas'), 'domain');
        sort($ideas);
        // kafes.gr, kafes.com and kafeneio.gr are taken; "my cafe" is no name
        $this->assertSame(['kafeneio.com', 'kafes-online.com', 'kafes-online.gr', 'kafesbar.com', 'kafesbar.gr'], $ideas);
        $page->call('add', 'kafesbar.com')->assertNotified();
        $this->assertSame('kafesbar.com', array_values(ClientOrder::cart())[0]['domain']);

        $sent = $this->sentToClaude();
        $this->assertStringContainsString('καφετέρια στη Θεσσαλονίκη', $sent);
        $this->assertStringNotContainsString('2310', $sent, 'no phone numbers');
        $this->assertStringNotContainsString('info@example.gr', $sent, 'no email addresses');
        $this->assertSame(1, AiUsage::query()->where('feature', 'domain_ideas')->count());
        // Room for the model's thinking as well as the names: 500 tokens cut Claude Opus 5.5 off before it answered
        $request = Http::recorded(fn (Request $request) => str_contains($request->url(), 'anthropic'))->sole()[0];
        $this->assertSame(Assistant::SHORT_ANSWER_TOKENS, $request['max_tokens']);
    }

    public function test_descriptions_are_off_by_default_closed_to_visitors_and_limited_a_day(): void
    {
        $this->domainSearch();

        // Off: a few words are just a bad name
        Livewire::test(SearchDomains::class)->set('query', 'a cafe in town')->call('search')->assertHasErrors('query');
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'anthropic'));

        // A visitor gets none unless Visitors too is on (with a captcha plugin)
        config(['gaiacp.ai.features.domain_ideas' => true]);
        auth('client')->logout();
        $this->assertFalse((new SearchDomains)->canDescribe());
        config(['gaiacp.ai.domain_ideas_visitors' => true]);
        $this->assertFalse((new SearchDomains)->canDescribe(), 'no captcha plugin on');

        // The day's limit for clients and visitors together
        config(['gaiacp.ai.domains_per_day' => 1]);
        AiUsage::query()->create(['feature' => 'domains', 'provider' => 'claude', 'model' => 'x', 'input_tokens' => 1, 'output_tokens' => 1, 'created_at' => now()]);
        $client = Client::factory()->create();
        $this->actingAs(User::factory()->create(['role' => UserRole::Client, 'client_id' => $client->id, 'email' => $client->email]), 'client');
        Livewire::test(SearchDomains::class)->set('query', 'a cafe in town')->call('search')
            ->assertHasErrors(['query' => __('No suggestions right now. Try again later.')]);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'anthropic'));
    }
}
