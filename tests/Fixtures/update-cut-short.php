<?php

/**
 * Run by UpdatesTest in a PHP process of its own, as nothing can test a fatal error from inside the process it ends:
 * gaiacp:auto-update, with PHP running out of memory in the middle of the backup or of the database changes.
 */

use App\Backups\DatabaseDumper;
use App\Models\User;
use App\Updates\GitHubReleases;
use App\Updates\Updater;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/** @var array{storage: string, config: array<string, mixed>, http: array<string, string>, during: 'backup'|'migrate'} $case */
$case = unserialize((string) file_get_contents($argv[1]));

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->useStoragePath($case['storage']);
$app->make(Kernel::class)->bootstrap();

config($case['config']);
Http::preventStrayRequests();
Http::fake(array_map(fn (string $body) => Http::response($body), $case['http']));
Artisan::call('migrate', ['--force' => true]);
User::factory()->create(['super_admin' => true, 'email' => 'super@example.com']);

function run_out_of_memory(): never
{
    echo app()->isDownForMaintenance() ? "The site is down\n" : "The site is up\n";
    ini_set('memory_limit', (string) (memory_get_usage(true) + 16 * 1048576));

    for ($hog = []; ;) {
        $hog[] = str_repeat('x', 1000);
    }
}

if ($case['during'] === 'backup') {
    $app->bind(DatabaseDumper::class, fn () => new class extends DatabaseDumper
    {
        public function dump(string $path, ?string $connection = null, array $withoutData = []): int
        {
            file_put_contents($path, '-- half a dump');
            run_out_of_memory();
        }
    });
} else {
    $app->bind(Updater::class, fn ($app) => new class($app->make(GitHubReleases::class)) extends Updater
    {
        protected function migrate(): void
        {
            Schema::create('half_made', fn ($table) => $table->id());
            run_out_of_memory();
        }
    });
}

exit(Artisan::call('gaiacp:auto-update'));
