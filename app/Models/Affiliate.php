<?php

namespace App\Models;

use App\Models\Concerns\StoresTimesInUtc;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A client in the affiliate program (App\Affiliates\Affiliates): their link (?ref=code), the clients it brought
 * (clients.affiliate_id) and their commissions.
 */
#[Fillable(['client_id', 'code', 'commission_percent', 'active'])]
class Affiliate extends Model
{
    use StoresTimesInUtc;

    protected $attributes = [
        'active' => true,
        'clicks' => 0,
    ];

    protected function casts(): array
    {
        return [
            'commission_percent' => 'float',
            'active' => 'boolean',
            'clicks' => 'integer',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return HasMany<Client, $this> the clients who signed up through their link */
    public function referrals(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /** @return HasMany<AffiliateCommission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(AffiliateCommission::class);
    }
}
