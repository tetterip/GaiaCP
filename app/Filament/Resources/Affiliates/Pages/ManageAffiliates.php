<?php

namespace App\Filament\Resources\Affiliates\Pages;

use App\Affiliates\Affiliates;
use App\Filament\Resources\AffiliateCommissions\AffiliateCommissionResource;
use App\Filament\Resources\Affiliates\AffiliateResource;
use App\Models\Client;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageAffiliates extends ManageRecords
{
    protected static string $resource = AffiliateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('commissions')
                ->label('Commissions')
                ->color('gray')
                ->icon(Heroicon::OutlinedBanknotes)
                ->url(AffiliateCommissionResource::getUrl()),
            Action::make('add')
                ->label('Add affiliate')
                ->icon(Heroicon::OutlinedUserPlus)
                ->schema([
                    Select::make('client_id')
                        ->label('Client')
                        ->required()
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Client::query()
                            ->whereDoesntHave('affiliate')
                            ->where(fn ($q) => $q->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhere('company', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                            ->orderBy('last_name')->limit(50)->get()
                            ->mapWithKeys(fn (Client $client) => [$client->id => "{$client->name} ({$client->email})"])->all())
                        ->getOptionLabelUsing(fn ($value) => Client::query()->find($value)?->name),
                ])
                ->action(fn (array $data) => app(Affiliates::class)->join(Client::query()->findOrFail($data['client_id']))),
        ];
    }
}
