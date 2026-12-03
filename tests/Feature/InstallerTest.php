<?php

namespace Tests\Feature;

use App\Install\Installer;
use App\Models\Setting;
use App\Models\User;
use App\Support\Health\SpeedCaches;
use Dotenv\Dotenv;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        // The installer's .env and lock file in a folder of their own, not this checkout's
        $this->dir = sys_get_temp_dir().'/gaiacp-install-'.uniqid();
        mkdir($this->dir);
        $this->app->useEnvironmentPath($this->dir);
        // The installer keeps its throttle in the file cache: a folder of its own, so no test inherits another's attempts
        config(['gaiacp.install_lock' => $this->dir.'/installed', 'cache.stores.file.path' => $this->dir.'/cache']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    private function installer(): Installer
    {
        return app(Installer::class);
    }

    /** Past the first page, as whoever typed the setup code from the server's files. */
    private function unlock(): static
    {
        return $this->withSession(['install.unlocked' => true]);
    }

    private function freshDatabase(): void
    {
        $this->installer()->useDatabase(['driver' => 'sqlite', 'database' => $this->dir.'/gaiacp.sqlite']);
        $this->installer()->migrate();
    }

    /** The Docker image links .env into the storage volume, where the file is made on the first install. */
    public function test_a_linked_env_file_is_written_where_the_link_points(): void
    {
        mkdir($this->dir.'/storage');
        symlink('storage/.env', $this->dir.'/.env');

        $this->assertTrue($this->installer()->webInstallerOpen());
        $check = collect($this->installer()->requirements())->firstWhere('value', 'Writable');
        $this->assertNotNull($check, 'the .env check passes');

        $this->installer()->prepareEnvironment();

        $this->assertStringContainsString('APP_KEY=base64:', (string) file_get_contents($this->dir.'/storage/.env'));
        $this->assertTrue(is_link($this->dir.'/.env'));
    }

    public function test_an_existing_install_keeps_the_installer_closed_and_gets_its_lock(): void
    {
        file_put_contents($this->dir.'/.env', "APP_KEY=base64:abc\n");

        $this->get('/install')->assertNotFound();
        $this->assertFileExists($this->dir.'/installed');
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_a_new_copy_goes_to_the_installer_which_writes_env_with_a_key(): void
    {
        $this->get('/admin')->assertRedirect('/install');
        $this->get('/')->assertRedirect('/install');

        $env = $this->installer()->readEnv();
        $this->assertStringStartsWith('base64:', $env['APP_KEY']);
        $this->assertSame('open', $env[Installer::MARKER]);
        $this->assertSame('production', $env['APP_ENV']);
        $this->assertSame('false', $env['APP_DEBUG']);
        $this->assertSame('file', $env['CACHE_STORE']); // System health → Speed starts fine
        $this->assertSame('file', $env['SESSION_DRIVER']);

        $this->get('/install')->assertOk()
            ->assertSee('PHP version')
            ->assertSee('.env file')
            ->assertSee('comes with no warranty')
            ->assertSee('https://www.gnu.org/licenses/gpl-3.0.html', false)
            ->assertSee(route('install.unlock'))
            // The admin panel's look, light only, with the GaiaCP logo
            ->assertSee('<meta name="color-scheme" content="light">', false)
            ->assertSee('images/gaiacp/logo.svg', false)
            ->assertDontSee('prefers-color-scheme: dark', false);

        // A second visit keeps the key
        $this->get('/install')->assertOk();
        $this->assertSame($env['APP_KEY'], $this->installer()->readEnv()['APP_KEY']);
    }

    public function test_the_installer_speaks_greek_when_asked(): void
    {
        $this->get('/install?lang=el')->assertOk()->assertSee('Εγκατάσταση GaiaCP')
            // the language menu: the current code on its button, each language named in its own
            ->assertSee('<details class="langs">', false)
            ->assertSee('aria-label="Γλώσσα: Ελληνικά (EL)"', false)
            ->assertSee('<a href="?lang=el" lang="el" aria-current="true">', false)
            ->assertSee('<a href="?lang=en" lang="en">', false);
        $this->unlock()->get('/install/database')->assertOk()->assertSee('Σύνδεση και δημιουργία πινάκων');
    }

    public function test_the_database_step_needs_the_server_details_for_mysql(): void
    {
        $this->get('/install');

        $this->unlock()->post('/install/database', ['driver' => 'mysql'])->assertSessionHasErrors(['host', 'database', 'username']);
        $this->post('/install/database', ['driver' => 'oracle'])->assertSessionHasErrors('driver');
    }

    public function test_the_admin_step_waits_for_the_tables(): void
    {
        $this->get('/install');
        $this->installer()->useDatabase(['driver' => 'sqlite', 'database' => $this->dir.'/empty.sqlite']);

        $this->unlock()->get('/install/admin')->assertRedirect(route('install.database'));
    }

    public function test_finishing_creates_the_admin_saves_the_business_and_locks_the_installer(): void
    {
        $this->mock(SpeedCaches::class)->shouldReceive('buildAfterResponse')->once(); // a live site caches its config at the end
        $this->get('/install?lang=el');
        $this->freshDatabase();

        $this->unlock()->get('/install/admin')->assertOk()->assertSee('Όνομα επιχείρησης')
            ->assertSee('name="usage_statistics" value="1" checked', false)->assertSee('&quot;version&quot;', false);
        $this->assertFileExists($this->dir.'/install-code.txt');

        $this->post('/install/admin', [
            'company' => 'Acme Hosting',
            'company_email' => 'info@acme.gr',
            'url' => 'https://clients.example.com/',
            'name' => 'Alex',
            'email' => 'admin@acme.gr',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'timezone' => 'America/New_York',
            'date_format' => 'm/d/Y',
            'country' => 'US',
            'currency' => 'USD',
            'usage_statistics' => '1',
        ])->assertOk()->assertSee('schedule:run')->assertSee('https://clients.example.com/admin');

        $admin = User::where('email', 'admin@acme.gr')->firstOrFail();
        $this->assertTrue($admin->canAccessPanel(filament()->getPanel('admin')));
        $this->assertSame('el', $admin->locale);
        $this->assertSame('Acme Hosting', config('gaiacp.company.name'));
        $this->assertDatabaseHas('activity_logs', ['event' => 'install.completed']);

        $env = $this->installer()->readEnv();
        $this->assertArrayNotHasKey(Installer::MARKER, $env);
        $this->assertSame('Acme Hosting', $env['APP_NAME']);
        $this->assertSame('https://clients.example.com', $env['APP_URL']);
        $this->assertSame('USD', $env['GAIACP_CURRENCY']);
        $this->assertSame(['USD'], DB::table('currencies')->pluck('code')->all());
        $this->assertSame('America/New_York', Setting::query()->find('region.timezone')->value);
        $this->assertSame('m/d/Y', Setting::query()->find('region.date_format')->value);
        $this->assertSame('US', Setting::query()->find('region.country')->value);
        $this->assertTrue(Setting::query()->find('usage_statistics.enabled')->value);
        $this->assertSame('America/New_York', date_default_timezone_get());
        $this->assertSame($this->dir.'/gaiacp.sqlite', $env['DB_DATABASE']);
        $this->assertFileExists($this->dir.'/installed');
        $this->assertFileDoesNotExist($this->dir.'/install-code.txt');

        $this->get('/install')->assertNotFound();
        $this->post('/install/admin', [])->assertNotFound();
    }

    public function test_the_admin_must_be_valid(): void
    {
        $this->get('/install');
        $this->freshDatabase();

        $this->unlock()->post('/install/admin', ['company' => 'X', 'name' => 'A', 'email' => 'not-an-email', 'password' => 'short', 'password_confirmation' => 'other'])
            ->assertSessionHasErrors(['email', 'password']);
        $this->assertSame(0, User::count());
        $this->assertFileDoesNotExist($this->dir.'/installed');
    }

    public function test_only_whoever_reads_the_setup_code_from_the_server_gets_past_the_first_page(): void
    {
        // A passer-by: the first page asks for the code, every other step sends them back to it
        $this->get('/install')->assertOk()->assertSee('Setup code')->assertSee('storage/app/private/install-code.txt')
            ->assertDontSee('href="'.route('install.database').'"', false);
        $code = trim((string) file_get_contents($this->dir.'/install-code.txt'));
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code);

        $this->get('/install/database')->assertRedirect(route('install'));
        $this->post('/install/database', ['driver' => 'sqlite'])->assertRedirect(route('install'));
        $this->get('/install/admin')->assertRedirect(route('install'));
        $this->post('/install/admin', ['company' => 'X'])->assertRedirect(route('install'));
        $this->assertFileDoesNotExist($this->dir.'/installed');

        $this->post('/install', ['code' => 'AAAA-BBBB-CCCC'])->assertSessionHasErrors('code');
        $this->get('/install/database')->assertRedirect(route('install'));

        // The owner, copying it in lower case without the dashes; the code stays the same between visits
        $this->post('/install', ['code' => strtolower(str_replace('-', ' ', $code))])->assertRedirect(route('install.database'));
        $this->get('/install/database')->assertOk();
        $this->get('/install')->assertOk()->assertSee('href="'.route('install.database').'"', false);
        $this->assertSame($code, trim((string) file_get_contents($this->dir.'/install-code.txt')));
    }

    public function test_guessing_the_setup_code_is_slowed_down(): void
    {
        $this->get('/install');

        for ($i = 0; $i < 10; $i++) {
            $this->post('/install', ['code' => 'WRONG-'.$i])->assertSessionHasErrors('code');
        }
        $this->post('/install', ['code' => 'WRONG'])->assertStatus(429);
    }

    /** Before the install the database store has no tables (or no SQLite file), so the throttle must not use it. */
    public function test_the_setup_code_works_before_there_is_a_database(): void
    {
        config([
            'database.connections.missing' => ['driver' => 'sqlite', 'database' => $this->dir.'/missing.sqlite', 'prefix' => ''],
            'cache.default' => 'database',
            'cache.stores.database.connection' => 'missing',
        ]);
        $this->app->forgetInstance(RateLimiter::class);
        app(RateLimiter::class); // made at boot, as on a server

        $this->get('/install')->assertOk();
        $code = trim((string) file_get_contents($this->dir.'/install-code.txt'));

        $this->post('/install', ['code' => 'AAAA-BBBB-CCCC'])->assertSessionHasErrors('code');
        $this->post('/install', ['code' => $code])->assertRedirect(route('install.database'));
    }

    public function test_the_command_installs_without_questions(): void
    {
        $this->artisan('gaiacp:install', [
            '--no-interaction' => true,
            '--db-connection' => 'sqlite',
            '--db-database' => $this->dir.'/cli.sqlite',
            '--company' => 'Test Co',
            '--url' => 'https://billing.example.com',
            '--admin-name' => 'Admin',
            '--admin-email' => 'cli@example.com',
            '--admin-password' => 'password1',
            '--timezone' => 'Europe/Berlin',
            '--country' => 'de',
        ])->expectsOutputToContain('https://billing.example.com/admin')
            ->expectsOutputToContain('schedule:run')
            ->assertSuccessful();

        $this->assertTrue(User::where('email', 'cli@example.com')->exists());
        $this->assertSame('Europe/Berlin', Setting::query()->find('region.timezone')->value);
        $this->assertSame('DE', Setting::query()->find('region.country')->value);
        $this->assertSame('d/m/Y', Setting::query()->find('region.date_format')->value);
        $this->assertSame(['EUR'], DB::table('currencies')->pluck('code')->all());
        $this->assertNull(Setting::query()->find('usage_statistics.enabled'), 'unattended: nobody answered, so the panel asks');
        $this->assertFileExists($this->dir.'/installed');
        $this->assertStringStartsWith('base64:', $this->installer()->readEnv()['APP_KEY']);

        $this->artisan('gaiacp:install', ['--no-interaction' => true])->expectsOutputToContain('already installed')->assertSuccessful();
    }

    public function test_env_values_survive_quoting(): void
    {
        $this->installer()->prepareEnvironment();
        $values = ['DB_PASSWORD' => 'p@ss w$rd"x', 'DB_USERNAME' => "it's \$HOME", 'APP_NAME' => 'Ταχύ Hosting', 'DB_HOST' => 'db.example.com'];
        $this->installer()->writeEnv($values);

        $parsed = Dotenv::parse((string) file_get_contents($this->dir.'/.env'));
        foreach ($values as $key => $value) {
            $this->assertSame($value, $parsed[$key], $key);
            $this->assertSame($value, $this->installer()->readEnv()[$key], $key);
        }

        // In place, not appended again; the commented-out example line is reused
        $this->assertSame(1, preg_match_all('/^DB_HOST=/m', (string) file_get_contents($this->dir.'/.env')));
        $this->assertSame(0, preg_match_all('/^# DB_HOST=/m', (string) file_get_contents($this->dir.'/.env')));
    }

    public function test_a_new_sqlite_database_runs_in_wal_mode(): void
    {
        $this->installer()->useDatabase(['driver' => 'sqlite', 'database' => $this->dir.'/wal.sqlite']);

        $this->assertSame('wal', DB::connection('sqlite')->selectOne('PRAGMA journal_mode')->journal_mode);
    }
}
