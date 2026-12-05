<?php

namespace App\Filament\Resources\AffiliateCommissions;

use App\Affiliates\Affiliates;
use App\Enums\AdminArea;
use App\Enums\CommissionStatus;
use App\Filament\Concerns\LimitedToAdminArea;
use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\AffiliateCommissions\Pages\ListAffiliateCommissions;
use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Resources\Services\ServiceResource;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Providers\AppServiceProvider;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Billing → Affiliates → Commissions: every commission (App\Affiliates\Affiliates), with "Add to credit now" and
 * "Cancel" for the ones still waiting. Commissions are made by payments, never by hand.
 */
class AffiliateCommissionResource extends Resource
{
    use LimitedToAdminArea;
    use TranslatesResourceLabels;

    protected static ?string $model = AffiliateCommission::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?string $slug = 'affiliate-commissions';

    protected static bool $shouldRegisterNavigation = false;

    protected static bool $isGloballySearchable = false;

    public static function adminArea(): ?AdminArea
    {
        return AdminArea::Sales;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['affiliate.client', 'client', 'service']))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Date')
                    ->date()
                    ->sortable(),
                TextColumn::make('affiliate.client.last_name')
                    ->label('Affiliate')
                    ->state(fn (AffiliateCommission $record) => $record->affiliate?->client?->name)
                    ->url(fn (AffiliateCommission $record) => $record->affiliate?->client_id ? ClientResource::getUrl('edit', ['record' => $record->affiliate->client_id]) : null),
                TextColumn::make('client.last_name')
                    ->label('Referred client')
                    ->state(fn (AffiliateCommission $record) => $record->client?->name)
                    ->url(fn (AffiliateCommission $record) => $record->client_id ? ClientResource::getUrl('edit', ['record' => $record->client_id]) : null)
                    ->placeholder('—'),
                TextColumn::make('service.label')
                    ->label('Service')
                    ->state(fn (AffiliateCommission $record) => $record->service?->domain ?: $record->service?->label)
                    ->url(fn (AffiliateCommission $record) => $record->service_id ? ServiceResource::getUrl('edit', ['record' => $record->service_id]) : null)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('status')
                    ->badge()
                    ->description(fn (AffiliateCommission $record) => match ($record->status) {
                        CommissionStatus::Pending => $record->held
                            ? __('Held: signed up from the affiliate\'s own address. Add it to the credit or cancel it.')
                            : __('On :date', ['date' => $record->available_on->format(AppServiceProvider::dateFormat())]),
                        CommissionStatus::Cancelled => Affiliates::reasonLabel($record->cancel_reason),
                        default => null,
                    }),
                TextColumn::make('amount_cents')
                    ->label('Amount')
                    ->formatStateUsing(fn (AffiliateCommission $record) => Money::format($record->amount_cents, $record->currency))
                    ->description(fn (AffiliateCommission $record) => rtrim(rtrim(number_format($record->percent, 2, '.', ''), '0'), '.').'%')
                    ->alignEnd(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options(CommissionStatus::class),
                Filter::make('held')
                    ->label('Held for you')
                    ->query(fn ($query) => $query->where('status', CommissionStatus::Pending)->where('held', true)),
                SelectFilter::make('affiliate_id')
                    ->label('Affiliate')
                    ->options(fn () => Affiliate::query()->with('client')->get()->mapWithKeys(fn (Affiliate $affiliate) => [$affiliate->id => $affiliate->client->name ?? "#{$affiliate->id}"])->sort()->all())
                    ->searchable(),
            ])
            ->recordActions([
                Action::make('credit')
                    ->label('Add to credit now')
                    ->icon(Heroicon::OutlinedWallet)
                    ->visible(fn (AffiliateCommission $record) => $record->status === CommissionStatus::Pending)
                    ->requiresConfirmation()
                    ->modalDescription(fn (AffiliateCommission $record) => $record->held
                        ? __('The referred client signed up from an address this affiliate signed in from, so it may be the affiliate\'s own account. Add it to the credit only if you know it is another person.')
                        : __('Adds it to the affiliate\'s credit before its waiting days are over.'))
                    ->action(function (AffiliateCommission $record) {
                        app(Affiliates::class)->credit($record)
                            ? Notification::make()->title(__('Added to credit'))->success()->send()
                            : Notification::make()->title(__('It no longer waits'))->warning()->send();
                    }),
                Action::make('cancel')
                    ->label('Cancel')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->visible(fn (AffiliateCommission $record) => $record->status === CommissionStatus::Pending)
                    ->schema([
                        TextInput::make('reason')
                            ->label('Why')
                            ->maxLength(200),
                    ])
                    ->action(function (AffiliateCommission $record, array $data) {
                        app(Affiliates::class)->cancel($record, filled($data['reason'] ?? null) ? (string) $data['reason'] : Affiliates::BY_ADMIN)
                            ? Notification::make()->title(__('Commission cancelled'))->success()->send()
                            : Notification::make()->title(__('It no longer waits'))->warning()->send();
                    }),
            ])
            ->emptyStateHeading(__('No commissions yet'))
            ->emptyStateDescription(__('A commission is earned when a client who signed up through an affiliate\'s link pays the first time for a service.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAffiliateCommissions::route('/'),
        ];
    }
}
