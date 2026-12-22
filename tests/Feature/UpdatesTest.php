<?php

namespace Tests\Feature;

use App\Filament\Pages\Updates;
use App\Mail\DailySummaryMail;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AutoUpdateReport;
use App\Reports\DailySummary;
use App\Support\Version;
use App\Updates\AutoUpdates;
use App\Updates\GitHubReleases;
use App\Updates\Release;
use App\Updates\Updater;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use PDO;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class UpdatesTest extends TestCase
{
    use RefreshDatabase;

    private const NEXT = '9.9.0';

    private string $dir;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/gaiacp-update-'.uniqid();
        $this->root = $this->dir.'/site';

        // An installed copy of the current version: its code, plus what is its own
        $this->file('VERSION', Version::current());
        $this->file('app/Old.php', '<?php // removed in the new release');
        $this->file('vendor/autoload.php', '<?php // old');
        $this->file('database/database.sqlite', 'the data');
        $this->file('database/migrations/old.php', '<?php');
        $this->file('plugins/Cpanel/Old.php', '<?php');
        $this->file('plugins/Mine/Plugin.php', '<?php // installed by the admin');
        $this->file('public/index.php', '<?php // old');
        $this->file('public/robots.txt', "User-agent: *\r\nDisallow:\r\n"); // as releases had it, now a route
        $this->file('storage/app/public/logo.png', 'logo');
        $this->file('.env', 'APP_KEY=base64:abc');
        symlink($this->root.'/storage/app/public', $this->root.'/public/storage');

        config([
            'gaiacp.updates.root' => $this->root,
            'gaiacp.updates.token' => null,
            'gaiacp.updates.keys' => [], // the official key is set in the code; the signing tests set their own
            'gaiacp.backups.directory' => $this->dir.'/backups',
            'gaiacp.updates.health_check' => false, // the health check tests turn it on
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    private function file(string $path, string $contents): void
    {
        File::ensureDirectoryExists(dirname("{$this->root}/{$path}"));
        file_put_contents("{$this->root}/{$path}", $contents);
    }

    /** The release zip as bin/build-release.sh makes it. */
    private function releaseZip(?string $version = null): string
    {
        $version ??= self::NEXT;
        $zip = new ZipArchive;
        $path = "{$this->dir}/gaiacp-{$version}.zip";
        $zip->open($path, ZipArchive::CREATE);
        $files = [
            'VERSION' => $version."\n",
            'artisan' => '<?php',
            'README.md' => 'new readme',
            'app/New.php' => '<?php // new',
            'vendor/autoload.php' => '<?php // new',
            'database/migrations/new.php' => '<?php',
            'plugins/Cpanel/New.php' => '<?php',
            'public/index.php' => '<?php // new',
            'storage/app/.gitignore' => '*',
        ];
        foreach ($files as $name => $contents) {
            $zip->addFromString("gaiacp-{$version}/{$name}", $contents);
        }
        $zip->close();

        return (string) file_get_contents($path);
    }

    /** @param  string|null  $signedBy  a secret key: the checksum file gets a .sig asset signed with it */
    private function fakeGitHub(?string $zip = null, ?string $checksum = null, ?string $version = null, bool $withChecksum = true, ?string $signedBy = null, ?string $checksumName = null): void
    {
        $version ??= self::NEXT;
        $zip ??= $this->releaseZip($version);
        $checksumFile = ($checksum ?? hash('sha256', $zip)).'  '.($checksumName ?? "gaiacp-{$version}.zip")."\n";

        Http::fake([
            'api.github.com/repos/tetterip/GaiaCP/releases/latest' => Http::response([
                'tag_name' => "v{$version}",
                'body' => "- **Updates** from the panel\n- <script>alert(1)</script>Safe",
                'published_at' => '2026-10-11T08:00:00Z',
                'html_url' => "https://github.com/tetterip/GaiaCP/releases/tag/v{$version}",
                'assets' => [
                    ['name' => "gaiacp-{$version}.zip", 'url' => 'https://api.github.com/repos/tetterip/GaiaCP/releases/assets/1'],
                    ...($withChecksum ? [['name' => "gaiacp-{$version}.zip.sha256", 'url' => 'https://api.github.com/repos/tetterip/GaiaCP/releases/assets/2']] : []),
                    ...($signedBy !== null ? [['name' => "gaiacp-{$version}.zip.sha256.sig", 'url' => 'https://api.github.com/repos/tetterip/GaiaCP/releases/assets/3']] : []),
                ],
            ]),
            'api.github.com/repos/tetterip/GaiaCP/releases/assets/1' => Http::response($zip),
            'api.github.com/repos/tetterip/GaiaCP/releases/assets/2' => Http::response($checksumFile),
            'api.github.com/repos/tetterip/GaiaCP/releases/assets/3' => Http::response($signedBy !== null ? base64_encode(sodium_crypto_sign_detached($checksumFile, $signedBy))."\n" : ''),
        ]);
    }

    private function updater(): Updater
    {
        return app(Updater::class);
    }

    public function test_it_finds_a_newer_release(): void
    {
        $this->fakeGitHub();

        $release = $this->updater()->latest(fresh: true);

        $this->assertSame(self::NEXT, $release->version);
        $this->assertTrue($this->updater()->isNewer($release));

        // Cached for an hour
        $this->updater()->latest();
        Http::assertSentCount(1);
    }

    public function test_updating_swaps_the_code_and_keeps_what_is_the_installs_own(): void
    {
        $this->fakeGitHub();

        $this->updater()->update($this->updater()->latest(fresh: true));

        $this->assertSame(self::NEXT."\n", file_get_contents("{$this->root}/VERSION"));
        $this->assertFileExists("{$this->root}/app/New.php");
        $this->assertFileDoesNotExist("{$this->root}/app/Old.php");
        $this->assertSame('<?php // new', file_get_contents("{$this->root}/vendor/autoload.php"));
        $this->assertSame('<?php // new', file_get_contents("{$this->root}/public/index.php"));
        $this->assertFileExists("{$this->root}/plugins/Cpanel/New.php");
        $this->assertFileDoesNotExist("{$this->root}/plugins/Cpanel/Old.php");
        $this->assertFileDoesNotExist("{$this->root}/public/robots.txt");

        // The install's own: data, settings, uploads, its own plugin, the storage link
        $this->assertSame('the data', file_get_contents("{$this->root}/database/database.sqlite"));
        $this->assertFileExists("{$this->root}/database/migrations/new.php");
        $this->assertFileExists("{$this->root}/plugins/Mine/Plugin.php");
        $this->assertSame('APP_KEY=base64:abc', file_get_contents("{$this->root}/.env"));
        $this->assertSame('logo', file_get_contents("{$this->root}/storage/app/public/logo.png"));
        $this->assertTrue(is_link("{$this->root}/public/storage"));
        $this->assertSame('logo', file_get_contents("{$this->root}/public/storage/logo.png"));

        $this->assertCount(1, File::files($this->dir.'/backups'));
        $this->assertDatabaseHas('activity_logs', ['event' => 'update.completed', 'description' => 'Updated from '.Version::current().' to '.self::NEXT]);
        $this->assertFalse(app()->isDownForMaintenance());
        $this->assertDirectoryDoesNotExist(storage_path('app/private/updates/'.self::NEXT));
    }

    public function test_a_download_that_fails_its_checksum_changes_nothing(): void
    {
        $this->fakeGitHub(checksum: str_repeat('0', 64));

        try {
            $this->updater()->update($this->updater()->latest(fresh: true));
            $this->fail('No exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('checksum', $e->getMessage());
        }

        $this->assertFileExists("{$this->root}/app/Old.php");
        $this->assertDatabaseHas('activity_logs', ['event' => 'update.failed']);
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_a_release_without_a_checksum_is_not_installed(): void
    {
        $this->fakeGitHub(withChecksum: false);

        try {
            $this->updater()->update($this->updater()->latest(fresh: true));
            $this->fail('No exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('checksum', $e->getMessage());
        }

        $this->assertFileExists("{$this->root}/app/Old.php");
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_a_zip_with_a_file_outside_the_releases_folder_or_a_link_is_not_unpacked(): void
    {
        $cases = [
            'outside' => [fn (ZipArchive $zip) => $zip->addFromString("evil\nUpdated from 1 to 2.php", '<?php'), 'outside the release\'s folder'],
            'climbing out' => [fn (ZipArchive $zip) => $zip->addFromString('gaiacp-'.self::NEXT.'/../../public/evil.php', '<?php'), 'outside the release\'s folder'],
            'link' => [function (ZipArchive $zip) {
                $zip->addFromString('gaiacp-'.self::NEXT.'/storage/link', '/etc');
                $zip->setExternalAttributesName('gaiacp-'.self::NEXT.'/storage/link', ZipArchive::OPSYS_UNIX, 0120777 << 16);
            }, 'symbolic link'],
        ];

        foreach ($cases as $case => [$add, $message]) {
            $this->releaseZip();
            $zip = new ZipArchive;
            $zip->open("{$this->dir}/gaiacp-".self::NEXT.'.zip');
            $add($zip);
            $zip->close();

            $this->freshHttp();
            $this->fakeGitHub(zip: (string) file_get_contents("{$this->dir}/gaiacp-".self::NEXT.'.zip'));
            unlink("{$this->dir}/gaiacp-".self::NEXT.'.zip');

            try {
                $this->updater()->update($this->updater()->latest(fresh: true));
                $this->fail("No exception: {$case}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage(), $case);
            }

            $this->assertFileExists("{$this->root}/app/Old.php", $case);
            $this->assertDirectoryDoesNotExist(storage_path('app/private/updates/'.self::NEXT), $case);
            $this->assertFalse(app()->isDownForMaintenance(), $case);
        }

        // What the zip names its files cannot add lines of its own to the log
        $logged = ActivityLog::query()->where('event', 'update.failed')->pluck('description');
        $this->assertCount(3, $logged);
        $logged->each(fn (string $line) => $this->assertDoesNotMatchRegularExpression('/[\x00-\x1F]/', $line));
    }

    public function test_a_releases_files_are_fetched_only_from_the_releases_own_address(): void
    {
        config(['gaiacp.updates.token' => 'a-token']);

        foreach (['https://files.example.com/gaiacp.zip', 'http://api.github.com/repos/tetterip/GaiaCP/releases/assets/1', 'https://api.github.com:8443/assets/1', 'https://api.github.com@files.example.com/assets/1'] as $address) {
            $this->freshHttp();
            Http::fake([
                'api.github.com/repos/tetterip/GaiaCP/releases/latest' => Http::response([
                    'tag_name' => 'v'.self::NEXT,
                    'assets' => [
                        ['name' => 'gaiacp-'.self::NEXT.'.zip', 'url' => $address],
                        ['name' => 'gaiacp-'.self::NEXT.'.zip.sha256', 'url' => $address],
                    ],
                ]),
                '*' => Http::response('not ours'),
            ]);

            try {
                $this->updater()->update($this->updater()->latest(fresh: true));
                $this->fail("No exception: {$address}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('another address than api.github.com', $e->getMessage(), $address);
            }

            // Only the question about the latest release went out, so the token went nowhere else
            Http::assertSentCount(1);
            $this->assertFileExists("{$this->root}/app/Old.php", $address);
        }
    }

    /** @return array{0: string, 1: string} a secret key and its public key (base64), as php bin/release-key keygen makes them */
    private function keyPair(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return [sodium_crypto_sign_secretkey($pair), base64_encode(sodium_crypto_sign_publickey($pair))];
    }

    /** Http::fake() adds to the earlier fakes; each case needs its own. */
    private function freshHttp(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
    }

    public function test_with_a_trusted_key_only_a_release_signed_by_it_is_installed(): void
    {
        [$secret, $public] = $this->keyPair();
        [$otherSecret] = $this->keyPair();
        config(['gaiacp.updates.keys' => ['not a key', $public]]);

        $refused = [
            'not signed' => [[], 'not signed'],
            'signed by another key' => [['signedBy' => $otherSecret], 'trusted key'],
            // An older release's checksum, signed, served as this one's
            'signed for another zip' => [['signedBy' => $secret, 'checksumName' => 'gaiacp-0.0.1.zip'], 'gaiacp-0.0.1.zip'],
        ];

        foreach ($refused as $case => [$fake, $message]) {
            $this->freshHttp();
            $this->fakeGitHub(...$fake);

            try {
                $this->updater()->update($this->updater()->latest(fresh: true));
                $this->fail("No exception: {$case}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage(), $case);
            }

            $this->assertFileExists("{$this->root}/app/Old.php");
        }

        $this->freshHttp();
        $this->fakeGitHub(signedBy: $secret);
        $this->updater()->update($this->updater()->latest(fresh: true));

        $this->assertFileExists("{$this->root}/app/New.php");
        $this->assertSame([base64_decode($public)], Updater::keys());
    }

    public function test_bin_release_key_signs_what_the_updater_checks(): void
    {
        [$secret, $public] = $this->keyPair();
        $file = "{$this->dir}/gaiacp-".self::NEXT.'.zip.sha256';
        file_put_contents($file, hash('sha256', 'zip').'  gaiacp-'.self::NEXT.".zip\n");

        $sign = Process::env(['RELEASE_SIGNING_KEY' => base64_encode($secret)])->run([PHP_BINARY, base_path('bin/release-key'), 'sign', $file]);
        $this->assertTrue($sign->successful(), $sign->errorOutput());
        $this->assertTrue(sodium_crypto_sign_verify_detached(base64_decode(trim(file_get_contents("{$file}.sig"))), file_get_contents($file), base64_decode($public)));

        $this->assertTrue(Process::run([PHP_BINARY, base_path('bin/release-key'), 'verify', $file, $public])->successful());
        file_put_contents($file, 'changed', FILE_APPEND);
        $this->assertFalse(Process::run([PHP_BINARY, base_path('bin/release-key'), 'verify', $file, $public])->successful());
    }

    /** @param  array{restored?: list<string>, restoreError?: string}  $calls */
    private function failingMigration(array &$calls): void
    {
        $this->app->bind(Updater::class, function ($app) use (&$calls) {
            return new class($app->make(GitHubReleases::class), $calls) extends Updater
            {
                public function __construct(GitHubReleases $releases, private array &$calls)
                {
                    parent::__construct($releases);
                }

                protected function migrate(): void
                {
                    throw new RuntimeException('table exists');
                }

                protected function restoreDatabase(string $backup): void
                {
                    $this->calls['restored'][] = $backup;
                    $this->calls['down'] = app()->isDownForMaintenance();

                    if (isset($this->calls['restoreError'])) {
                        throw new RuntimeException($this->calls['restoreError']);
                    }
                }
            };
        });
    }

    public function test_a_failed_migration_puts_the_old_code_and_the_database_back(): void
    {
        $this->fakeGitHub();
        $calls = [];
        $this->failingMigration($calls);

        try {
            $this->updater()->update($this->updater()->latest(fresh: true));
            $this->fail('No exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('table exists', $e->getMessage());
            $this->assertStringContainsString('with the database as it was before', $e->getMessage());
        }

        $this->assertFileExists("{$this->root}/app/Old.php");
        $this->assertFileDoesNotExist("{$this->root}/app/New.php");
        $this->assertFileDoesNotExist("{$this->root}/README.md"); // new in the release: gone again
        $this->assertSame('<?php // old', file_get_contents("{$this->root}/vendor/autoload.php"));
        $this->assertSame('the data', file_get_contents("{$this->root}/database/database.sqlite"));
        $this->assertFileExists("{$this->root}/database/migrations/old.php");
        $this->assertFileExists("{$this->root}/plugins/Mine/Plugin.php");
        $this->assertFileExists("{$this->root}/plugins/Cpanel/Old.php");
        $this->assertTrue(is_link("{$this->root}/public/storage"));

        // The backup taken in maintenance mode is put back while still down, then the site comes up
        $backups = File::files($this->dir.'/backups');
        $this->assertCount(1, $backups);
        $this->assertSame([$backups[0]->getPathname()], $calls['restored']);
        $this->assertTrue($calls['down']);
        $this->assertFalse(app()->isDownForMaintenance());
        $this->assertStringContainsString('the database from the backup '.$backups[0]->getFilename().' were put back', ActivityLog::query()->where('event', 'update.failed')->value('description'));
    }

    public function test_when_the_database_cannot_be_put_back_the_site_stays_down(): void
    {
        $this->fakeGitHub();
        $calls = ['restoreError' => 'disk full'];
        $this->failingMigration($calls);

        try {
            $this->updater()->update($this->updater()->latest(fresh: true));
            $this->fail('No exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('disk full', $e->getMessage());
            $this->assertStringContainsString('gaiacp:restore', $e->getMessage());
        } finally {
            $down = app()->isDownForMaintenance();
            $this->artisan('up');
        }

        $this->assertTrue($down);
        $this->assertFileExists("{$this->root}/app/Old.php");
        $this->assertStringContainsString('stays in maintenance mode', ActivityLog::query()->where('event', 'update.failed')->value('description'));
    }

    public function test_a_git_checkout_and_an_older_release_are_refused(): void
    {
        $this->fakeGitHub();
        $release = $this->updater()->latest(fresh: true);

        mkdir("{$this->root}/.git");
        $this->expectExceptionMessage('Git checkout');
        $this->updater()->update($release);
    }

    public function test_a_release_that_is_not_newer_is_refused(): void
    {
        $this->fakeGitHub(version: Version::current());

        $this->expectExceptionMessage('is not newer');
        $this->updater()->update($this->updater()->latest(fresh: true));
    }

    public function test_the_page_shows_the_release_and_the_update_button(): void
    {
        $this->fakeGitHub();
        $this->actingAs(User::factory()->create());

        Livewire::test(Updates::class)
            ->assertSee('GaiaCP '.self::NEXT.' is available')
            // The date is the new release's, so the line names it
            ->assertSee('You have '.Version::current().'. '.self::NEXT.' was released on')
            ->assertSee('Updates</strong> from the panel', false)
            ->assertDontSee('<script>', false)
            ->assertActionVisible('update');

        mkdir("{$this->root}/.git");
        Livewire::test(Updates::class)
            ->assertSee('This copy runs from a Git checkout')
            ->assertActionHidden('update');
    }

    public function test_the_page_says_when_it_cannot_reach_the_releases(): void
    {
        Http::fake(['api.github.com/*' => Http::response(['message' => 'Not Found'], 404)]);
        $this->actingAs(User::factory()->create());

        Livewire::test(Updates::class)
            ->assertSee('Could not check for updates')
            ->assertSee('GAIACP_UPDATE_TOKEN')
            ->assertActionHidden('update');
    }

    public function test_the_page_explains_githubs_rate_limit(): void
    {
        Http::fake(['api.github.com/*' => Http::response(['message' => 'API rate limit exceeded for 203.0.113.7.'], 403, ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => (string) now()->addMinutes(20)->timestamp])]);
        $this->actingAs(User::factory()->create());

        Livewire::test(Updates::class)
            ->assertSee('Could not check for updates')
            ->assertSee('limit for requests without a token', false)
            ->assertSee('GAIACP_UPDATE_TOKEN')
            ->assertDontSee('GitHub answered 403');
    }

    public function test_another_403_still_says_what_github_answered(): void
    {
        Http::fake(['api.github.com/*' => Http::response(['message' => 'Resource not accessible by personal access token'], 403, ['X-RateLimit-Remaining' => '4999'])]);
        config(['gaiacp.updates.token' => 'github_pat_x']);
        $this->actingAs(User::factory()->create());

        Livewire::test(Updates::class)->assertSee('GitHub answered 403');
    }

    public function test_the_daily_check_rings_the_bell_once_per_new_release(): void
    {
        $super = User::factory()->create(['super_admin' => true]);
        $limited = User::factory()->create(['super_admin' => false]);
        $this->fakeGitHub();

        $this->artisan('gaiacp:check-for-update')->expectsOutputToContain('→ '.self::NEXT)->assertSuccessful();
        $this->artisan('gaiacp:check-for-update')->expectsOutputToContain('told before')->assertSuccessful();

        $this->assertSame(1, ActivityLog::query()->where('event', 'gaiacp.update_available')->count());
        $this->assertSame(['GaiaCP '.self::NEXT.' is out'], $super->notifications()->pluck('data')->pluck('title')->all());
        $this->assertStringContainsString('Settings → Updates', $super->notifications()->first()->data['body']);
        $this->assertSame(0, $limited->notifications()->count());
    }

    public function test_a_git_checkout_is_told_to_deploy(): void
    {
        $super = User::factory()->create(['super_admin' => true]);
        File::ensureDirectoryExists($this->root.'/.git');
        $this->fakeGitHub();

        $this->artisan('gaiacp:check-for-update')->assertSuccessful();

        $this->assertStringContainsString('deploy to update it', $super->notifications()->first()->data['body']);
    }

    public function test_the_daily_check_is_quiet_when_up_to_date(): void
    {
        $this->fakeGitHub(version: Version::current());

        $this->artisan('gaiacp:check-for-update')->expectsOutputToContain('is the latest')->assertSuccessful();

        $this->assertSame(0, ActivityLog::query()->where('event', 'gaiacp.update_available')->count());
    }

    public function test_the_daily_check_is_quiet_when_off_or_github_fails(): void
    {
        Http::fake(['api.github.com/*' => Http::response(['message' => 'Server Error'], 500)]);
        $this->artisan('gaiacp:check-for-update')->expectsOutputToContain('GitHub answered 500')->assertSuccessful();

        config(['gaiacp.updates.check' => false]);
        $this->artisan('gaiacp:check-for-update')->expectsOutputToContain('is off')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertSame(0, ActivityLog::query()->where('event', 'gaiacp.update_available')->count());
    }

    public function test_the_daily_summary_mentions_a_new_release(): void
    {
        $this->fakeGitHub();
        $this->artisan('gaiacp:check-for-update')->assertSuccessful();

        $summary = DailySummary::between(CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addMinute());

        $this->assertFalse($summary->isEmpty());
        $this->assertStringContainsString('GaiaCP '.self::NEXT.' is out', (new DailySummaryMail($summary))->render());
    }

    public function test_the_command_checks_and_updates(): void
    {
        $this->fakeGitHub();

        $this->artisan('gaiacp:update', ['--check' => true])
            ->expectsOutputToContain('GaiaCP '.self::NEXT.' is available')
            ->assertSuccessful();
        $this->assertFileExists("{$this->root}/app/Old.php");

        $this->artisan('gaiacp:update', ['--no-interaction' => true])
            ->expectsOutputToContain('Updated to GaiaCP '.self::NEXT)
            ->assertSuccessful();
        $this->assertFileExists("{$this->root}/app/New.php");
    }

    /**
     * gaiacp:auto-update in a PHP process of its own that runs out of memory during that step.
     *
     * @return array{output: string, storage: string, db: PDO, version: string}
     */
    private function updateThatRunsOutOfMemory(string $during): array
    {
        $version = $this->next('patch');
        $zip = $this->releaseZip($version);
        $checksum = hash('sha256', $zip)."  gaiacp-{$version}.zip\n";
        $secret = $this->autoOn();
        $assets = 'https://api.github.com/repos/tetterip/GaiaCP/releases/assets';
        $storage = $this->dir.'/storage';
        foreach (['app/private', 'framework/cache/data', 'framework/views', 'logs'] as $folder) {
            File::ensureDirectoryExists("{$storage}/{$folder}");
        }
        touch($database = $this->dir.'/data.sqlite');

        file_put_contents("{$this->dir}/case", serialize([
            'storage' => $storage,
            'during' => $during,
            'config' => ['gaiacp.updates' => config('gaiacp.updates'), 'gaiacp.backups.directory' => $this->dir.'/backups'],
            'http' => [
                'api.github.com/repos/tetterip/GaiaCP/releases/latest' => json_encode([
                    'tag_name' => "v{$version}",
                    'body' => 'A fix',
                    'published_at' => '2026-10-11T08:00:00Z',
                    'html_url' => 'https://github.com/tetterip/GaiaCP/releases',
                    'assets' => [
                        ['name' => "gaiacp-{$version}.zip", 'url' => "{$assets}/1"],
                        ['name' => "gaiacp-{$version}.zip.sha256", 'url' => "{$assets}/2"],
                        ['name' => "gaiacp-{$version}.zip.sha256.sig", 'url' => "{$assets}/3"],
                    ],
                ]),
                substr("{$assets}/1", 8) => $zip,
                substr("{$assets}/2", 8) => $checksum,
                substr("{$assets}/3", 8) => base64_encode(sodium_crypto_sign_detached($checksum, $secret)),
            ],
        ]));

        $result = Process::timeout(120)
            ->env(['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'CACHE_STORE' => 'database', 'MAIL_MAILER' => 'log', 'LOG_CHANNEL' => 'single'])
            ->run([PHP_BINARY, base_path('tests/Fixtures/update-cut-short.php'), "{$this->dir}/case"]);
        $output = $result->output().$result->errorOutput();

        $this->assertFalse($result->successful(), $output);
        $this->assertStringContainsString('The site is down', $output);
        $this->assertStringContainsString('Allowed memory size', $output);

        return ['output' => $output, 'storage' => $storage, 'db' => new PDO("sqlite:{$database}"), 'version' => $version];
    }

    /** What an update that PHP cut short leaves behind is what a failed one does: the site up, a log line, an email. */
    private function assertUpdateGaveUp(array $run, string $stage): void
    {
        $this->assertFileDoesNotExist($run['storage'].'/framework/down', $run['output']);
        $this->assertFileDoesNotExist($run['storage'].'/framework/maintenance.php');
        $this->assertSame([], glob($this->dir.'/backups/*.sql'));
        $this->assertSame(0, (int) $run['db']->query("SELECT COUNT(*) FROM cache_locks WHERE \"key\" LIKE '%updates.running'")->fetchColumn(), 'another update can start');

        $logs = $run['db']->query("SELECT description, properties FROM activity_logs WHERE event = 'update.failed'")->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(1, $logs);
        $this->assertSame($stage, json_decode($logs[0]['properties'], true)['stage']);
        $this->assertStringContainsString('Allowed memory size', $logs[0]['description']);

        $emails = file_get_contents($run['storage'].'/logs/laravel.log');
        $this->assertStringContainsString('To: super@example.com', $emails);
        $this->assertStringContainsString("The automatic update to GaiaCP {$run['version']} failed", $emails);
    }

    public function test_when_php_stops_during_the_backup_the_site_comes_back_up(): void
    {
        $run = $this->updateThatRunsOutOfMemory('backup');

        $this->assertUpdateGaveUp($run, 'backup');
        $this->assertDirectoryDoesNotExist($run['storage'].'/app/private/updates/'.$run['version']);
        $this->assertFileExists("{$this->root}/app/Old.php");
    }

    public function test_when_php_stops_during_the_database_changes_the_old_code_and_database_come_back(): void
    {
        $run = $this->updateThatRunsOutOfMemory('migrate');

        $this->assertUpdateGaveUp($run, 'migrate');
        $this->assertFileExists("{$this->root}/app/Old.php");
        $this->assertFileDoesNotExist("{$this->root}/app/New.php");
        $this->assertFalse($run['db']->query("SELECT name FROM sqlite_master WHERE name = 'half_made'")->fetchColumn());
    }

    /** The next version of this one at that level: 1.0.0 → 1.0.1 / 1.1.0 / 2.0.0. */
    private function next(string $level): string
    {
        [$major, $minor, $patch] = array_map('intval', explode('.', (string) preg_replace('/[-+].*$/', '', Version::current())));

        return match ($level) {
            'patch' => "{$major}.{$minor}.".($patch + 1),
            'minor' => "{$major}.".($minor + 1).'.0',
            default => ($major + 1).'.0.0',
        };
    }

    /** Automatic updates on, with a trusted key; returns the secret key that signs releases. */
    private function autoOn(string $level = 'patch'): string
    {
        [$secret, $public] = $this->keyPair();
        config([
            'gaiacp.updates.keys' => [$public],
            'gaiacp.updates.auto' => ['enabled' => true, 'level' => $level, 'time' => '04:00', 'wait_days' => 2],
        ]);

        return $secret;
    }

    /** The Http::fake() pattern of this site's own pages. */
    private function site(): string
    {
        return preg_replace('#^https?://#', '', url('/')).'/*';
    }

    public function test_the_bell_tells_the_other_super_admins_about_an_update(): void
    {
        $super = User::factory()->create(['super_admin' => true]);

        ActivityLog::record('update.completed', 'Updated', properties: ['from' => '1.0.0', 'to' => '1.0.1', 'auto' => true]);

        $this->assertSame('GaiaCP was updated to 1.0.1', $super->notifications()->first()->data['title']);
        $this->assertSame('Installed automatically, from 1.0.0.', $super->notifications()->first()->data['body']);
    }

    /** The database restore, recorded instead of run (SQLite in memory can't be restored from a file). */
    private function recordedRestore(array &$calls): void
    {
        $this->app->bind(Updater::class, function ($app) use (&$calls) {
            return new class($app->make(GitHubReleases::class), $calls) extends Updater
            {
                public function __construct(GitHubReleases $releases, private array &$calls)
                {
                    parent::__construct($releases);
                }

                protected function restoreDatabase(string $backup): void
                {
                    $this->calls['restored'][] = $backup;
                }
            };
        });
    }

    public function test_the_health_check_asks_the_new_code_and_the_site_before_coming_back_up(): void
    {
        config(['gaiacp.updates.health_check' => true]);
        $this->fakeGitHub();
        Http::fake([$this->site() => Http::response('home')]);
        Process::fake(['*gaiacp:check-install*' => Process::result('GaiaCP '.self::NEXT.' works')]);

        $this->updater()->update($this->updater()->latest(fresh: true));

        $this->assertFileExists("{$this->root}/app/New.php");
        Process::assertRan(fn ($process) => $process->path === $this->root && in_array(self::NEXT, (array) $process->command, true));
        // Through the maintenance bypass: the secret is the path
        Http::assertSent(fn ($request) => str_starts_with($request->url(), url('/').'/') && strlen(basename($request->url())) === 40);
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_a_new_version_that_does_not_start_or_answers_with_an_error_is_put_back(): void
    {
        config(['gaiacp.updates.health_check' => true]);
        $cases = [
            'does not start' => [Process::result('', 'PHP Fatal error: Class not found', 255), Http::response('home'), 'does not start'],
            'error page' => [Process::result('GaiaCP '.self::NEXT.' works'), Http::response('oops', 500), 'answers the site\'s home page with an error (500)'],
        ];

        foreach ($cases as $case => [$process, $site, $message]) {
            $calls = [];
            $this->recordedRestore($calls);
            $this->freshHttp();
            $this->fakeGitHub();
            Http::fake([$this->site() => $site]);
            Process::fake(['*' => $process]);

            try {
                $this->updater()->update($this->updater()->latest(fresh: true));
                $this->fail("No exception: {$case}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage(), $case);
                $this->assertStringContainsString('with the database as it was before', $e->getMessage(), $case);
            }

            $this->assertFileExists("{$this->root}/app/Old.php", $case);
            $this->assertFileDoesNotExist("{$this->root}/app/New.php", $case);
            $this->assertCount(1, $calls['restored'], $case);
            $this->assertFalse(app()->isDownForMaintenance(), $case);
        }

        $this->assertSame(['migrate', 'migrate'], ActivityLog::query()->where('event', 'update.failed')->pluck('properties')->pluck('stage')->all());
    }

    public function test_a_site_that_cannot_reach_itself_is_not_held_against_the_release(): void
    {
        config(['gaiacp.updates.health_check' => true]);
        $this->fakeGitHub();
        Http::fake([$this->site() => fn () => throw new ConnectionException('Connection refused')]);
        Process::fake(['*' => Process::result('GaiaCP '.self::NEXT.' works')]);

        $this->updater()->update($this->updater()->latest(fresh: true));

        $this->assertFileExists("{$this->root}/app/New.php");
    }

    public function test_an_update_does_not_start_while_another_runs(): void
    {
        $this->fakeGitHub();
        $lock = Cache::lock('gaiacp.updates.running', 60);
        $lock->get();

        try {
            $this->expectExceptionMessage('Another update is running');
            $this->updater()->update($this->updater()->latest(fresh: true));
        } finally {
            $lock->release();
            $this->assertFileExists("{$this->root}/app/Old.php");
        }
    }

    public function test_check_install_says_whether_this_copy_works(): void
    {
        $this->artisan('gaiacp:check-install', ['version' => Version::current()])
            ->expectsOutput('GaiaCP '.Version::current().' works')
            ->assertSuccessful();

        $this->artisan('gaiacp:check-install', ['version' => '0.0.1'])
            ->expectsOutputToContain('not 0.0.1')
            ->assertFailed();
    }

    public function test_automatic_updates_install_a_fix_release_and_email_the_super_admins(): void
    {
        Notification::fake();
        $super = User::factory()->create(['super_admin' => true]);
        $quiet = User::factory()->create(['super_admin' => true, 'system_emails' => false]);
        $limited = User::factory()->create(['super_admin' => false]);
        $version = $this->next('patch');
        $this->fakeGitHub(version: $version, signedBy: $this->autoOn());

        $this->artisan('gaiacp:auto-update', ['--dry-run' => true])->expectsOutputToContain('Would update GaiaCP '.Version::current()." to {$version}")->assertSuccessful();
        $this->assertFileExists("{$this->root}/app/Old.php");

        $this->artisan('gaiacp:auto-update')->expectsOutputToContain("Updated to GaiaCP {$version}")->assertSuccessful();

        $this->assertFileExists("{$this->root}/app/New.php");
        $log = ActivityLog::query()->where('event', 'update.completed')->sole();
        $this->assertTrue($log->properties['auto']);
        Notification::assertSentTo($super, AutoUpdateReport::class, fn (AutoUpdateReport $report) => $report->error === null && $report->to === $version);
        Notification::assertNotSentTo([$quiet, $limited], AutoUpdateReport::class);
    }

    public function test_automatic_updates_leave_bigger_steps_new_releases_and_unsafe_copies_alone(): void
    {
        $patch = $this->next('patch');
        $minor = $this->next('minor');
        $major = $this->next('major');

        $expect = function (string $version, string $output, array $fake = []) {
            $this->freshHttp();
            $this->fakeGitHub(...['version' => $version, ...$fake]);
            $this->artisan('gaiacp:auto-update')->expectsOutputToContain($output)->assertSuccessful();
            $this->assertFileExists("{$this->root}/app/Old.php");
        };

        $expect($patch, 'is off');

        $secret = $this->autoOn();
        $expect($minor, 'bigger step', ['signedBy' => $secret]);
        $expect($major, 'bigger step', ['signedBy' => $secret]);
        config(['gaiacp.updates.auto.level' => 'minor']);
        $expect($major, 'bigger step', ['signedBy' => $secret]);
        $this->assertTrue(app(AutoUpdates::class)->allows(new Release($minor, '', null, '', null, '')));

        // Published two days ago less a minute
        $this->travelTo(CarbonImmutable::parse('2026-10-13T07:59:00Z'));
        $expect($patch, 'waits until', ['signedBy' => $secret]);
        $this->travelBack();

        config(['gaiacp.updates.keys' => []]);
        $expect($patch, 'No release signing key');
        config(['gaiacp.updates.keys' => [$this->keyPair()[1]], 'gaiacp.updates.docker' => true]);
        $expect($patch, 'Docker');
        config(['gaiacp.updates.docker' => false]);
        mkdir("{$this->root}/.git");
        $expect($patch, 'Git checkout');

        $this->assertSame(0, ActivityLog::query()->whereIn('event', ['update.completed', 'update.failed'])->count());
    }

    public function test_a_failed_or_skipped_version_is_not_tried_again_by_itself(): void
    {
        Notification::fake();
        $super = User::factory()->create(['super_admin' => true]);
        $version = $this->next('patch');
        $secret = $this->autoOn();
        $calls = [];
        $this->failingMigration($calls);
        $this->fakeGitHub(version: $version, signedBy: $secret);

        $this->artisan('gaiacp:auto-update')->expectsOutputToContain('table exists')->assertFailed();
        Notification::assertSentTo($super, AutoUpdateReport::class, fn (AutoUpdateReport $report) => str_contains((string) $report->error, 'table exists') && ! $report->again);

        $this->artisan('gaiacp:auto-update')->expectsOutputToContain('failed before')->assertSuccessful();
        $this->assertSame(1, ActivityLog::query()->where('event', 'update.failed')->count());

        // Skipped
        ActivityLog::query()->delete();
        ActivityLog::record('update.skipped', 'skipped', properties: ['version' => $version]);
        $this->artisan('gaiacp:auto-update')->expectsOutputToContain('was skipped')->assertSuccessful();
    }

    public function test_a_failed_download_is_tried_again_the_next_day(): void
    {
        Notification::fake();
        User::factory()->create(['super_admin' => true]);
        $version = $this->next('patch');
        $this->fakeGitHub(version: $version, checksum: str_repeat('0', 64), signedBy: $this->autoOn());

        $this->artisan('gaiacp:auto-update')->expectsOutputToContain('SHA-256')->assertFailed();
        Notification::assertSentTimes(AutoUpdateReport::class, 1);
        $this->assertTrue(Notification::sent(User::query()->first(), AutoUpdateReport::class)->first()->again);
        $this->assertFalse(app(AutoUpdates::class)->failedBefore($version));
    }

    public function test_the_page_turns_automatic_updates_on_and_says_when_the_release_goes_in(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-12T10:00:00', config('app.timezone')));
        $version = $this->next('patch');
        [$secret, $public] = $this->keyPair();
        config(['gaiacp.updates.keys' => [$public]]);
        $this->fakeGitHub(version: $version, signedBy: $secret);
        $this->actingAs(User::factory()->create());

        Livewire::test(Updates::class)
            ->assertSee('Install updates automatically')
            ->assertActionHidden('skip')
            ->fillForm(['updates' => ['auto' => ['enabled' => true, 'level' => 'patch', 'time' => '04:30', 'wait_days' => 2]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(config('gaiacp.updates.auto.enabled'));
        $this->assertSame('04:30', Setting::query()->where('key', 'updates.auto.time')->value('value'));

        // Published 2026-10-11 08:00 UTC, two days to wait, at 04:30: the 14th
        Livewire::test(Updates::class)
            ->assertSee("GaiaCP {$version} will be installed on 14/10/2026 04:30")
            ->assertActionVisible('skip')
            ->callAction('skip');

        $this->assertTrue(app(AutoUpdates::class)->skipped($version));
        Livewire::test(Updates::class)->assertSee("{$version} was skipped.")->assertActionHidden('skip');
    }

    public function test_the_switch_cannot_be_turned_on_where_it_cannot_work(): void
    {
        $this->fakeGitHub();
        mkdir("{$this->root}/.git");
        $this->actingAs(User::factory()->create());

        Livewire::test(Updates::class)
            ->assertSee('Not available on this copy')
            ->call('save');

        $this->assertFalse((bool) Setting::query()->where('key', 'updates.auto.enabled')->value('value'));
    }

    public function test_the_bell_says_when_a_new_release_will_be_installed_by_itself(): void
    {
        $super = User::factory()->create(['super_admin' => true]);
        $version = $this->next('patch');
        $this->fakeGitHub(version: $version, signedBy: $this->autoOn());

        $this->artisan('gaiacp:check-for-update')->assertSuccessful();

        $this->assertStringContainsString('It will be installed automatically on', $super->notifications()->first()->data['body']);
    }
}
