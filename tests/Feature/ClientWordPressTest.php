<?php

namespace Tests\Feature;

use App\Actions\ServiceLifecycle;
use App\Enums\ServiceStatus;
use App\Enums\UserRole;
use App\Filament\Client\Actions\HostingSelfService;
use App\Filament\Client\Resources\Services\Pages\ViewService;
use App\Http\Controllers\Client\WordPressLoginController;
use App\Livewire\WordPressSites;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\ModuleLog;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use App\Provisioning\WordPressInstall;
use App\Provisioning\WpToolkit;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\FakesPlesk;
use Tests\FakesWhm;
use Tests\FakesWpToolkit;
use Tests\TestCase;

/** The client's hosting page lists the account's WordPress sites (WP Toolkit), logs in to one and installs a new one. */
class ClientWordPressTest extends TestCase
{
    use FakesPlesk, FakesWhm, FakesWpToolkit, RefreshDatabase;

    private Client $client;

    private User $user;

    private Service $hosting;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = Client::factory()->create(['email' => 'maria@example.com']);
        $this->user = User::factory()->create(['role' => UserRole::Client, 'client_id' => $this->client->id, 'email' => $this->client->email]);
        $this->hosting = Service::factory()->for($this->client)->create(['username' => 'maria', 'domain' => 'maria.gr']);

        $this->fakeWhm();
        $this->fakePlesk();
        $this->fakeWpToolkit();
        $this->whmAccounts['maria'] = false;
        $this->wpInstallations = [
            $this->wpInstallation(3, 'maria.gr', title: 'Maria\'s shop'),
            $this->wpInstallation(4, 'blog.maria.gr', title: 'Blog'),
            $this->wpInstallation(5, 'other.gr', title: 'Someone else'),
            $this->wpInstallation(6, 'notmaria.gr', title: 'Lookalike'),
        ];
    }

    private function page(?Service $service = null): Testable
    {
        Filament::setCurrentPanel('client');
        $this->actingAs($this->user, 'client');

        return Livewire::test(ViewService::class, ['record' => ($service ?? $this->hosting)->getRouteKey()]);
    }

    private function sites(): Testable
    {
        Filament::setCurrentPanel('client');
        $this->actingAs($this->user, 'client');

        return Livewire::test(WordPressSites::class, ['service' => $this->hosting]);
    }

    private function install(): TestAction
    {
        return TestAction::make('installWordPress')->schemaComponent('wordpress', 'infolist');
    }

    private function loginUrl(int|string $site): string
    {
        return route('filament.client.services.wordpress-login', ['service' => $this->hosting->id, 'site' => $site]);
    }

    public function test_the_page_lists_only_the_accounts_own_sites(): void
    {
        $this->page()->assertSee('WordPress')->assertActionVisible($this->install());

        $this->sites()
            ->assertSee('Maria&#039;s shop', false)
            ->assertSee('Blog')
            ->assertSee('WordPress 6.8.1')
            ->assertSee($this->loginUrl(3), false)
            ->assertDontSee('Someone else')
            ->assertDontSee('Lookalike');

        // WP Toolkit inside the account's own cPanel takes a cPanel session: its cpsess token in the path and the cookie
        [$method, $path, $headers] = $this->wpCalls[0];
        $this->assertSame(['GET', 'installations'], [$method, $path]);
        $this->assertSame('cpsession=user%3axyz', $headers['Cookie']);
        $this->assertContains(['create_user_session', ['user' => 'maria', 'service' => 'cpaneld']], $this->whmCalls);
    }

    public function test_a_subdomain_that_is_another_services_domain_on_the_server_is_not_listed_or_opened(): void
    {
        // blog.maria.gr is another client's hosting on the same server
        Service::factory()->for(Client::factory())->create(['server_id' => $this->hosting->server_id, 'username' => 'blogger', 'domain' => 'blog.maria.gr']);

        $this->sites()->assertSee('Maria&#039;s shop', false)->assertDontSee('Blog');

        // whose it is goes by the panel's domain, not the URL the site set for itself
        $this->wpInstallations[1]['url'] = 'https://blog-site.example/';
        $this->assertSame(['3'], array_map(fn ($site) => $site->id, app(ServiceLifecycle::class)->wordPressSites($this->hosting, fresh: true)));

        $this->actingAs($this->user, 'client')
            ->get($this->loginUrl(4))
            ->assertRedirect();
        $this->assertSame(0, ActivityLog::query()->where('event', 'account.wordpress_login')->count());
    }

    public function test_whm_is_asked_only_when_the_accounts_own_cpanel_refuses(): void
    {
        $this->wpCpanelDenied = true;

        $this->actingAs($this->user, 'client')
            ->get($this->loginUrl(4))
            ->assertRedirect('https://blog.maria.gr/wp-admin/?wpt_login=one-time-4');

        // cPanel refused once; the list and the login then went through a WHM session
        $this->assertStringContainsString('cpsession', $this->wpCalls[0][2]['Cookie']);
        $this->assertSame('whostmgrsession=sess%3aabc', $this->wpCalls[1][2]['Cookie']);
        $this->assertContains(['create_user_session', ['user' => 'root', 'service' => 'whostmgrd']], $this->whmCalls);

        // remembered: the next reading goes straight to WHM
        $calls = count($this->wpCalls);
        app(ServiceLifecycle::class)->wordPressSites($this->hosting, fresh: true);
        $this->assertStringContainsString('whostmgrsession', $this->wpCalls[$calls][2]['Cookie']);
    }

    public function test_neither_cpanel_nor_whm_allowing_it_shows_the_sites_cannot_be_shown(): void
    {
        $this->wpCpanelDenied = true;
        $this->wpWhmDenied = true;

        $this->sites()->assertSee('can&#039;t be shown right now', false);
    }

    public function test_the_client_logs_in_to_their_wordpress(): void
    {
        $this->actingAs($this->user, 'client')
            ->get($this->loginUrl(4))
            ->assertRedirect('https://blog.maria.gr/wp-admin/?wpt_login=one-time-4');

        $log = ActivityLog::query()->where('event', 'account.wordpress_login')->sole();
        $this->assertSame($this->user->id, $log->user_id);
        $this->assertStringNotContainsString('one-time', $log->description);
    }

    public function test_too_many_logins_in_a_minute_wait_without_asking_the_server(): void
    {
        $this->actingAs($this->user, 'client');

        foreach (range(1, WordPressLoginController::PER_MINUTE) as $i) {
            $this->get($this->loginUrl(4))->assertRedirect('https://blog.maria.gr/wp-admin/?wpt_login=one-time-4');
        }

        $calls = count($this->wpCalls);
        $this->assertGreaterThan(0, $calls);

        $this->get($this->loginUrl(4))->assertRedirect(ViewService::getUrl(['record' => $this->hosting], panel: 'client'));
        $this->assertCount($calls, $this->wpCalls);
    }

    public function test_another_accounts_site_is_refused_without_a_login_call(): void
    {
        $this->actingAs($this->user, 'client')
            ->get($this->loginUrl(5))
            ->assertRedirect(ViewService::getUrl(['record' => $this->hosting], panel: 'client'));

        $this->assertNotContains('POST', array_column($this->wpCalls, 0));
        $this->assertFalse(ActivityLog::query()->where('event', 'account.wordpress_login')->exists());
    }

    public function test_only_the_clients_own_active_hosting(): void
    {
        $others = Service::factory()->create(['username' => 'nikos', 'domain' => 'nikos.gr']);
        $suspended = Service::factory()->for($this->client)->create(['status' => ServiceStatus::Suspended, 'username' => 'maria2', 'domain' => 'maria2.gr']);

        $this->actingAs($this->user, 'client');
        $this->get(route('filament.client.services.wordpress-login', ['service' => $others->id, 'site' => 3]))->assertNotFound();
        $this->get(route('filament.client.services.wordpress-login', ['service' => $suspended->id, 'site' => 3]))->assertNotFound();
        $this->page($suspended)->assertDontSee('Install WordPress');

        $this->assertSame([], $this->wpCalls);
    }

    public function test_the_switch_hides_it(): void
    {
        config(['gaiacp.client_area.hosting_wordpress' => false]);

        $this->assertFalse(HostingSelfService::canUseWordPress($this->hosting));
        $this->page()->assertDontSee('Install WordPress');
        $this->actingAs($this->user, 'client')->get($this->loginUrl(3))->assertNotFound();
    }

    public function test_panels_without_wp_toolkit_support_have_no_section(): void
    {
        $this->hosting->update(['server_id' => Server::factory()->create(['type' => 'hestia'])->id]);

        $this->assertFalse(HostingSelfService::canUseWordPress($this->hosting->fresh()));
    }

    public function test_a_server_without_wp_toolkit_shows_a_plain_message(): void
    {
        $this->wpMissing = true;

        $this->sites()->assertSee('can&#039;t be shown right now', false);
    }

    public function test_the_client_installs_wordpress(): void
    {
        app()->setLocale('el');

        $this->page()
            ->mountAction($this->install())
            ->assertSchemaStateSet(['email' => 'maria@example.com'])
            ->setActionData(['path' => 'blog', 'title' => 'Το blog μου', 'username' => 'maria', 'password' => 'Strong-pass-123', 'email' => 'maria@example.com'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame([
            'domain' => 'maria.gr', 'installationPath' => 'blog', 'language' => 'el', 'version' => 'latest', 'title' => 'Το blog μου',
            'protocol' => 'https', 'overwrite' => false, 'admin' => ['login' => 'maria', 'password' => 'Strong-pass-123', 'email' => 'maria@example.com'],
        ], $this->wpInstalls[0]);

        $log = ActivityLog::query()->where('event', 'account.wordpress_installed')->sole();
        $this->assertStringContainsString('maria.gr/blog', $log->description);
        $this->assertStringNotContainsString('Strong-pass-123', $log->description);
    }

    public function test_install_refuses_admin_weak_passwords_and_odd_folders(): void
    {
        $this->page()
            ->callAction($this->install(), ['path' => '../x', 'title' => 'Site', 'username' => 'admin', 'password' => 'short', 'email' => 'maria@example.com'])
            ->assertHasActionErrors(['path', 'username', 'password']);

        $this->assertSame([], $this->wpInstalls);
    }

    public function test_plesk_uses_its_own_wp_toolkit_api_with_the_servers_login(): void
    {
        $this->hosting->update(['server_id' => Server::factory()->plesk()->create(['hostname' => 'pl1.test', 'username' => 'admin', 'api_token' => 'secret'])->id]);

        $this->actingAs($this->user, 'client')
            ->get($this->loginUrl(3))
            ->assertRedirect('https://maria.gr/wp-admin/?wpt_login=one-time-3');

        $this->assertSame('Basic '.base64_encode('admin:secret'), $this->wpCalls[0][2]['Authorization']);
        $this->assertSame(['POST', 'installations/3/login'], array_slice($this->wpCalls[1], 0, 2));
    }

    public function test_on_plesk_only_the_subscriptions_own_sites_are_listed_or_opened(): void
    {
        $this->hosting->update(['server_id' => Server::factory()->plesk()->create()->id]);
        $lifecycle = app(ServiceLifecycle::class);

        // blog.maria.gr is another subscription on the server (not in GaiaCP): only maria.gr itself is maria's
        $this->assertSame(['3'], array_map(fn ($site) => $site->id, $lifecycle->wordPressSites($this->hosting, fresh: true)));
        $this->actingAs($this->user, 'client')->get($this->loginUrl(4))->assertRedirect();
        $this->assertSame(0, ActivityLog::query()->where('event', 'account.wordpress_login')->count());

        // once Plesk lists it as a site of maria.gr's subscription, it is hers
        $this->pleskSiteNames['maria.gr'] = ['blog.maria.gr'];
        $this->assertSame(['3', '4'], array_map(fn ($site) => $site->id, $lifecycle->wordPressSites($this->hosting, fresh: true)));
    }

    public function test_cpanel_asks_the_accounts_own_cpanel_first_and_whm_only_when_it_refuses(): void
    {
        app(ServiceLifecycle::class)->wordPressSites($this->hosting, fresh: true);
        $this->assertStringContainsString('cpsession', $this->wpCalls[0][2]['Cookie']);
        $this->assertNotContains(['create_user_session', ['user' => 'root', 'service' => 'whostmgrd']], $this->whmCalls);
    }

    public function test_the_module_log_hides_the_login_link_and_password(): void
    {
        config(['gaiacp.debug.module_log' => true]);

        $this->actingAs($this->user, 'client')->get($this->loginUrl(3));
        app(ServiceLifecycle::class)->installWordPress($this->hosting, new WordPressInstall('', 'Site', 'maria', 'Strong-pass-123', 'maria@example.com'));

        $logs = ModuleLog::query()->pluck('response')->implode("\n").ModuleLog::query()->pluck('request')->implode("\n");
        $this->assertStringNotContainsString('one-time-3', $logs);
        $this->assertStringNotContainsString('Strong-pass-123', $logs);
        $this->assertStringNotContainsString('sess%3aabc', $logs);
        $this->assertStringNotContainsString('/cpsess', $logs); // create_user_session's one-time URL
    }

    public function test_the_module_log_hides_panel_login_sessions(): void
    {
        config(['gaiacp.debug.module_log' => true]);
        $lifecycle = app(ServiceLifecycle::class);

        $this->assertStringContainsString('/cpsess', $lifecycle->loginUrl($this->hosting, '203.0.113.9'));

        $this->hosting->update(['server_id' => Server::factory()->plesk()->create()->id]);
        $this->pleskCustomers[7] = ['login' => 'maria', 'external_id' => null];
        $this->pleskWebspaces['maria.gr'] = ['owner' => 7, 'status' => 0, 'plan' => 'Starter', 'ftp_login' => 'maria', 'ip' => '203.0.113.5'];
        $this->assertStringContainsString('PLESKSESSID=sess-', $lifecycle->loginUrl($this->hosting->refresh(), '203.0.113.9'));

        $logs = ModuleLog::query()->pluck('response')->implode("\n");
        $this->assertStringContainsString('create_user_session', ModuleLog::query()->pluck('action')->implode(' '));
        $this->assertStringNotContainsString('/cpsess', $logs);
        $this->assertStringNotContainsString('sess-', $logs);
    }

    public function test_wordpress_languages(): void
    {
        $this->assertSame(['en_US', 'el', 'de_DE', 'pt_BR', 'en_US'], array_map(WordPressInstall::languageFor(...), ['en', 'el', 'de', 'pt_BR', 'xx']));
        $this->assertSame([], WpToolkit::sitesOf('not a list', 'maria.gr'));

        // only a web address is linked
        $sites = WpToolkit::sitesOf([['id' => 7, 'url' => 'javascript:alert(1)', 'path' => '/shop', 'domain' => ['name' => 'maria.gr']]], 'maria.gr');
        $this->assertSame('https://maria.gr/shop', $sites[0]->url);
    }
}
