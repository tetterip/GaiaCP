<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Registrar;
use App\Models\Server;
use App\Models\User;
use App\Notifications\ConnectionDetailsChanged;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A server's or registrar's login (address, user, API token or password) added or changed by an admin, or the mail
 * server changed: logged, and emailed to the super admins with Receive system emails on, so a change made from a stolen admin session does not go
 * unnoticed. Changes made without a signed-in admin (installer, seeders, tests) or inside quietly() (the WHMCS import,
 * whose dry run saves nothing) are left alone.
 */
final class ConnectionChanges
{
    /** Server fields that say where and as whom GaiaCP logs in. */
    public const SERVER_FIELDS = ['hostname', 'port', 'username', 'api_token', 'type', 'verify_tls'];

    /** How long the old mail server gets to answer. */
    private const OLD_SERVER_SECONDS = 10;

    private static int $quiet = 0;

    /**
     * Run $callback without logging or emailing the logins it adds or changes: for an import the admin started, which
     * reports what it did itself (and may be a dry run that is rolled back).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function quietly(callable $callback): mixed
    {
        self::$quiet++;

        try {
            return $callback();
        } finally {
            self::$quiet--;
        }
    }

    public static function serverSaved(Server $server): void
    {
        if ($server->wasRecentlyCreated || $server->wasChanged(self::SERVER_FIELDS)) {
            self::report('server', $server->name, $server->wasRecentlyCreated, $server->wasChanged('api_token'));
        }
    }

    public static function registrarSaved(Registrar $registrar): void
    {
        if ($registrar->wasRecentlyCreated || $registrar->wasChanged(['credentials', 'module', 'verify_tls'])) {
            self::report('registrar', $registrar->name, $registrar->wasRecentlyCreated, $registrar->wasChanged('credentials'));
        }
    }

    /**
     * The mail server (Settings → Mail) is about to change from $from to $to (null = the mailer in .env): logged, and
     * emailed through the old one, as the new one may belong to whoever changed it. Password resets go through it.
     *
     * @return list<User> those the old server did not reach, for mailServerChanged()
     */
    public static function mailServerChanging(?string $from, ?string $to): array
    {
        $by = self::admin();

        if ($by === null) {
            return [];
        }

        $name = fn (?string $server) => $server ?? 'the mailer in .env';
        ActivityLog::record('mail.server_changed', "Mail server changed from {$name($from)} to {$name($to)} by {$by->email}", properties: ['ip' => request()->ip()]);

        // Often changed because it stopped answering: don't wait long for it, and only once
        $timeout = config('mail.mailers.smtp.timeout');
        config(['mail.mailers.smtp.timeout' => self::OLD_SERVER_SECONDS]);
        app('mail.manager')->purge('smtp');

        $admins = self::superAdmins()->values();

        try {
            while ($admins->isNotEmpty()) {
                $admins->first()->notify(self::mailNotice($to, $by));
                $admins->shift();
            }
        } catch (Throwable $e) {
            Log::warning('Mail server change email not sent through the old server', ['error' => $e->getMessage()]);
        } finally {
            config(['mail.mailers.smtp.timeout' => $timeout]);
        }

        return $admins->all();
    }

    /** @param  list<User>  $untold */
    public static function mailServerChanged(?string $to, array $untold): void
    {
        if ($untold !== [] && ($by = self::admin()) !== null) {
            self::tell($untold, self::mailNotice($to, $by));
        }
    }

    private static function mailNotice(?string $to, User $by): ConnectionDetailsChanged
    {
        return new ConnectionDetailsChanged('mail', (string) $to, false, $by, (string) request()->ip());
    }

    private static function report(string $kind, string $name, bool $added, bool $secretChanged): void
    {
        $by = self::admin();

        if ($by === null) {
            return;
        }

        $what = $added ? 'added' : ($secretChanged ? 'login changed' : 'connection details changed');
        ActivityLog::record("{$kind}.login_changed", ucfirst($kind)." {$name}: {$what} by {$by->email}", properties: ['ip' => request()->ip()]);

        self::tell(self::superAdmins(), new ConnectionDetailsChanged($kind, $name, $added, $by, (string) request()->ip()));
    }

    /** The signed-in admin whose change is reported; null for the installer, seeders and quietly(). */
    private static function admin(): ?User
    {
        $by = auth()->user();

        return self::$quiet > 0 || ! $by instanceof User || $by->role !== UserRole::Admin ? null : $by;
    }

    /** @return Collection<int, User> */
    private static function superAdmins(): Collection
    {
        return User::query()->admins()->where('active', true)->where('super_admin', true)->where('system_emails', true)->get();
    }

    /** @param  iterable<User>  $admins */
    private static function tell(iterable $admins, ConnectionDetailsChanged $notice): void
    {
        foreach ($admins as $admin) {
            try {
                $admin->notify($notice);
            } catch (Throwable $e) {
                Log::error('Connection change email failed', ['user_id' => $admin->id, 'error' => $e->getMessage()]);
                ActivityLog::record('email.failed', "Connection change email to {$admin->email} failed: {$e->getMessage()}");
            }
        }
    }
}
