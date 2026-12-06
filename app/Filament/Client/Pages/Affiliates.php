<?php

namespace App\Filament\Client\Pages;

use App\Affiliates\Affiliates as Program;
use App\Enums\CommissionStatus;
use App\Filament\Concerns\TranslatesPageLabels;
use App\Models\Affiliate;
use App\Models\AffiliateCommission;
use App\Models\Client;
use App\Providers\AppServiceProvider;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The affiliate program in the client area (App\Affiliates\Affiliates): Join, then the client's link, what it brought
 * and their commissions. Shown while Settings → Affiliates is on, or to an affiliate who has commissions.
 */
class Affiliates extends Page implements HasTable
{
    use InteractsWithTable;
    use TranslatesPageLabels;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $title = 'Affiliates';

    protected static ?string $slug = 'affiliates';

    protected static ?int $navigationSort = 6;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected string $view = 'filament.client.affiliates';

    public static function canAccess(): bool
    {
        $client = self::currentClient();

        return $client !== null && (Program::enabled() || $client->affiliate()->whereHas('commissions')->exists());
    }

    public static function currentClient(): ?Client
    {
        return filament()->auth()->user()?->client;
    }

    public function affiliate(): ?Affiliate
    {
        return self::currentClient()?->affiliate()->first();
    }

    public function link(): ?string
    {
        $affiliate = $this->affiliate();

        return $affiliate !== null && $affiliate->active && Program::enabled() ? Program::link($affiliate) : null;
    }

    public function percent(): string
    {
        $affiliate = $this->affiliate();

        return rtrim(rtrim(number_format($affiliate ? Program::percentFor($affiliate) : (float) config('gaiacp.affiliates.commission_percent'), 2, '.', ''), '0'), '.').'%';
    }

    /** @return array<string, string> label => figure, for the cards over the table */
    public function figures(): array
    {
        $affiliate = $this->affiliate();

        if ($affiliate === null) {
            return [];
        }

        $currency = self::currentClient()->currencyCode();
        $sum = fn (CommissionStatus $status) => Money::format((int) $affiliate->commissions()->where('status', $status)->sum('amount_cents'), $currency);

        return [
            __('Visits') => (string) $affiliate->clicks,
            __('Sign-ups') => (string) $affiliate->referrals()->count(),
            __('Waiting') => $sum(CommissionStatus::Pending),
            __('Added to credit') => $sum(CommissionStatus::Credited),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('join')
                ->label('Join the affiliate program')
                ->icon(Heroicon::OutlinedUserPlus)
                ->visible(fn () => Program::enabled() && $this->affiliate() === null)
                ->requiresConfirmation()
                ->modalIcon(Heroicon::OutlinedUserGroup)
                ->modalDescription(fn () => __('You get a link to share. For each client who signs up through it, you earn :percent of the first payment of each service they order, added to your credit.', ['percent' => $this->percent()]))
                ->modalSubmitActionLabel(__('Join'))
                ->action(fn () => app(Program::class)->join(self::currentClient())),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => AffiliateCommission::query()->where('affiliate_id', $this->affiliate()->id ?? 0))
            ->defaultSort('id', 'desc')
            ->heading(__('Commissions'))
            ->emptyStateHeading(__('No commissions yet'))
            ->emptyStateDescription(fn () => $this->affiliate() ? __('Share your link. A commission shows here once a client who signed up through it pays an order.') : null)
            ->columns([
                TextColumn::make('created_at')
                    ->label('Date')
                    ->date(),
                TextColumn::make('status')
                    ->badge()
                    ->description(fn (AffiliateCommission $record) => match (true) {
                        $record->status !== CommissionStatus::Pending => null,
                        $record->held => __('We are checking it'),
                        default => __('On :date', ['date' => $record->available_on->format(AppServiceProvider::dateFormat())]),
                    }),
                TextColumn::make('percent')
                    ->label('Commission')
                    ->formatStateUsing(fn (AffiliateCommission $record) => rtrim(rtrim(number_format($record->percent, 2, '.', ''), '0'), '.').'%'),
                TextColumn::make('amount_cents')
                    ->label('Amount')
                    ->formatStateUsing(fn (AffiliateCommission $record) => Money::format($record->amount_cents, $record->currency))
                    ->alignEnd(),
            ]);
    }
}
