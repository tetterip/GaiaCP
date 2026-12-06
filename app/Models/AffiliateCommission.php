<?php

namespace App\Models;

use App\Enums\CommissionStatus;
use App\Models\Concerns\StoresTimesInUtc;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an affiliate earned on the first payment of a service of a client they brought, in the affiliate's currency.
 * Written and changed only by App\Affiliates\Affiliates.
 */
#[Fillable(['affiliate_id', 'client_id', 'service_id', 'payment_id', 'percent', 'amount_cents', 'currency', 'status', 'held', 'available_on', 'credit_transaction_id', 'credited_at', 'cancel_reason'])]
class AffiliateCommission extends Model
{
    use StoresTimesInUtc;

    protected function casts(): array
    {
        return [
            'status' => CommissionStatus::class,
            'held' => 'boolean',
            'percent' => 'float',
            'amount_cents' => 'integer',
            'available_on' => 'immutable_date',
            'credited_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Affiliate, $this> */
    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    /** @return BelongsTo<Client, $this> the referred client who paid */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
