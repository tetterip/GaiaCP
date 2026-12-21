<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\AutoUpdateReport;
use App\Support\Version;
use App\Updates\AutoUpdates;
use App\Updates\Updater;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Daily at Settings → System → Updates → time: installs the latest release by itself when App\Updates\AutoUpdates
 * allows it, then emails the super admins (Receive system emails) how it went; the bell has it too (update.completed /
 * update.failed). Does nothing while Install updates automatically is off.
 */
#[Signature('gaiacp:auto-update {--dry-run : Only say what it would do}')]
#[Description('Install the latest GaiaCP release by itself when Settings → Updates allows it')]
class AutoUpdate extends Command
{
    public function handle(Updater $updater, AutoUpdates $auto): int
    {
        if (! AutoUpdates::enabled()) {
            $this->info('Installing updates automatically is off (Settings → Updates).');

            return self::SUCCESS;
        }

        if ($blocker = $auto->blocker()) {
            $this->warn($blocker);

            return self::SUCCESS;
        }

        try {
            $release = $updater->latest(fresh: true);
        } catch (Throwable $e) {
            $this->warn('Could not check for updates: '.$e->getMessage());

            return self::SUCCESS; // tomorrow's run tries again
        }

        if ($release === null || ($reason = $auto->reasonNotPlanned($release)) !== null) {
            $this->info($reason ?? 'No release has been published yet.');

            return self::SUCCESS;
        }

        if ($auto->earliest($release)->isFuture()) {
            $this->info("GaiaCP {$release->version} waits until ".$auto->earliest($release)->timezone(config('app.timezone'))->format('Y-m-d H:i').'.');

            return self::SUCCESS;
        }

        $from = Version::current();

        if ($problems = $updater->problems()) {
            $message = implode(' ', $problems);
            $this->warn($message);

            // Once per version: the next days try again quietly until it is fixed or a newer release is out
            $told = ActivityLog::query()->where('event', 'update.failed')->where('properties->to', $release->version)
                ->where('properties->stage', 'preflight')->exists();
            if (! $told) {
                ActivityLog::record('update.failed', "Automatic update from {$from} to {$release->version} did not start: {$message}", properties: ['from' => $from, 'to' => $release->version, 'stage' => 'preflight', 'auto' => true]);
                $this->report($from, $release->version, $message, again: true);
            }

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->info("Would update GaiaCP {$from} to {$release->version}.");

            return self::SUCCESS;
        }

        $failed = function (string $message) use ($auto, $from, $release) {
            $this->error($message);
            $this->report($from, $release->version, $message, again: ! $auto->failedBefore($release->version));
        };

        try {
            $updater->update($release, fn (string $step) => $this->line("  {$step}..."), auto: true, stopped: $failed);
        } catch (Throwable $e) {
            $failed($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Updated to GaiaCP {$release->version}.");
        $this->report($from, $release->version);

        return self::SUCCESS;
    }

    /** @param  string|null  $error  null when it went well */
    private function report(string $from, string $to, ?string $error = null, bool $again = false): void
    {
        $admins = User::query()->admins()->where('active', true)->where('super_admin', true)->where('system_emails', true)->get();

        foreach ($admins as $admin) {
            try {
                $admin->notify(new AutoUpdateReport($from, $to, $error, $again));
            } catch (Throwable $e) {
                Log::error('Automatic update email failed', ['user_id' => $admin->id, 'error' => $e->getMessage()]);
                ActivityLog::record('email.failed', "Automatic update email to {$admin->email} failed: {$e->getMessage()}");
            }
        }
    }
}
