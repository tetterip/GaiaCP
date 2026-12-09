<?php

namespace App\Filament\Clusters\Settings\Pages;

use App\Actions\ClientSignup;
use App\Enums\AdminArea;
use App\Filament\Clusters\Settings\SettingsFormPage;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** The affiliate program (App\Affiliates\Affiliates): on or off, the commission, how long a link counts, the waiting days. */
class AffiliateSettings extends SettingsFormPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 26;

    protected static ?string $title = 'Affiliates';

    protected static ?string $slug = 'affiliates';

    public static function adminArea(): ?AdminArea
    {
        return AdminArea::BusinessSettings;
    }

    public static function settingsDescription(): string
    {
        return __('Clients share a link and earn a part of the first payment of the clients it brings, added to their credit.');
    }

    public static function keys(): array
    {
        return ['affiliates.enabled', 'affiliates.commission_percent', 'affiliates.cookie_days', 'affiliates.hold_days'];
    }

    public function form(Schema $schema): Schema
    {
        $on = fn (Get $get) => (bool) $get('affiliates.enabled');

        return $schema
            ->statePath('data')
            ->components([
                // An affiliate's link only earns when its visitor can become a client
                Callout::make(__('New clients cannot sign up'))
                    ->description(__('A visitor who opens an affiliate\'s link cannot become a client, so no commission is earned. Turn on "New clients can sign up" under Settings → Client area.'))
                    ->warning()
                    ->visible(fn (Get $get) => $on($get) && ! ClientSignup::enabled()),
                Section::make()
                    ->description(__('Clients join under Affiliates in the client area and get a link. A visitor who opens it and signs up becomes their referred client. The first payment of each service of a referred client earns the affiliate a commission on what was paid without tax; renewals earn nothing. After the waiting days it is added to the affiliate\'s credit, which pays their own payment notices.'))
                    ->columns(3)
                    ->schema([
                        Toggle::make('affiliates.enabled')
                            ->label('Affiliate program')
                            ->helperText(__('Shows Affiliates in the client area. Off, links count no more visits or sign-ups and no commissions are earned; the waiting ones are still added to credit.'))
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('affiliates.commission_percent')
                            ->label('Commission')
                            ->numeric()
                            ->minValue(0.01)
                            ->maxValue(100)
                            ->required()
                            ->suffix('%')
                            ->helperText(__('Of the first payment of each service, without tax. An affiliate can have their own under Billing → Affiliates.'))
                            ->visible($on),
                        TextInput::make('affiliates.cookie_days')
                            ->label('A link counts for')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(365)
                            ->required()
                            ->suffix(__('days'))
                            ->helperText(__('After it was opened. The last link opened wins.'))
                            ->visible($on),
                        TextInput::make('affiliates.hold_days')
                            ->label('Waiting days')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(365)
                            ->required()
                            ->suffix(__('days'))
                            ->helperText(__('Before a commission is added to credit. A refund of the payment in that time cancels it.'))
                            ->visible($on),
                    ]),
            ]);
    }

    protected function forStorage(array $values): array
    {
        $values['affiliates.enabled'] = (bool) ($values['affiliates.enabled'] ?? false);
        $values['affiliates.commission_percent'] = round((float) ($values['affiliates.commission_percent'] ?? config('gaiacp.affiliates.commission_percent')), 2);

        foreach (['affiliates.cookie_days', 'affiliates.hold_days'] as $key) {
            $values[$key] = (int) ($values[$key] ?? config("gaiacp.{$key}"));
        }

        return $values;
    }
}
