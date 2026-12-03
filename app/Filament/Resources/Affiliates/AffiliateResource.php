<?php

namespace App\Filament\Resources\Affiliates;

use App\Affiliates\Affiliates;
use App\Enums\AdminArea;
use App\Enums\CommissionStatus;
use App\Filament\Concerns\LimitedToAdminArea;
use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\AffiliateCommissions\AffiliateCommissionResource;
use App\Filament\Resources\Affiliates\Pages\ManageAffiliates;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\Affiliate;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Billing → Affiliates: the clients in the affiliate program (App\Affiliates\Affiliates), their own commission or
 * the default, pausing one, and what their links brought. One with sign-ups or commissions is never deleted: pause it.
 */
class AffiliateResource extends Resource
{
    use LimitedToAdminArea;
    use TranslatesResourceLabels;

    protected static ?string $model = Affiliate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 8;

    protected static bool $isGloballySearchable = false;

    public static function adminArea(): ?AdminArea
    {
        return AdminArea::Sales;
    }

    /** In the menu while the program is on, or once anyone joined it. */
    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && (Affiliates::enabled() || Affiliate::query()->exists());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('commission_percent')
                ->label('Commission')
                ->numeric()
                ->minValue(0)
                ->maxValue(100)
                ->suffix('%')
                ->placeholder(fn () => self::percent((float) config('gaiacp.affiliates.commission_percent')))
                ->helperText(__('Empty: Settings → Affiliates.')),
            Toggle::make('active')
                ->helperText(__('Paused, their link counts no more visits or sign-ups and earns no new commissions.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('client')->withCount('referrals')
                ->withSum(['commissions as waiting_cents' => fn (Builder $q) => $q->where('status', CommissionStatus::Pending)], 'amount_cents')
                ->withSum(['commissions as credited_cents' => fn (Builder $q) => $q->where('status', CommissionStatus::Credited)], 'amount_cents'))
            ->columns([
                TextColumn::make('client.last_name')
                    ->label('Client')
                    ->state(fn (Affiliate $record) => $record->client?->name)
                    ->url(fn (Affiliate $record) => $record->client_id ? ClientResource::getUrl('edit', ['record' => $record->client_id]) : null)
                    ->searchable(['first_name', 'last_name', 'company', 'email'])
                    ->weight('bold'),
                TextColumn::make('code')
                    ->label('Link')
                    ->state(fn (Affiliate $record) => Affiliates::link($record))
                    ->copyable()
                    ->limit(40)
                    ->toggleable(),
                TextColumn::make('commission_percent')
                    ->label('Commission')
                    ->state(fn (Affiliate $record) => self::percent(Affiliates::percentFor($record)))
                    ->description(fn (Affiliate $record) => $record->commission_percent === null ? __('Default') : null),
                TextColumn::make('clicks')
                    ->label('Visits')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('referrals_count')
                    ->label('Sign-ups')
                    ->sortable(),
                TextColumn::make('waiting_cents')
                    ->label('Waiting')
                    ->formatStateUsing(fn ($state, Affiliate $record) => Money::format((int) $state, $record->client?->currencyCode()))
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('credited_cents')
                    ->label('Added to credit')
                    ->formatStateUsing(fn ($state, Affiliate $record) => Money::format((int) $state, $record->client?->currencyCode()))
                    ->placeholder('—')
                    ->alignEnd(),
                IconColumn::make('active')
                    ->boolean(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('active'),
            ])
            ->recordActions([
                Action::make('commissions')
                    ->label('Commissions')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->url(fn (Affiliate $record) => AffiliateCommissionResource::getUrl(parameters: ['filters' => ['affiliate_id' => ['value' => $record->id]]])),
                EditAction::make()->modalWidth('md'),
                DeleteAction::make()
                    ->hidden(fn (Affiliate $record) => $record->referrals()->exists() || $record->commissions()->exists()),
            ])
            ->emptyStateHeading(__('No affiliates yet'))
            ->emptyStateDescription(fn () => Affiliates::enabled()
                ? __('Clients join under Affiliates in the client area, or you add one here.')
                : __('Switch the program on under Settings → Affiliates.'));
    }

    public static function percent(float $percent): string
    {
        return rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.').'%';
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAffiliates::route('/'),
        ];
    }
}
