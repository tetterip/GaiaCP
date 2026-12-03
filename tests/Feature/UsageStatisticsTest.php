<?php

namespace Tests\Feature;

use App\Enums\AdminArea;
use App\Filament\Clusters\Settings\Pages\UsageStatisticsSettings;
use App\Models\Client;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Support\Health\SchedulerMonitor;
use App\Support\Settings;
use App\Support\UsageStatistics;
use App\Support\Version;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use ReflectionProperty;
use Tests\TestCase;

/** Anonymous usage statistics: what is sent, only when an admin agreed, once a week, and where they are asked. */
class UsageStatisticsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://gaiacp.digital/stats/ping.php';

    protected function tearDown(): void
    {
        Version::forget();
        parent::tearDown();
    }

    public function test_what_is_sent_has_versions_and_ranges_but_nothing_about_clients(): void
    {
        config(['gaiacp.region.country' => 'GR']);
        $client = Client::factory()->create(['email' => 'zoe.unique@example.com']);
        Service::factory()->count(12)->for($client)->create(['domain' => 'secret-shop.gr']);

        $payload = UsageStatistics::payload();

        $this->assertTrue(Str::isUuid($payload['id']));
        $this->assertSame($payload['id'], UsageStatistics::payload()['id'], 'the same ID every time');
        $this->assertSame(Version::current(), $payload['version']);
        $this->assertSame(PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, $payload['php']);
        $this->assertMatchesRegularExpression('/^(sqlite|mysql|mariadb) \d+\.\d+$/', $payload['database']); // the test database's own kind and version
        $this->assertSame('GR', $payload['country']);
        $this->assertSame('1-10', $payload['clients']);
        $this->assertContains($payload['services'], ['0', '11-50']);
        $this->assertContains('cpanel', $payload['plugins']);
        $this->assertSame(['id', 'version', 'php', 'database', 'language', 'country', 'currency', 'plugins', 'clients', 'services', 'servers'], array_keys($payload));

        $json = UsageStatistics::preview();
        $this->assertStringNotContainsString('zoe.unique', $json);
        $this->assertStringNotContainsString('secret-shop', $json);
    }

    public function test_counts_are_ranges(): void
    {
        $this->assertSame('0', UsageStatistics::range(0));
        $this->assertSame('1-10', UsageStatistics::range(10));
        $this->assertSame('11-50', UsageStatistics::range(11));
        $this->assertSame('51-200', UsageStatistics::range(200));
        $this->assertSame('201-1000', UsageStatistics::range(1000));
        $this->assertSame('1000+', UsageStatistics::range(1001));
    }

    public function test_nothing_is_sent_until_an_admin_agrees(): void
    {
        Http::fake();

        $this->artisan('gaiacp:usage-statistics')->expectsOutputToContain('off')->assertSuccessful();

        UsageStatistics::answer(false);
        $this->artisan('gaiacp:usage-statistics')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_once_agreed_they_are_sent_once_a_week(): void
    {
        Http::fake([self::URL => Http::response(['ok' => true])]);
        UsageStatistics::answer(true);

        $this->artisan('gaiacp:usage-statistics')->expectsOutputToContain('sent')->assertSuccessful();
        $this->artisan('gaiacp:usage-statistics')->expectsOutputToContain('this week')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === self::URL && $request->method() === 'POST'
            && Str::isUuid($request['id']) && $request['version'] === Version::current());

        $this->travel(7)->days();
        $this->artisan('gaiacp:usage-statistics')->assertSuccessful();
        Http::assertSentCount(2);

        $this->artisan('gaiacp:usage-statistics --force')->assertSuccessful();
        Http::assertSentCount(3);
    }

    public function test_a_receiver_that_is_down_is_tried_again_tomorrow_without_a_failed_run(): void
    {
        Http::fake([self::URL => Http::response('down', 503)]);
        UsageStatistics::answer(true);

        $this->artisan('gaiacp:usage-statistics')->expectsOutputToContain('HTTP 503')->assertSuccessful();

        $this->assertNull(UsageStatistics::sentAt());
        $this->assertTrue(UsageStatistics::due());
        $this->assertContains('gaiacp:usage-statistics', SchedulerMonitor::DAILY_COMMANDS);
    }

    public function test_the_dry_run_shows_what_would_be_sent_and_sends_nothing(): void
    {
        Http::fake();

        $this->artisan('gaiacp:usage-statistics --dry-run')->expectsOutputToContain('"version"')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_the_host_or_the_demo_can_turn_them_off_for_good(): void
    {
        Http::fake();
        UsageStatistics::answer(true);

        config(['gaiacp.usage_statistics.allowed' => false]);
        $this->artisan('gaiacp:usage-statistics')->assertSuccessful();
        $this->assertFalse(UsageStatisticsSettings::canAccess());

        config(['gaiacp.usage_statistics.allowed' => true, 'gaiacp.demo.enabled' => true]);
        $this->assertFalse(UsageStatistics::enabled());

        Http::assertNothingSent();
    }

    public function test_a_super_admin_turns_them_on_under_settings_and_sees_what_is_sent(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);

        $this->get(UsageStatisticsSettings::getUrl())->assertOk()->assertSee('&quot;version&quot;', false)->assertSee('gaiacp.digital/stats');

        Livewire::test(UsageStatisticsSettings::class)
            ->set('data.usage_statistics.enabled', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Setting::query()->find('usage_statistics.enabled')->value);
        $this->assertTrue(UsageStatistics::enabled());
    }

    public function test_an_admin_who_is_not_a_super_admin_cannot_change_them(): void
    {
        User::factory()->create(); // the first admin is always a super admin
        $admin = User::factory()->limitedTo(AdminArea::cases())->create();

        $this->actingAs($admin);

        $this->assertFalse(UsageStatisticsSettings::canAccess());
    }

    public function test_an_install_nobody_answered_for_asks_its_super_admins_in_whats_new(): void
    {
        (new ReflectionProperty(Version::class, 'current'))->setValue(null, '0.14.0');
        $super = User::factory()->create();
        $super->forceFill(['whats_new_version' => null, 'admin_tour_seen_at' => now()])->save();
        $other = User::factory()->limitedTo(AdminArea::cases())->create();
        $other->forceFill(['whats_new_version' => null, 'admin_tour_seen_at' => now()])->save();

        $this->actingAs($other->fresh())->get('/admin')->assertOk()->assertDontSee('Share anonymous usage statistics?');
        $this->actingAs($super->fresh())->get('/admin')->assertOk()->assertSee('Share anonymous usage statistics?');

        $this->actingAs($other->fresh())->post('/admin/usage-statistics', ['share' => '1'])->assertForbidden();
        $this->assertFalse(UsageStatistics::answered(), 'only a super admin answers');

        $this->actingAs($super->fresh())->from('/admin/clients')->post('/admin/usage-statistics', ['share' => '1'])
            ->assertRedirect('/admin/clients');
        $this->assertTrue(UsageStatistics::enabled());
        $this->actingAs($super->fresh())->post('/admin/usage-statistics', ['share' => '0'])->assertForbidden(); // answered: Settings changes it now

        $super->forceFill(['whats_new_version' => null])->save();
        $this->actingAs($super->fresh())->get('/admin')->assertOk()->assertDontSee('Share anonymous usage statistics?');
    }

    public function test_an_answer_from_the_installer_is_kept(): void
    {
        Settings::save(['usage_statistics.enabled' => false]);

        $this->assertTrue(UsageStatistics::answered());
        $this->assertFalse(UsageStatistics::enabled());
    }
}
