<?php

namespace App\Filament\Clusters\Settings\Pages;

use App\Filament\Clusters\Settings\SettingsFormPage;
use App\Providers\AppServiceProvider;
use App\Support\UsageStatistics;
use BackedEnum;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Settings → System → Usage statistics (App\Support\UsageStatistics): whether this install sends its anonymous usage
 * statistics once a week, and exactly what it sends. Super admins only; gone when GAIACP_USAGE_STATISTICS=false.
 */
class UsageStatisticsSettings extends SettingsFormPage
{
    public const PUBLIC_PAGE = 'https://gaiacp.digital/stats/';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartPie;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 94;

    protected static ?string $title = 'Usage statistics';

    protected static ?string $slug = 'usage-statistics';

    public static function canAccess(): bool
    {
        return UsageStatistics::allowed() && parent::canAccess();
    }

    public static function settingsDescription(): string
    {
        return __('Share anonymous numbers about this install once a week, to help GaiaCP.');
    }

    public static function keys(): array
    {
        return ['usage_statistics.enabled'];
    }

    public function form(Schema $schema): Schema
    {
        $sent = UsageStatistics::sentAt();

        return $schema
            ->statePath('data')
            ->components([
                Section::make()
                    ->description(__('Once a week GaiaCP sends the numbers below to gaiacp.digital, where the totals of all installs are public. They show how many installs are active and which versions, languages and plugins matter, so the work goes where it helps. No domain, address, email, name or amount is ever sent, and counts are sent as ranges.'))
                    ->schema([
                        Toggle::make('usage_statistics.enabled')
                            ->label('Share anonymous usage statistics')
                            ->helperText($sent
                                ? __('Last sent on :date.', ['date' => $sent->timezone(config('app.timezone'))->format(AppServiceProvider::dateFormat())])
                                : null),
                        Text::make(new HtmlString('<a href="'.e(self::PUBLIC_PAGE).'" target="_blank" rel="noopener">'.e(__('The public statistics of all installs')).'</a>')),
                    ]),
                Section::make(__('What is sent'))
                    ->description(__('Exactly this, from this install today. The ID is random, made only to count each install once.'))
                    ->schema([
                        Html::make(new HtmlString('<pre style="margin: 0; padding: .75rem 1rem; overflow-x: auto; border-radius: .5rem; font-size: .8125rem; line-height: 1.5; background: rgb(127 127 127 / .08)"><code>'.e(UsageStatistics::preview()).'</code></pre>')),
                    ])
                    ->collapsible(),
            ]);
    }

    protected function forForm(array $values): array
    {
        $values['usage_statistics.enabled'] = (bool) $values['usage_statistics.enabled'];

        return $values;
    }

    protected function forStorage(array $values): array
    {
        $values['usage_statistics.enabled'] = (bool) ($values['usage_statistics.enabled'] ?? false);

        return $values;
    }
}
