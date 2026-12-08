<?php

namespace App\Filament\Clusters\Settings\Pages;

use App\Enums\AdminArea;
use App\Enums\ServiceType;
use App\Filament\Clusters\Settings\SettingsFormPage;
use App\Filament\Forms\NameserversInput;
use App\Models\Product;
use App\Models\Tld;
use App\Support\DomainName;
use App\Support\DomainSearch;
use BackedEnum;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Domain options like WHMCS's Domains settings; the registrar accounts themselves are under Registrars. */
class DomainSettings extends SettingsFormPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeEuropeAfrica;

    protected static string|UnitEnum|null $navigationGroup = 'Products & domains';

    protected static ?int $navigationSort = 33;

    protected static ?string $title = 'Domains';

    protected static ?string $slug = 'domains';

    public static function adminArea(): ?AdminArea
    {
        return AdminArea::ServiceSettings;
    }

    public static function settingsDescription(): string
    {
        return __('Nameservers, spotlight TLDs, auto renew, free domains, IDN, late renewal fees and an SSL certificate offered with domains.');
    }

    public static function keys(): array
    {
        return ['domains.nameservers', 'domains.auto_renew', 'domains.renew_on_payment', 'domains.free_renew_requires_product', 'domains.idn', 'domains.late_fees', 'domains.sync_costs', 'domains.ssl_product', 'domains.ssl_discount', 'domains.ssl_own_hosting', 'domains.spotlight'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()
                    ->description(__('Registrar accounts, their TLDs and prices are under Registrars.'))
                    ->schema([
                        NameserversInput::make('domains.nameservers')
                            ->label('Default nameservers')
                            ->helperText(__('Used when a new domain is registered without nameservers of its own. Two to four.')),
                    ]),
                Section::make(__('Spotlight TLDs'))
                    ->description(__('The endings most of your clients buy, such as .gr and .com. The domain search checks them first and shows them as cards above the other endings, with their price; the public home page and the search page show their prices under the search box.'))
                    ->schema([
                        // A Select, not a tags input: a tags input suggests through a browser <datalist>, drawn as a small
                        // dark tooltip that ignores the panel's theme and width
                        Select::make('domains.spotlight')
                            ->hiddenLabel()
                            ->multiple()
                            ->searchable()
                            ->reorderable()
                            ->maxItems(DomainSearch::SPOTLIGHT_MAX)
                            ->placeholder(__('Add a TLD, e.g. .gr'))
                            ->options(fn () => Tld::query()->active()->orderBy('tld')->pluck('tld', 'tld')->all())
                            ->rules(['array', 'max:'.DomainSearch::SPOTLIGHT_MAX])
                            ->nestedRecursiveRules([fn () => function (string $attribute, mixed $value, Closure $fail): void {
                                $tld = '.'.ltrim(mb_strtolower(trim((string) $value)), '.');

                                if (! Tld::query()->active()->where('tld', $tld)->exists()) {
                                    $fail(__(':tld is not offered under Domain pricing.', ['tld' => $tld]));
                                }
                            }])
                            ->helperText(__('Up to :count TLDs offered under Domain pricing, in the order to show them; drag to reorder. Empty: every ending is listed the same way.', ['count' => DomainSearch::SPOTLIGHT_MAX])),
                    ]),
                Section::make(__('Renewals'))
                    ->schema([
                        Toggle::make('domains.auto_renew')
                            ->label('Auto renew new domains')
                            ->helperText(__('The default for new domains. A domain that does not auto renew gets no payment notices or renewal emails and ends at its due date. Each domain can change it under Automation.')),
                        Toggle::make('domains.renew_on_payment')
                            ->label('Renew at the registrar when a payment is recorded')
                            ->helperText(__('Unless the domain\'s expiry already covers the paid period. Off: record the payment, then renew at the registrar yourself.')),
                        Toggle::make('domains.free_renew_requires_product')
                            ->label('Free domains renew only with active hosting')
                            ->helperText(__('A free domain (price 0) is renewed by the daily run when its due date comes, as if paid. With this on, only while the client has active or suspended hosting for the same domain or from the same order; otherwise it is set to end at its due date.')),
                        Toggle::make('domains.late_fees')
                            ->label('Charge grace and redemption fees')
                            ->helperText(__('Once a domain has expired, its unpaid payment notice gets the TLD\'s grace fee, and the redemption fee on top after the grace period. Prices per TLD under Registrars.')),
                        Toggle::make('domains.sync_costs')
                            ->label('Update registrar costs daily')
                            ->helperText(__('Every night, the registrars that can report their prices update the cost of the TLDs they are the preferred registrar of. Your selling prices never change by themselves: the bell rings when a TLD starts to sell for less than it costs.')),
                    ]),
                Section::make(__('SSL with domains'))
                    ->description(__('Offered when a client orders a domain on its own (domain search, Order page, public order page): a certificate for the same name, its own service in the same order and payment notice.'))
                    ->columns(2)
                    ->schema([
                        Select::make('domains.ssl_product')
                            ->label('SSL certificate')
                            ->options(fn () => Product::query()->clientOrderable()->where('type', ServiceType::Ssl)->orderBy('name')->pluck('name', 'id')->all())
                            ->placeholder(__('None'))
                            ->helperText(__('An SSL certificate product that clients can order. Its default billing cycle is used.'))
                            ->live(),
                        TextInput::make('domains.ssl_discount')
                            ->label('Discount on the first payment')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(100)
                            ->suffix('%')
                            ->helperText(__('Off the certificate\'s first period when it is ordered with the domain; renewals are at its usual price.'))
                            ->visible(fn (Get $get) => filled($get('domains.ssl_product'))),
                        Toggle::make('domains.ssl_own_hosting')
                            ->label('Set up certificates on our own hosting')
                            ->helperText(__('When a certificate\'s domain is the client\'s hosting account on a cPanel or Plesk server here, GaiaCP validates it (a file on cPanel, a DNS record on Plesk) and installs the certificate once it is issued.'))
                            ->columnSpanFull(),
                    ]),
                Section::make(__('Domain names'))
                    ->schema([
                        Toggle::make('domains.idn')
                            ->label('Allow IDN domains')
                            ->helperText(__('Domains in Greek or other non-Latin letters, e.g. παράδειγμα.gr. Shown as typed; registrars and cPanel get the punycode form (xn--...).')),
                    ]),
            ]);
    }

    protected function forStorage(array $values): array
    {
        $values['domains.nameservers'] = DomainName::nameservers($values['domains.nameservers'] ?? []);

        $values['domains.spotlight'] = collect($values['domains.spotlight'] ?? [])
            ->map(fn ($tld) => '.'.ltrim(mb_strtolower(trim((string) $tld)), '.'))
            ->reject(fn (string $tld) => $tld === '.')
            ->unique()->take(DomainSearch::SPOTLIGHT_MAX)->values()->all();

        $values['domains.ssl_product'] = filled($values['domains.ssl_product'] ?? null) ? (int) $values['domains.ssl_product'] : null;
        $values['domains.ssl_discount'] = max(0, min(100, (int) ($values['domains.ssl_discount'] ?? 0)));

        foreach (['domains.auto_renew', 'domains.renew_on_payment', 'domains.free_renew_requires_product', 'domains.idn', 'domains.late_fees', 'domains.sync_costs'] as $key) {
            $values[$key] = (bool) $values[$key];
        }

        return $values;
    }
}
