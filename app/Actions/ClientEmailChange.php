<?php

namespace App\Actions;

use App\Enums\UserRole;
use App\Mail\PasswordResetMail;
use App\Mail\SecurityNoticeMail;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\User;
use App\SignIn\EmailLinks;
use App\Support\Locales;
use App\Support\Region;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/**
 * A client's new email address from their profile. It counts only once the link sent to it is opened by the same
 * login (request(), then confirm()), and the old address is told. An address that belongs to another client or login
 * is never taken over: its owner gets an email about it, and the profile answers as for a free one, so the page
 * tells nobody who has an account.
 */
class ClientEmailChange
{
    /** How long the link works. */
    public const MINUTES = 60;

    /** New addresses a login may ask for in an hour, and links one address gets, whoever asks. */
    public const PER_HOUR = 5;

    public const SENT = 'sent';

    public const TOO_MANY = 'too_many';

    public const FAILED = 'failed';

    /** Emails the link; null when it is the address the client already has. */
    public function request(User $user, string $email): ?string
    {
        $email = Str::lower(trim($email));
        $client = $user->client;

        if ($client === null || $email === Str::lower((string) $client->email)) {
            return null;
        }

        if (RateLimiter::tooManyAttempts($key = "email-change:{$user->id}", self::PER_HOUR)) {
            return self::TOO_MANY;
        }

        RateLimiter::hit($key, 3600);

        if ($this->taken($email, $user)) {
            return $this->tellOwner($email) ? self::SENT : self::FAILED;
        }

        if (! RateLimiter::attempt('email-change-to:'.sha1($email), self::PER_HOUR, fn () => true, 3600)) {
            return self::SENT;
        }

        // No name in it: nothing proves yet that the address is theirs
        return $this->send($client, $email, $user->preferredLocale(), fn (string $company) => new PasswordResetMail((new MailMessage)
            ->subject(__('Confirm your new email address'))
            ->greeting(__('Confirm your new email address'))
            ->line(__('You asked to use :email for your account at :company.', ['email' => $email, 'company' => $company]))
            ->action(__('Confirm the address'), $this->url($user, $email))
            ->line(__('The link works for :count minutes and may ask you to log in first. If you did not ask for this, ignore this email: nothing changes.', ['count' => self::MINUTES]))
            ->salutation($company), true)) ? self::SENT : self::FAILED;
    }

    /** The link was opened by $user: false when it no longer holds, or when someone else has the address by now. */
    public function confirm(User $user, string $email, string $stamp): bool
    {
        $client = $user->client;

        if ($client === null || ! hash_equals($this->stamp($user), $stamp) || $this->taken($email, $user)) {
            return false;
        }

        $old = (string) $client->email;

        DB::transaction(function () use ($user, $client, $email, $old) {
            $client->update(['email' => $email]); // the login follows (Client::booted())

            if (! $user->refresh()->hasVerifiedEmail() && Str::lower((string) $user->email) === $email) {
                $user->markEmailAsVerified();
            }

            ActivityLog::record('client.email_changed', "{$client->name} changed their email address from {$old} to {$email}", client: $client, properties: ['from' => $old]);
        });

        $this->send($client, $old, $user->preferredLocale(), fn (string $company) => new SecurityNoticeMail((new MailMessage)
            ->subject(__('Your email address at :company changed', ['company' => $company]))
            ->greeting(__('Hello :name,', ['name' => $client->name]))
            ->line(__('The email address of your account changed from :old to :new on :date. You log in with the new one, and our emails go to it.', ['old' => $old, 'new' => $email, 'date' => now()->timezone(config('app.timezone'))->format(Region::dateFormat().' H:i')]))
            ->line(__('If it was not you, contact us right away.'))
            ->salutation($company), true));

        return true;
    }

    /** Whether another client or login has the address. */
    private function taken(string $email, User $user): bool
    {
        $has = fn (Builder $query, ?int $own) => $query->whereRaw('lower(email) = ?', [$email])->whereKeyNot($own)->exists();

        return $has(Client::query(), $user->client_id) || $has(User::query(), $user->id);
    }

    /** At most once an hour for each address; an admin's gets nothing, as at sign up (ClientSignup::existingAccount()). */
    private function tellOwner(string $email): bool
    {
        $owner = User::query()->whereRaw('lower(email) = ?', [$email])->where('role', UserRole::Client)->first()->client
            ?? Client::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($owner === null || ! Cache::add('client_email_change.taken.'.sha1($email), true, now()->addHour())) {
            return true;
        }

        return $this->send($owner, $email, $owner->preferredLocale(), fn (string $company) => new SecurityNoticeMail((new MailMessage)
            ->subject(__('Your email address was asked for by another account'))
            ->greeting(__('Hello :name,', ['name' => $owner->name]))
            ->line(__('Someone asked to use this email address for another account at :company. It belongs to yours, so nothing changed.', ['company' => $company]))
            ->line(__('If it was you and you want one account for everything, contact us. If not, you do not need to do anything.'))
            ->salutation($company), true));
    }

    /** @param  callable(string): PasswordResetMail  $mail  given the company's name, in the reader's language */
    private function send(Client $client, string $email, string $locale, callable $mail): bool
    {
        try {
            $notice = Locales::using($locale, fn () => $mail((string) (config('gaiacp.company.name') ?: config('app.name'))));
            Mail::to($email)->locale($locale)->send($notice);

            return true;
        } catch (Throwable $e) {
            Log::error('Email change email failed', ['client_id' => $client->id, 'error' => $e->getMessage()]);
            ActivityLog::record('email.failed', "Email about a new email address failed: {$e->getMessage()}", client: $client);

            return false;
        }
    }

    private function url(User $user, string $email): string
    {
        return URL::temporarySignedRoute('filament.client.email-change', now()->addMinutes(self::MINUTES), [
            'user' => $user->getKey(),
            'email' => $email,
            'v' => $this->stamp($user),
        ]);
    }

    /** The addresses and password as the link was made: it stops working once one of them changes. */
    private function stamp(User $user): string
    {
        return substr(hash_hmac('sha256', Str::lower((string) $user->client?->email)."\n".EmailLinks::stamp($user), (string) config('app.key')), 0, 20);
    }
}
