<?php

namespace App\Providers;

use App\Auth\PasswordBrokerManager;
use App\Auth\UserProvider;
use App\Database\MariaDbConnection;
use App\Database\MySqlConnection;
use App\Database\SQLiteConnection;
use App\Invoices\NoticeLedger;
use App\Models\ApiKey;
use App\Models\CreditTransaction;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Notifications\ResetAdminPassword;
use App\Plugins\PluginManager;
use App\Support\ClientFields;
use App\Support\Currencies;
use App\Support\DateQueries;
use App\Support\Demo;
use App\Support\IpNetwork;
use App\Support\Locales;
use App\Support\OrderableProducts;
use App\Support\Region;
use App\Support\RequestMemo;
use App\Support\Seo;
use App\Support\Settings;
use App\Support\TemporaryUploads;
use App\Support\TldLookup;
use App\Support\Translations;
use App\Support\Version;
use BladeUI\Icons\Factory as IconFactory;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Auth\Notifications\ResetPassword as FilamentResetPassword;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Pages\BasePage;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Table;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** Webhook calls one sender may make to one plugin in a minute. */
    public const WEBHOOKS_PER_MINUTE = 120;

    /**
     * How dates are written everywhere: Settings → General → Date format.
     *
     * @deprecated since 1.0, kept for plugins written before it: use App\Support\Region::dateFormat()
     */
    public static function dateFormat(): string
    {
        return Region::dateFormat();
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Times are stored in UTC (App\Database\SendsTimesInUtc, App\Models\Concerns\StoresTimesInUtc)
        Connection::resolverFor('sqlite', fn ($pdo, $database, $prefix, $config) => new SQLiteConnection($pdo, $database, $prefix, $config));
        Connection::resolverFor('mysql', fn ($pdo, $database, $prefix, $config) => new MySqlConnection($pdo, $database, $prefix, $config));
        Connection::resolverFor('mariadb', fn ($pdo, $database, $prefix, $config) => new MariaDbConnection($pdo, $database, $prefix, $config));
        $this->app->extend('auth.password', fn ($manager, $app) => new PasswordBrokerManager($app));

        // Building the demo's data (App\Support\DemoSnapshot): this process migrates and seeds that SQLite file, not
        // the live database, before anything reads it. Read from the process's own environment, so a cached config can't hide it.
        if (is_string($building = getenv('GAIACP_DEMO_BUILD')) && $building !== '') {
            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => $building,
                'gaiacp.demo.enabled' => true,
            ]);
        }

        // Plugins (plugins/*): their config.php is merged here, before anything reads config.
        $this->app->singleton(PluginManager::class);
        $this->app->scoped(Currencies::class); // Settings → Currencies, read once per request
        $this->app->scoped(Translations::class); // the languages found, read once per request
        $this->app->scoped(ClientFields::class); // Settings → Client fields, read once per request
        $this->app->scoped(OrderableProducts::class); // the products a client can order, read once per request
        $this->app->scoped(TldLookup::class); // the TLD table, read once per request (Tld::match())
        $this->app->make(PluginManager::class)->registerConfig($this->app);

        // "Forgot password?" mail: sent at once (Filament's own is queued) in the admin's language
        $this->app->bind(FilamentResetPassword::class, fn ($app, array $parameters) => new ResetAdminPassword($parameters['token']));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The users provider: Laravel's eloquent one, plus passwords imported from WHMCS
        Auth::provider('gaiacp', fn ($app, array $config) => new UserProvider($app['hash'], $config['model']));

        // GaiaCP's own icons (resources/svg) as "gcp-<file>", e.g. gcp-good-news: the green tick of an empty list
        // that is good news (no tickets waiting, no failed jobs), coloured by filament.tables.
        $this->callAfterResolving(IconFactory::class, fn (IconFactory $icons) => $icons->add('gaiacp', ['path' => resource_path('svg'), 'prefix' => 'gcp']));

        // Livewire's temporary uploads only for an upload field the page shows (App\Support\TemporaryUploads)
        TemporaryUploads::register();

        // What a client typed ({{ }} in an email's Markdown view) is never a link or a picture there
        Markdown::withSecuredEncoding();

        // nonce="…" for an inline <script> of a view, so the Content-Security-Policy lets it run (App\Support\ContentSecurityPolicy)
        Blade::directive('nonce', fn () => '<?php if (filled($__cspNonce = \\App\\Support\\ContentSecurityPolicy::nonce())) echo \'nonce="\'.e($__cspNonce).\'"\'; ?>');

        // Save / Create stay at the foot of the screen on long forms (styled by filament/sticky-actions), on the right
        // with Save rightmost, like the Settings pages' Save bar
        BasePage::stickyFormActions();
        BasePage::alignFormActionsEnd();

        // whereOnDate(): whereDate() as a range the column's index can serve
        DateQueries::register();

        // What a request keeps for its menus and counts (RequestMemo) is worked out again once anything is written
        Event::listen(QueryExecuted::class, fn (QueryExecuted $query) => RequestMemo::written($query->sql));

        // A notice's payments, kept for the request (NoticeLedger), are read again once one of them changes
        foreach ([InvoiceItem::class, Payment::class, CreditTransaction::class] as $model) {
            $model::saved(fn () => NoticeLedger::forget());
            $model::deleted(fn () => NoticeLedger::forget());
        }

        // The page being shown, for its title in link previews (App\Support\Seo::title(), read in the head)
        View::composer('filament-panels::components.layout.base', fn (ViewContract $view) => Seo::showing($view->getData()['livewire'] ?? null));

        // REST API: calls per minute for each key (by IP before a key is known)
        RateLimiter::for('gaiacp-api', fn (Request $request) => Limit::perMinute(max(1, (int) config('gaiacp.api.per_minute', 120)))
            ->by(ApiKey::current() ? 'key:'.ApiKey::current()->id : 'ip:'.IpNetwork::of($request->ip())));

        // Plugins' webhooks (routes/webhooks.php): calls per minute from one sender to one of them; a payment provider
        // that is told to wait sends the event again later
        RateLimiter::for('gaiacp-webhooks', fn (Request $request) => Limit::perMinute(self::WEBHOOKS_PER_MINUTE)
            ->by($request->route()?->uri().'|'.IpNetwork::of($request->ip())));

        $plugins = $this->app->make(PluginManager::class);
        $plugins->registerTranslations($this->app->make('translator'));
        $plugins->registerViews($this->app->make('view'));
        $this->commands($plugins->commands());
        $this->loadMigrationsFrom($plugins->migrationPaths());

        // Each plugin's installed version (`plugins.version`), noted after every migrate: deploys, gaiacp:update, install
        Event::listen([MigrationsEnded::class, NoPendingMigrations::class], function (MigrationsEnded|NoPendingMigrations $event) use ($plugins) {
            if ($event->method === 'up' && ! ($event instanceof MigrationsEnded && ($event->options['pretend'] ?? false))) {
                $plugins->recordVersions();
            }
        });

        Settings::apply();

        // The public demo: no email or HTTP call leaves the server (App\Support\Demo)
        if (Demo::enabled()) {
            Demo::boot();
        }

        // `php artisan about` names the GaiaCP version (the VERSION file)
        AboutCommand::add('GaiaCP', fn (): array => ['Version' => Version::current(), 'Stage' => Version::stage() ?? 'stable']);

        // The default language (first of gaiacp.locales) for the daily jobs and the login page; the
        // panel switches to the admin's own (SetLocale) and emails to the client's (ClientMail).
        app()->setLocale(Locales::default());
        app('translator')->setFallback(Locales::default());

        // Labels go through __(), written ones and the ones Filament makes from field names alike, so a
        // language file translates them without wrapping each ->label() (App\Support\Locales).
        foreach ([Field::class, Entry::class, Column::class, BaseFilter::class, Action::class, ActionGroup::class] as $component) {
            $component::configureUsing(fn ($c) => $c->translateLabel());
        }

        Table::configureUsing(fn (Table $table) => $table
            ->defaultDateDisplayFormat(Region::dateFormat())
            ->defaultDateTimeDisplayFormat(Region::dateFormat().' H:i'));

        // The calendar opens as before, and the date can also be typed in the display format
        // (resources/views/filament/typeable-dates.blade.php reads data-typeable-date).
        DatePicker::configureUsing(fn (DatePicker $picker) => $picker
            ->native(false)
            ->displayFormat(Region::dateFormat())
            ->firstDayOfWeek(1)
            ->extraTriggerAttributes(fn (DatePicker $picker): array => $picker->isDisabled() || $picker->isReadOnly() ? [] : [
                'data-typeable-date' => convert_date_format($picker->getDisplayFormat())->to('day.js'),
                'inputmode' => 'numeric',
                'autocomplete' => 'off',
            ], merge: true));
    }
}
