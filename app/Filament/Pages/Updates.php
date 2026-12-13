<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Settings\SettingsFormPage;
use App\Models\ActivityLog;
use App\Support\Region;
use App\Support\Version;
use App\Updates\AutoUpdates;
use App\Updates\Release;
use App\Updates\Updater;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Throwable;
use UnitEnum;

/**
 * Settings → System → Updates: this install's version against the latest GaiaCP release, and Update, which
 * backs up the database and installs it (App\Updates\Updater). A Git checkout is updated by deploying instead.
 * Its form turns on installing updates automatically (App\Updates\AutoUpdates, gaiacp:auto-update). Super admins only.
 */
class Updates extends SettingsFormPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 91;

    protected static ?string $title = 'Updates';

    /** The latest release as an array (Livewire keeps it between requests), null when none is published. */
    public ?array $release = null;

    public ?string $error = null;

    public static function settingsDescription(): string
    {
        return __('This version, the latest release and what changed; update with a backup first.');
    }

    public static function keys(): array
    {
        return ['updates.auto.enabled', 'updates.auto.level', 'updates.auto.time', 'updates.auto.wait_days'];
    }

    public function mount(): void
    {
        parent::mount();
        $this->check(fresh: false);
    }

    private function updater(): Updater
    {
        return app(Updater::class);
    }

    private function check(bool $fresh): void
    {
        try {
            $this->release = $this->updater()->latest($fresh)?->toArray();
            $this->error = null;
        } catch (Throwable $e) {
            $this->release = null;
            $this->error = $e->getMessage();
        }
    }

    private function latest(): ?Release
    {
        return $this->release ? Release::fromArray($this->release) : null;
    }

    private function updateAvailable(): bool
    {
        return $this->latest() !== null && $this->updater()->isNewer($this->latest());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('checkNow')
                ->label('Check now')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->action(fn () => $this->check(fresh: true)),
            Action::make('update')
                ->label(fn () => __('Update to :version', ['version' => $this->latest()?->version]))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn () => $this->updateAvailable() && ! $this->updater()->isGitCheckout())
                ->requiresConfirmation()
                ->modalHeading(fn () => __('Update to GaiaCP :version?', ['version' => $this->latest()?->version]))
                ->modalDescription(__('The database is backed up first. The panel is then in maintenance mode for a minute or so while the new code goes in and the database is updated. If a step fails, this version is put back.'))
                ->modalSubmitActionLabel(__('Back up and update'))
                ->action(function () {
                    $release = $this->latest();

                    try {
                        $this->updater()->update($release);
                    } catch (Throwable $e) {
                        Notification::make()->danger()->persistent()->title(__('The update failed'))->body($e->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title(__('Updated to GaiaCP :version', ['version' => $release->version]))->send();
                    // A fresh page, rendered by the new code only
                    $this->redirect(static::getUrl());
                }),
            Action::make('skip')
                ->label('Skip this version')
                ->icon(Heroicon::OutlinedForward)
                ->color('gray')
                ->visible(fn () => AutoUpdates::enabled() && $this->updateAvailable() && $this->auto()->plannedFor($this->latest()) !== null)
                ->requiresConfirmation()
                ->modalHeading(fn () => __('Skip GaiaCP :version?', ['version' => $this->latest()?->version]))
                ->modalDescription(__('It is not installed automatically. The Update button still installs it, and a newer release is installed as usual.'))
                ->action(function () {
                    $version = $this->latest()->version;
                    ActivityLog::record('update.skipped', "GaiaCP {$version} skipped for automatic updates", properties: ['version' => $version]);
                    Notification::make()->success()->title(__('GaiaCP :version will not be installed automatically', ['version' => $version]))->send();
                }),
        ];
    }

    private function auto(): AutoUpdates
    {
        return app(AutoUpdates::class);
    }

    public function form(Schema $schema): Schema
    {
        $blocker = $this->auto()->blocker();

        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('Install updates automatically'))
                    ->description(__('GaiaCP installs new releases by itself, in the same steps as the Update button: database backup, maintenance mode, a check that the new version works, and the old version back if anything fails. The super admins get an email either way.'))
                    ->schema(array_values(array_filter([
                        $blocker !== null ? Callout::make(__('Not available on this copy'))->description($blocker)->info() : null,
                        Toggle::make('updates.auto.enabled')
                            ->label('Install updates automatically')
                            ->disabled($blocker !== null)
                            ->live()
                            ->helperText(fn () => $this->plan()),
                        Select::make('updates.auto.level')
                            ->label('Which releases')
                            ->options([
                                'patch' => __('Fixes only (:example)', ['example' => self::example('patch')]),
                                'minor' => __('Fixes and new features (:example)', ['example' => self::example('minor')]),
                            ])
                            ->selectablePlaceholder(false)
                            ->required()
                            ->helperText(__('A new major version (:example) is always installed with the Update button: it can change how things work.', ['example' => self::example('major')]))
                            ->visible(fn ($get) => (bool) $get('updates.auto.enabled')),
                        TextInput::make('updates.auto.time')
                            ->label('At')
                            ->required()
                            ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                            ->placeholder('03:45')
                            ->helperText(__('24-hour time, :timezone. Pick a quiet hour: the panel and client area are in maintenance mode for a minute or so.', ['timezone' => config('app.timezone')]))
                            ->visible(fn ($get) => (bool) $get('updates.auto.enabled')),
                        TextInput::make('updates.auto.wait_days')
                            ->label('Wait after a release (days)')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(30)
                            ->required()
                            ->helperText(__('A new release waits this long, so a problem others find is fixed before it reaches you.'))
                            ->visible(fn ($get) => (bool) $get('updates.auto.enabled')),
                    ]))),
            ]);
    }

    /** What happens next with the latest release, under the switch. */
    private function plan(): ?string
    {
        $release = $this->latest();
        if (! AutoUpdates::enabled() || $release === null || ! $this->updateAvailable()) {
            return null;
        }

        $at = $this->auto()->plannedFor($release);

        return $at !== null
            ? __('GaiaCP :version will be installed on :date.', ['version' => $release->version, 'date' => $at->format(Region::dateFormat().' H:i')])
            : $this->auto()->reasonNotPlanned($release);
    }

    /** 1.0.x / 1.x / 2.0 from this version, for the labels. */
    private static function example(string $level): string
    {
        [$major, $minor] = AutoUpdates::parts(Version::current());

        return match ($level) {
            'patch' => "{$major}.{$minor}.x",
            'minor' => "{$major}.x",
            default => ($major + 1).'.0',
        };
    }

    protected function forForm(array $values): array
    {
        $values['updates.auto.enabled'] = (bool) $values['updates.auto.enabled'];
        $values['updates.auto.level'] = in_array($values['updates.auto.level'], AutoUpdates::LEVELS, true) ? $values['updates.auto.level'] : 'patch';
        $values['updates.auto.time'] = AutoUpdates::time();

        return $values;
    }

    protected function forStorage(array $values): array
    {
        $values['updates.auto.enabled'] = (bool) ($values['updates.auto.enabled'] ?? false) && $this->auto()->blocker() === null;
        $values['updates.auto.level'] = in_array($values['updates.auto.level'] ?? null, AutoUpdates::LEVELS, true) ? $values['updates.auto.level'] : 'patch';
        $values['updates.auto.wait_days'] = max(0, min(30, (int) ($values['updates.auto.wait_days'] ?? 2)));

        return $values;
    }

    protected function beforeForm(): array
    {
        $current = Version::current();
        $release = $this->latest();

        return array_values(array_filter([
            match (true) {
                $this->error !== null => Callout::make(__('Could not check for updates'))->description($this->error)->danger(),
                $release === null => Callout::make(__('No release has been published yet'))->description(__('This is GaiaCP :version.', ['version' => $current]))->info(),
                $this->updateAvailable() => Callout::make(__('GaiaCP :version is available', ['version' => $release->version]))
                    ->description(__('You have :current. :version was released on :date.', ['current' => $current, 'version' => $release->version, 'date' => $release->publishedAt?->timezone(config('app.timezone'))->format(Region::dateFormat()) ?? '-']))
                    ->warning(),
                default => Callout::make(__('GaiaCP :version is up to date', ['version' => $current]))->success(),
            },
            $this->updater()->isGitCheckout()
                ? Callout::make(__('This copy runs from a Git checkout'))
                    ->description(__('It is updated by deploying from Git (git pull, composer install, migrate), so there is no Update button here.'))
                    ->info()
                : null,
            $release !== null && filled($release->notes)
                ? Section::make(__('What\'s new in :version', ['version' => $release->version]))
                    ->schema([
                        Html::make(new HtmlString('<div class="fi-prose">'.Str::markdown($release->notes, ['html_input' => 'strip', 'allow_unsafe_links' => false]).'</div>')),
                        Text::make(new HtmlString('<a href="'.e($release->pageUrl).'" target="_blank" rel="noopener">'.e(__('Release page on GitHub')).'</a>')),
                    ])
                : null,
            Section::make(__('How updating works'))
                ->schema([
                    Text::make(__('Update downloads the release and checks its checksum, then puts the panel in maintenance mode and backs up the database (copied to FTP and email as Settings → Backups says). The new code replaces the old one: .env, storage (uploads, backups, logs), the SQLite database and plugins of your own stay. Then the database is updated and the panel comes back. If a step fails, this version is put back, and the database too from that backup.')),
                    Text::make(__('From SSH: php artisan gaiacp:update')),
                ])
                ->collapsible()
                ->collapsed(),
        ]));
    }
}
