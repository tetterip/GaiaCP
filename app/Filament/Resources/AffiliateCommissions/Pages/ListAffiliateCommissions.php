<?php

namespace App\Filament\Resources\AffiliateCommissions\Pages;

use App\Filament\Resources\AffiliateCommissions\AffiliateCommissionResource;
use App\Filament\Resources\Affiliates\AffiliateResource;
use Filament\Resources\Pages\ListRecords;

class ListAffiliateCommissions extends ListRecords
{
    protected static string $resource = AffiliateCommissionResource::class;

    public function getBreadcrumbs(): array
    {
        return [AffiliateResource::getUrl() => AffiliateResource::getBreadcrumb(), __('Commissions')];
    }
}
