<?php

namespace App\Console\Commands;

use App\Support\Version;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Run by App\Updates\Updater in a fresh PHP process after an update, while the site is still in maintenance mode:
 * the new code starts (every provider and plugin boots), it is the version just installed, and its database answers
 * with every migration run. Says "GaiaCP <version> works" when all is well.
 */
#[Signature('gaiacp:check-install {version? : The version that should be installed}')]
#[Description('Check that this copy of GaiaCP starts, is the expected version and has its database up to date')]
class CheckInstall extends Command
{
    public function handle(Migrator $migrator): int
    {
        $version = Version::current();
        $expected = $this->argument('version');

        if ($expected !== null && $expected !== $version) {
            $this->error("This copy is GaiaCP {$version}, not {$expected}.");

            return self::FAILURE;
        }

        try {
            DB::connection()->getPdo();

            $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);
            $pending = array_diff(array_keys($files), $migrator->getRepository()->getRan());
        } catch (Throwable $e) {
            $this->error('The database does not answer: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($pending !== []) {
            $this->error('Migrations not run: '.implode(', ', array_slice(array_values($pending), 0, 5)));

            return self::FAILURE;
        }

        $this->info("GaiaCP {$version} works");

        return self::SUCCESS;
    }
}
