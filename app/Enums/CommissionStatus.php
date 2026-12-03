<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** An affiliate's commission (affiliate_commissions): waiting, added to their credit, or cancelled. */
enum CommissionStatus: string implements HasColor, HasLabel
{
    /** Earned; added to the affiliate's credit on its available_on day, unless the payment is refunded first. */
    case Pending = 'pending';

    /** Added to the affiliate's credit. */
    case Credited = 'credited';

    /** Its payment was refunded or reversed, or an admin cancelled it. */
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return __(match ($this) {
            self::Pending => 'Waiting',
            self::Credited => 'Added to credit',
            self::Cancelled => 'Cancelled',
        });
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Credited => 'success',
            self::Cancelled => 'gray',
        };
    }
}
