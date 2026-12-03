<?php

namespace App\Console\Commands;

use App\Support\UsageStatistics;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('gaiacp:usage-statistics {--dry-run : only show what would be sent} {--force : send now, even if sent this week}')]
#[Description('Send the anonymous usage statistics, once a week when an admin agreed (Settings → System → Usage statistics)')]
class SendUsageStatistics extends Command
{
    public function handle(): int
    {
        if ($this->option('dry-run')) {
            $this->line(UsageStatistics::enabled()
                ? (UsageStatistics::due() ? 'Would send:' : 'Sent this week already; next week it would send:')
                : 'Usage statistics are off, so nothing is sent. When on, this is sent:');
            $this->line(UsageStatistics::preview());

            return self::SUCCESS;
        }

        if (! UsageStatistics::enabled()) {
            $this->line('Usage statistics are off (Settings → System → Usage statistics): nothing to send.');

            return self::SUCCESS;
        }

        if (! UsageStatistics::due() && ! $this->option('force')) {
            $this->line('Sent this week already.');

            return self::SUCCESS;
        }

        if ($error = UsageStatistics::send()) {
            // Not a failure of this install: tomorrow's run tries again, and System health stays green
            $this->warn('Could not send the usage statistics: '.$error);

            return self::SUCCESS;
        }

        $this->info('Usage statistics sent.');

        return self::SUCCESS;
    }
}
