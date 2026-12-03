<?php

namespace App\Affiliates;

use App\Credit\ClientCredit;
use App\Enums\CommissionStatus;
use App\Enums\CreditType;
use App\Models\ActivityLog;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\Client;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Support\Currencies;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The affiliate program (Settings → Affiliates, off by default). A client joins in the client area and gets a link
 * (?ref=code on any page of the site). A visitor who opens it keeps the code in a cookie for the cookie days (the last
 * link opened wins); signing up within them ties the new client to that affiliate for good (clients.affiliate_id).
 * The first payment of each of that client's services earns the affiliate a commission: the percentage of what was
 * paid without tax, in the affiliate's currency. It waits the waiting days (a refund or reversal of the payment in
 * that time cancels it), then the daily run adds it to the affiliate's credit (gaiacp:credit-affiliate-commissions).
 * Renewals earn nothing. Everything is logged and safe to run twice.
 */
final class Affiliates
{
    /** The browser cookie that holds the code of the last affiliate link opened. */
    public const COOKIE = 'gaiacp_ref';

    /** The query parameter of an affiliate link. */
    public const PARAMETER = 'ref';

    /** Why a commission was cancelled, as stored (English) when GaiaCP cancelled it; an admin's own words are kept as typed. */
    public const REFUNDED = 'Payment refunded';

    public const REVERSED = 'Payment reversed';

    public const BY_ADMIN = 'Cancelled by an admin';

    public function __construct(private ClientCredit $credit) {}

    /** A stored cancel reason in the reader's language. */
    public static function reasonLabel(?string $reason): ?string
    {
        return match ($reason) {
            self::REFUNDED => __('Payment refunded'),
            self::REVERSED => __('Payment reversed'),
            self::BY_ADMIN => __('Cancelled by an admin'),
            default => $reason,
        };
    }

    public static function enabled(): bool
    {
        return (bool) config('gaiacp.affiliates.enabled');
    }

    /** The percentage this affiliate earns: their own, or Settings → Affiliates'. */
    public static function percentFor(Affiliate $affiliate): float
    {
        return $affiliate->commission_percent ?? (float) config('gaiacp.affiliates.commission_percent', 10);
    }

    public static function cookieDays(): int
    {
        return max(1, (int) config('gaiacp.affiliates.cookie_days', 30));
    }

    public static function holdDays(): int
    {
        return max(0, (int) config('gaiacp.affiliates.hold_days', 30));
    }

    /** The affiliate's link: the site's home page with their code. */
    public static function link(Affiliate $affiliate): string
    {
        return rtrim(url('/'), '/').'/?'.self::PARAMETER.'='.$affiliate->code;
    }

    /** Joins the program (once; asking again gives back the same affiliate). */
    public function join(Client $client): Affiliate
    {
        return DB::transaction(function () use ($client) {
            Client::query()->lockForUpdate()->findOrFail($client->id);

            if ($affiliate = Affiliate::query()->where('client_id', $client->id)->first()) {
                return $affiliate;
            }

            $affiliate = Affiliate::create(['client_id' => $client->id, 'code' => self::newCode()]);

            ActivityLog::record('affiliate.joined', "{$client->name} joined the affiliate program", client: $client, properties: ['affiliate_id' => $affiliate->id]);

            return $affiliate;
        });
    }

    /**
     * A page opened with ?ref=code: keeps the code in the cookie and counts the visit, once per browser and code. A
     * signed-in client, an unknown code or a paused affiliate change nothing.
     */
    public function track(Request $request): void
    {
        $code = $request->query(self::PARAMETER);

        if (! self::enabled() || ! is_string($code) || ! preg_match('/^[A-Za-z0-9]{4,32}$/', $code) || auth('client')->check()) {
            return;
        }

        $code = Str::lower($code);

        if ($request->cookie(self::COOKIE) === $code) {
            return;
        }

        $affiliate = Affiliate::query()->where('code', $code)->where('active', true)->first();

        if ($affiliate === null) {
            return;
        }

        Cookie::queue(Cookie::make(self::COOKIE, $code, self::cookieDays() * 24 * 60, httpOnly: true, sameSite: 'lax'));
        Affiliate::query()->whereKey($affiliate->id)->increment('clicks');
    }

    /** The affiliate whose link this browser opened last, for a client signing up now with $email; null = none. */
    public function referrer(?Request $request, string $email): ?Affiliate
    {
        $code = $request?->cookie(self::COOKIE);

        if (! self::enabled() || ! is_string($code) || $code === '') {
            return null;
        }

        $affiliate = Affiliate::query()->where('code', Str::lower($code))->where('active', true)->with('client')->first();

        // Nobody refers themselves
        return $affiliate !== null && Str::lower((string) $affiliate->client?->email) !== Str::lower(trim($email)) ? $affiliate : null;
    }

    /**
     * A payment was saved (Payment::created): the first payment of a service of a referred client earns its affiliate
     * a commission, once the payment's transaction is committed (its payment notice lines are linked by then).
     */
    public function paymentRecorded(Payment $payment): void
    {
        if (! self::enabled() || $payment->refund_of !== null || $payment->amount_cents <= 0) {
            return;
        }

        DB::afterCommit(function () use ($payment) {
            try {
                $this->addCommission($payment->id);
            } catch (Throwable $e) {
                report($e); // never in the way of the payment
            }
        });
    }

    /** A payment was refunded or reversed: its commission, while it still waits, is cancelled. */
    public function paymentUndone(Payment $payment, string $reason): void
    {
        $commission = AffiliateCommission::query()->where('payment_id', $payment->id)->where('status', CommissionStatus::Pending)->first();

        if ($commission !== null) {
            $this->cancel($commission, $reason);
        }
    }

    private function addCommission(int $paymentId): ?AffiliateCommission
    {
        $payment = Payment::query()->with('service')->find($paymentId);
        $client = $payment?->client_id ? Client::query()->find($payment->client_id) : null;

        if ($payment === null || $client?->affiliate_id === null) {
            return null;
        }

        $affiliate = Affiliate::query()->with('client')->find($client->affiliate_id);

        if ($affiliate === null || ! $affiliate->active || $affiliate->client === null || $affiliate->client_id === $client->id) {
            return null;
        }

        // Only the first payment of a service: none before it, and no commission for the service still standing
        $paidBefore = Payment::query()->where('service_id', $payment->service_id)->where('id', '<', $payment->id)
            ->whereNull('refund_of')->where('amount_cents', '>', 0)->exists();
        $earned = AffiliateCommission::query()->where('service_id', $payment->service_id)->where('status', '!=', CommissionStatus::Cancelled)->exists();

        if ($paidBefore || $earned || AffiliateCommission::query()->where('payment_id', $payment->id)->exists()) {
            return null;
        }

        $percent = self::percentFor($affiliate);
        $currency = $affiliate->client->currencyCode();
        $amount = self::inCurrency((int) round(self::base($payment) * $percent / 100), $payment->currency, $currency);

        if ($amount <= 0) {
            return null;
        }

        $commission = AffiliateCommission::create([
            'affiliate_id' => $affiliate->id,
            'client_id' => $client->id,
            'service_id' => $payment->service_id,
            'payment_id' => $payment->id,
            'percent' => $percent,
            'amount_cents' => $amount,
            'currency' => $currency,
            'status' => CommissionStatus::Pending,
            'available_on' => CarbonImmutable::today()->addDays(self::holdDays()),
        ]);

        ActivityLog::record('affiliate.commission_earned', sprintf(
            'Commission of %s earned on the first payment of %s by %s',
            Money::format($amount, $currency),
            $payment->service->label ?? '#'.$payment->service_id,
            $client->name,
        ), client: $affiliate->client, properties: ['commission_id' => $commission->id, 'payment_id' => $payment->id, 'referred_client_id' => $client->id]);

        if (self::holdDays() === 0) {
            $this->credit($commission);
        }

        return $commission;
    }

    /** What the commission is worked out on: the payment without tax (its notice lines), or all of it without lines. */
    private static function base(Payment $payment): int
    {
        $lines = InvoiceItem::query()->where('payment_id', $payment->id)->get();

        $net = $lines->isEmpty() ? $payment->amount_cents : (int) $lines->sum(fn (InvoiceItem $line) => $line->total_cents - $line->tax_cents);

        return max(0, min($net, $payment->amount_cents));
    }

    private static function inCurrency(int $cents, string $from, string $to): int
    {
        return $from === $to ? $cents : Currencies::fromBase(Currencies::toBase($cents, $from), $to);
    }

    /** Adds a waiting commission to the affiliate's credit now; false when it no longer waits. */
    public function credit(AffiliateCommission $commission): bool
    {
        return DB::transaction(function () use ($commission) {
            $commission = AffiliateCommission::query()->lockForUpdate()->with('affiliate.client')->find($commission->id);

            if ($commission?->status !== CommissionStatus::Pending || $commission->affiliate?->client === null) {
                return false;
            }

            $client = $commission->affiliate->client;
            $line = $this->credit->record($client, CreditType::Commission, $commission->amount_cents, "Affiliate commission #{$commission->id}");

            $commission->update([
                'status' => CommissionStatus::Credited,
                'credit_transaction_id' => $line->id,
                'credited_at' => now(),
            ]);

            ActivityLog::record('affiliate.commission_credited', sprintf(
                'Commission of %s added to credit',
                Money::format($commission->amount_cents, $commission->currency),
            ), client: $client, properties: ['commission_id' => $commission->id]);

            return true;
        });
    }

    /** Cancels a waiting commission; false when it no longer waits. */
    public function cancel(AffiliateCommission $commission, string $reason): bool
    {
        return DB::transaction(function () use ($commission, $reason) {
            $commission = AffiliateCommission::query()->lockForUpdate()->with('affiliate.client')->find($commission->id);

            if ($commission?->status !== CommissionStatus::Pending) {
                return false;
            }

            $commission->update(['status' => CommissionStatus::Cancelled, 'cancel_reason' => $reason]);

            ActivityLog::record('affiliate.commission_cancelled', sprintf(
                'Commission of %s cancelled: %s',
                Money::format($commission->amount_cents, $commission->currency),
                $reason,
            ), client: $commission->affiliate?->client, properties: ['commission_id' => $commission->id]);

            return true;
        });
    }

    /**
     * The daily run: adds the commissions whose waiting days are over by $on to their affiliates' credit.
     *
     * @return Collection<int, AffiliateCommission> the ones credited (or, with $dryRun, the ones that would be)
     */
    public function creditDue(CarbonImmutable $on, bool $dryRun = false): Collection
    {
        $due = AffiliateCommission::query()
            ->where('status', CommissionStatus::Pending)
            ->whereDate('available_on', '<=', $on->toDateString())
            ->with('affiliate.client')
            ->orderBy('id')
            ->get();

        return $dryRun ? $due : $due->filter(fn (AffiliateCommission $commission) => $this->credit($commission))->values();
    }

    private static function newCode(): string
    {
        do {
            $code = Str::lower(Str::random(8));
        } while (! ctype_alnum($code) || Affiliate::query()->where('code', $code)->exists());

        return $code;
    }
}
