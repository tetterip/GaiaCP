<?php

namespace App\Updates;

use App\Models\ActivityLog;
use App\Support\Demo;
use App\Support\Version;
use Carbon\CarbonImmutable;

/**
 * Settings → System → Updates → Install updates automatically: which releases gaiacp:auto-update installs by itself
 * and when. Off until an admin turns it on; only signed releases, never on a Git checkout, in Docker or the demo; a
 * new major version always waits for the Update button, and a new minor one too unless `level` is minor. A release
 * waits `wait_days` after it is published, then goes in at `time`. A version an admin skipped, or one whose update
 * failed after the code was swapped (and so was put back), is not tried again by itself.
 */
class AutoUpdates
{
    public const LEVELS = ['patch', 'minor'];

    /** Failures before anything was changed (download, backup, checks): tried again the next day. */
    private const RETRIED_STAGES = ['download', 'backup', 'preflight'];

    public function __construct(private Updater $updater) {}

    public static function enabled(): bool
    {
        return (bool) config('gaiacp.updates.auto.enabled');
    }

    /** Why this install can't be updated automatically at all, or null. */
    public function blocker(): ?string
    {
        return match (true) {
            Demo::enabled() => __('The demo is updated by deploying its Git checkout.'),
            $this->updater->isGitCheckout() => __('This copy runs from a Git checkout, so it is updated by deploying.'),
            (bool) config('gaiacp.updates.docker') => __('This copy runs in Docker, so it is updated by pulling a new image.'),
            Updater::keys() === [] => __('No release signing key is set, so a release can\'t be checked well enough to install it unattended.'),
            default => null,
        };
    }

    /** The release is a step this install takes by itself: patch (1.0.x), or minor (1.x) when allowed. Never major. */
    public function allows(Release $release): bool
    {
        [$major, $minor] = self::parts(Version::current());
        [$newMajor, $newMinor] = self::parts($release->version);

        if ($newMajor !== $major) {
            return false;
        }

        return $newMinor === $minor || config('gaiacp.updates.auto.level') === 'minor';
    }

    /** The first moment the release may go in: its publishing date plus the days to wait. */
    public function earliest(Release $release): CarbonImmutable
    {
        return ($release->publishedAt ?? CarbonImmutable::now())->addDays(max(0, (int) config('gaiacp.updates.auto.wait_days')));
    }

    public function skipped(string $version): bool
    {
        return ActivityLog::query()->where('event', 'update.skipped')->where('properties->version', $version)->exists();
    }

    /** An update to this version failed in a way that changed something (and was put back), by hand or by itself. */
    public function failedBefore(string $version): bool
    {
        return ActivityLog::query()->where('event', 'update.failed')->where('properties->to', $version)->get(['properties'])
            ->contains(fn (ActivityLog $log) => ! in_array($log->properties['stage'] ?? null, self::RETRIED_STAGES, true));
    }

    /** Why the release is not installed by itself (null = it will be, at plannedFor()). */
    public function reasonNotPlanned(Release $release): ?string
    {
        return match (true) {
            ! self::enabled() => __('Installing updates automatically is off.'),
            ($blocker = $this->blocker()) !== null => $blocker,
            ! $this->updater->isNewer($release) => __('GaiaCP :version is up to date', ['version' => Version::current()]),
            ! $this->allows($release) => __(':version is a bigger step than this install takes by itself: install it with the Update button.', ['version' => $release->version]),
            $this->skipped($release->version) => __(':version was skipped.', ['version' => $release->version]),
            $this->failedBefore($release->version) => __('The update to :version failed before, so it is not tried again by itself.', ['version' => $release->version]),
            default => null,
        };
    }

    /** When gaiacp:auto-update will install the release (its first run at `time` after it may), or null when it won't. */
    public function plannedFor(Release $release): ?CarbonImmutable
    {
        if ($this->reasonNotPlanned($release) !== null) {
            return null;
        }

        $from = $this->earliest($release)->timezone(config('app.timezone'));
        $now = CarbonImmutable::now(config('app.timezone'));
        $from = $from->greaterThan($now) ? $from : $now;

        [$hour, $minute] = array_map('intval', explode(':', self::time()));
        $at = $from->setTime($hour, $minute);

        return $at->greaterThanOrEqualTo($from->startOfMinute()) ? $at : $at->addDay();
    }

    /** HH:MM, the stored time when it is one. */
    public static function time(): string
    {
        $time = (string) config('gaiacp.updates.auto.time');

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : '03:45';
    }

    /** @return array{0: int, 1: int} major and minor of 1.2.3 (or 1.2.3-beta) */
    public static function parts(string $version): array
    {
        $numbers = array_map('intval', explode('.', preg_replace('/[-+].*$/', '', $version).'.0'));

        return [$numbers[0], $numbers[1]];
    }
}
