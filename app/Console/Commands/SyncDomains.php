<?php

namespace App\Console\Commands;

use App\Actions\DomainLifecycle;
use App\Enums\DomainRegistrationType;
use App\Enums\ServiceType;
use App\Models\Service;
use App\Provisioning\ProvisioningException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('gaiacp:sync-domains')]
#[Description('Read the expiry date and nameservers of every active or suspended domain from its registrar (read-only there)')]
class SyncDomains extends Command
{
    /** Domains read from the database at a time */
    public const BATCH = 200;

    public function handle(DomainLifecycle $domains): int
    {
        $services = Service::query()
            ->where('type', ServiceType::Domain)
            ->billable()
            ->whereNotNull('domain')
            // Registered elsewhere: no registrar account holds them.
            ->whereDoesntHave('domainDetails', fn ($q) => $q->where('registration_type', DomainRegistrationType::External))
            ->with('domainDetails')
            ->lazyById(self::BATCH); // a few at a time: an install with thousands of domains keeps its memory flat

        $synced = 0;
        $failed = 0;

        foreach ($services as $service) {
            // At a registrar that books nothing (Email Notifications) there is nothing to read.
            if (! $domains->readsRegistrar($service)) {
                continue;
            }

            $synced++;

            try {
                $domains->sync($service);
                $this->line("{$service->domain}: expires {$service->domainDetails->expires_at?->toDateString()}");
            } catch (ProvisioningException $e) {
                $failed++;
                $this->warn("{$service->domain}: {$e->getMessage()}"); // already in the activity log
            }
        }

        $this->info("Synced {$synced} domain(s), {$failed} failed.");

        return self::SUCCESS;
    }
}
