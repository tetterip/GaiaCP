<?php

namespace App\Console\Commands;

use App\Affiliates\Affiliates;
use App\Models\AffiliateCommission;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('gaiacp:credit-affiliate-commissions {--dry-run : List the commissions that would be added without adding them} {--date= : Run as if today were this day (Y-m-d)}')]
#[Description('Add the affiliate commissions whose waiting days are over to their affiliates\' credit (Billing → Affiliates)')]
class CreditAffiliateCommissions extends Command
{
    public function handle(Affiliates $affiliates): int
    {
        $on = $this->option('date') ? CarbonImmutable::parse((string) $this->option('date'))->startOfDay() : CarbonImmutable::today();
        $dryRun = (bool) $this->option('dry-run');

        $done = $affiliates->creditDue($on, $dryRun);
        $done->each(fn (AffiliateCommission $commission) => $this->line(sprintf(
            '#%d %s: %s',
            $commission->id,
            $commission->affiliate->client->name ?? '?',
            Money::format($commission->amount_cents, $commission->currency),
        )));
        $this->info(sprintf('%d %s', $done->count(), $dryRun ? 'to add to credit' : 'added to credit'));

        return self::SUCCESS;
    }
}
