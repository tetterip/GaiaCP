<?php

namespace Plugins\Cpanel;

use App\Models\Service;
use App\Provisioning\AccountState;
use App\Provisioning\AccountUsage;
use App\Provisioning\DescribesPackages;
use App\Provisioning\HostingProvisioner;
use App\Provisioning\InstallsCertificates;
use App\Provisioning\LinksClientArea;
use App\Provisioning\ListsAccounts;
use App\Provisioning\ListsDomains;
use App\Provisioning\ManagesWordPress;
use App\Provisioning\OffersShortcuts;
use App\Provisioning\PackageLimits;
use App\Provisioning\PanelAccount;
use App\Provisioning\ProvisioningException;
use App\Provisioning\ProvisionsResellers;
use App\Provisioning\ReportsLoad;
use App\Provisioning\ServerLoad;
use App\Provisioning\WordPressInstall;
use App\Provisioning\WordPressSite;
use App\Provisioning\WpToolkit;
use App\Support\DomainName;
use Illuminate\Support\Str;

/**
 * A reseller service (`reseller` on) is a cPanel account made a reseller as it is created (createacct's `reseller`), with
 * the service's privilege list (setacls `acllist`, WHM's ACL lists). Suspending, unsuspending and terminating it use
 * WHM's reseller functions, which act on every account it owns too; its login opens WHM. Needs a server login that may
 * make resellers (root).
 */
class CpanelProvisioner implements DescribesPackages, HostingProvisioner, InstallsCertificates, LinksClientArea, ListsAccounts, ListsDomains, ManagesWordPress, OffersShortcuts, ProvisionsResellers, ReportsLoad
{
    public function __construct(private WhmClient $whm) {}

    public function testConnection(): string
    {
        $data = $this->whm->call('version');

        return 'WHM '.($data['version'] ?? 'unknown version');
    }

    /** WHM's load average of the last 5 minutes (systemloadavg); it does not say how many cores the server has. */
    public function load(): ServerLoad
    {
        $data = $this->whm->call('systemloadavg', timeout: 10);

        // The 5-minute load, as often as GaiaCP reads it (the 1-minute one jumps with each short burst)
        return new ServerLoad(ServerLoad::number($data['five'] ?? $data['one'] ?? null));
    }

    public function packages(): array
    {
        return array_map('strval', array_keys($this->packageLimits()));
    }

    /** WHM's listpkgs: QUOTA (disk) and BWLIMIT (monthly bandwidth) in MB, or "unlimited". */
    public function packageLimits(): array
    {
        // Also used for form suggestions, so fail fast.
        $data = $this->whm->call('listpkgs', timeout: 8);
        $packages = [];

        foreach ($data['pkg'] ?? [] as $pkg) {
            if (filled($pkg['name'] ?? null)) {
                $packages[(string) $pkg['name']] = PackageLimits::fromMegabytes($pkg['QUOTA'] ?? null, $pkg['BWLIMIT'] ?? null);
            }
        }

        return $packages;
    }

    /** A reseller's own cPanel account takes one of the usual packages. */
    public function resellerPackages(): array
    {
        return $this->packages();
    }

    /** WHM's listacls: the saved privilege lists (data.acl, each with a name; older answers key them by name). */
    public function resellerPrivileges(): array
    {
        $acls = $this->whm->call('listacls', timeout: 8)['acl'] ?? [];
        $names = [];

        foreach (is_array($acls) ? $acls : [] as $key => $acl) {
            $name = is_array($acl) ? ($acl['name'] ?? (is_string($key) ? $key : null)) : (is_string($key) ? $key : null);

            if (filled($name)) {
                $names[] = (string) $name;
            }
        }

        return array_values(array_unique($names));
    }

    public function accountState(Service $service): AccountState
    {
        $account = $this->findAccount($service);

        return match (true) {
            $account === null => AccountState::Missing,
            (bool) $account['suspended'] => AccountState::Suspended,
            default => AccountState::Active,
        };
    }

    /** Every account on the server: WHM's listaccts with no search. */
    public function accounts(): array
    {
        $data = $this->whm->call('listaccts', ['want' => 'user,domain,plan,suspended'], timeout: 60);

        return collect($data['acct'] ?? [])
            ->map(fn (array $acct) => new PanelAccount(
                username: (string) $acct['user'],
                domain: filled($acct['domain'] ?? null) ? (string) $acct['domain'] : null,
                package: filled($acct['plan'] ?? null) ? (string) $acct['plan'] : null,
                suspended: (bool) ($acct['suspended'] ?? false),
            ))
            ->values()
            ->all();
    }

    /**
     * Every domain of every account: main, addon and parked (WHM API 1 get_domain_info, subdomains left out). A login
     * that may not call it (a reseller's, depending on its privileges) asks each account's own cPanel instead (UAPI
     * DomainInfo::list_domains).
     */
    public function domains(): array
    {
        try {
            $data = $this->whm->call('get_domain_info', timeout: 60);

            return collect($data['domains'] ?? [])
                ->filter(fn ($row) => is_array($row) && ($row['domain_type'] ?? '') !== 'sub' && filled($row['domain'] ?? null))
                ->map(fn (array $row) => (string) $row['domain'])
                ->values()->all();
        } catch (ProvisioningException) {
            $domains = [];

            foreach ($this->accounts() as $account) {
                $list = rescue(fn () => $this->uapi($account->username, 'DomainInfo', 'list_domains'), null, report: false);

                if (! is_array($list)) {
                    if ($account->domain) {
                        $domains[] = $account->domain;
                    }

                    continue;
                }

                array_push($domains, ...array_filter([
                    (string) ($list['main_domain'] ?? $account->domain ?? ''),
                    ...array_map('strval', (array) ($list['addon_domains'] ?? [])),
                    ...array_map('strval', (array) ($list['parked_domains'] ?? [])),
                ]));
            }

            return array_values(array_unique($domains));
        }
    }

    public function accountDomain(Service $service): ?string
    {
        return $this->findAccount($service)['domain'] ?? null;
    }

    /** @return array{user: string, domain: string, suspended: int|bool}|null */
    private function findAccount(Service $service): ?array
    {
        $username = $this->username($service);

        $data = $this->whm->call('listaccts', [
            'search' => '^'.preg_quote($username).'$',
            'searchtype' => 'user',
            'searchmethod' => 'regex',
            'want' => 'user,domain,suspended',
        ]);

        return collect($data['acct'] ?? [])->firstWhere('user', $username);
    }

    public function createAccount(Service $service, string $password): void
    {
        if (! $service->domain || ! $service->package) {
            throw new ProvisioningException('A cPanel account needs a domain and a package.');
        }

        // Account creation can take a minute on a busy server.
        $this->whm->call('createacct', [
            'username' => $this->username($service),
            'domain' => DomainName::toAscii($service->domain),
            'plan' => $this->panelPackage($service->package),
            'password' => $password,
            'contactemail' => $service->client->email,
            // createacct makes it a reseller itself (setupreseller), owning its own account
            ...($service->reseller ? ['reseller' => 1] : []),
        ], timeout: 180);

        if ($service->reseller) {
            $this->setPrivileges($service);
        }
    }

    /**
     * Makes the account a reseller (setupreseller, harmless when it is one already) and gives it the service's privilege
     * list (setacls `acllist`). Without a list it keeps the privileges it has.
     */
    private function setPrivileges(Service $service): void
    {
        $username = $this->username($service);

        $this->whm->call('setupreseller', ['user' => $username, 'makeowner' => 1]);

        if (filled($service->reseller_acl)) {
            $this->whm->call('setacls', ['reseller' => $username, 'acllist' => (string) $service->reseller_acl]);
        }
    }

    /** WHM's create_user_session: a cPanel session for the account's user (WHM for a reseller), opened by its URL. */
    public function loginUrl(Service $service, string $clientIp): string
    {
        if ($service->reseller) {
            $data = $this->whm->call('create_user_session', ['user' => $this->username($service), 'service' => 'whostmgrd']);

            return (string) ($data['url'] ?? '') ?: throw new ProvisioningException('WHM create_user_session returned no URL.');
        }

        return $this->session($service);
    }

    /** cPanel app names (create_user_session's `app`), as WHMCS's cPanel module opens them. */
    public const SHORTCUTS = [
        'email' => ['Email accounts', 'heroicon-o-envelope', 'Email_Accounts'],
        'forwarders' => ['Email forwarders', 'heroicon-o-arrow-uturn-right', 'Email_Forwarders'],
        'autoresponders' => ['Autoresponders', 'heroicon-o-chat-bubble-bottom-center-text', 'Email_AutoResponders'],
        'files' => ['File Manager', 'heroicon-o-folder-open', 'FileManager_Home'],
        'databases' => ['MySQL databases', 'heroicon-o-circle-stack', 'Database_MySQL'],
        'phpmyadmin' => ['phpMyAdmin', 'heroicon-o-table-cells', 'Database_phpMyAdmin'],
        'domains' => ['Domains', 'heroicon-o-globe-alt', 'Domains_domains'],
        'cron' => ['Cron jobs', 'heroicon-o-clock', 'Cron_Home'],
        'statistics' => ['Statistics', 'heroicon-o-chart-bar', 'Stats_AWStats'],
        'backups' => ['Backups', 'heroicon-o-archive-box', 'Backups_Home'],
    ];

    public function shortcuts(): array
    {
        return array_map(fn (array $shortcut) => ['label' => __($shortcut[0]), 'icon' => $shortcut[1]], self::SHORTCUTS);
    }

    public function shortcutUrl(Service $service, string $key, string $clientIp): string
    {
        $app = self::SHORTCUTS[$key][2] ?? throw new ProvisioningException("cPanel has no shortcut {$key}.");

        return $this->session($service, $app);
    }

    /** WHM's create_user_session into the account's cPanel, opening $app when given. */
    private function session(Service $service, ?string $app = null): string
    {
        $data = $this->whm->call('create_user_session', array_filter(['user' => $this->username($service), 'service' => 'cpaneld', 'app' => $app]));

        return (string) ($data['url'] ?? '') ?: throw new ProvisioningException('WHM create_user_session returned no URL.');
    }

    /** WP Toolkit's GET /v1/installations, kept to the account's main domain and its subdomains. */
    public function wordPressSites(Service $service): array
    {
        return WpToolkit::sitesOf($this->whm->wpToolkit('GET', 'installations', user: $this->username($service))['json'], $this->mainDomain($service));
    }

    /** WP Toolkit's POST /v1/installations/{id}/login, which answers with a redirect to the signed in dashboard. */
    public function wordPressLoginUrl(Service $service, WordPressSite $site, string $clientIp): string
    {
        $answer = $this->whm->wpToolkit('POST', 'installations/'.rawurlencode($site->id).'/login', user: $this->username($service));

        return WpToolkit::loginLink($answer['location'], $answer['json'])
            ?? throw new ProvisioningException("WP Toolkit gave no login link for {$site->url}.");
    }

    /** WP Toolkit's POST /v1/installations on the account's main domain; WP Toolkit finishes it in the background. */
    public function installWordPress(Service $service, WordPressInstall $install): void
    {
        $this->whm->wpToolkit('POST', 'installations', WpToolkit::installBody($this->mainDomain($service), $install), timeout: 120, user: $this->username($service));
    }

    private function mainDomain(Service $service): string
    {
        return $service->domain ?: throw new ProvisioningException('This service has no domain.');
    }

    /** WHM's create_user_session for the server's own user (root or a reseller) into WHM itself. */
    public function adminLoginUrl(string $clientIp): string
    {
        $data = $this->whm->call('create_user_session', ['user' => $this->whm->username(), 'service' => 'whostmgrd']);

        return (string) ($data['url'] ?? '') ?: throw new ProvisioningException('WHM create_user_session returned no URL.');
    }

    /** cPanel StatsBar names => AccountUsage::COUNTS keys ("aliases" is the old name of parked domains). */
    private const STATS = [
        'emailaccounts' => 'email_accounts',
        'sqldatabases' => 'databases',
        'mysqldiskusage' => 'database_disk',
        'addondomains' => 'addon_domains',
        'parkeddomains' => 'parked_domains',
        'aliases' => 'parked_domains',
        'subdomains' => 'subdomains',
    ];

    /**
     * Disk from WHM accountsummary ("150M" of "1000M" or "unlimited"), this month's bandwidth from showbw (bytes), and
     * the rest from the account's own StatsBar (UAPI through WHM uapi_cpanel), which is left out if it fails.
     */
    public function usage(Service $service): AccountUsage
    {
        $username = $this->username($service);

        $account = $this->whm->call('accountsummary', ['user' => $username])['acct'][0] ?? null;

        if ($account === null) {
            throw new ProvisioningException("There is no cPanel account {$username}.");
        }

        $bandwidth = collect($this->whm->call('showbw', [
            'searchtype' => 'user',
            'search' => '^'.preg_quote($username).'$',
        ])['acct'] ?? [])->firstWhere('user', $username);

        return new AccountUsage(
            diskUsed: self::megabytes($account['diskused'] ?? null),
            diskLimit: self::megabytes($account['disklimit'] ?? null) ?: null,
            bandwidthUsed: is_numeric($bandwidth['totalbytes'] ?? null) ? (int) $bandwidth['totalbytes'] : null,
            bandwidthLimit: is_numeric($bandwidth['limit'] ?? null) && (int) $bandwidth['limit'] > 0 ? (int) $bandwidth['limit'] : null,
            counts: $this->stats($username),
        );
    }

    /** @return array<string, array{0: ?int, 1: ?int}> */
    private function stats(string $username): array
    {
        try {
            $items = $this->whm->call('uapi_cpanel', [
                'cpanel.user' => $username,
                'cpanel.module' => 'StatsBar',
                'cpanel.function' => 'get_stats',
                'display' => implode('|', array_keys(self::STATS)),
            ])['uapi']['data'] ?? [];
        } catch (ProvisioningException) {
            return [];
        }

        $counts = [];
        foreach (is_array($items) ? $items : [] as $item) {
            $key = self::STATS[$item['name'] ?? $item['id'] ?? ''] ?? null;

            if ($key === null) {
                continue;
            }

            // "unlimited", "∞" and empty limits are unlimited. Database space: _count / _max are bytes; count / max are
            // for showing ("698.38", "55,947.25") in the item's units, used only when the raw one is missing.
            $value = fn (mixed $raw) => is_numeric($raw) ? (int) $raw : null;
            $size = fn (mixed $raw, mixed $shown) => is_numeric($raw) ? (int) round((float) $raw)
                : (is_numeric($shown = str_replace(',', '', (string) $shown)) ? self::megabytes($shown.substr((string) ($item['units'] ?? 'M'), 0, 1)) : null);

            $counts[$key] = $key === 'database_disk'
                ? [$size($item['_count'] ?? null, $item['count'] ?? null), $size($item['_max'] ?? null, $item['max'] ?? null)]
                : [$value($item['_count'] ?? $item['count'] ?? null), $value($item['_max'] ?? $item['max'] ?? null)];
        }

        return $counts;
    }

    /** "150M", "1.5G", "512K" (megabytes when no unit) in bytes; "unlimited" and "none" as null. */
    private static function megabytes(mixed $value): ?int
    {
        if (! preg_match('/^\s*([\d.]+)\s*([KMGT])?/i', (string) $value, $m)) {
            return null;
        }

        $power = ['K' => 1, 'M' => 2, 'G' => 3, 'T' => 4][strtoupper(($m[2] ?? '') ?: 'M')];

        return (int) round((float) $m[1] * 1024 ** $power);
    }

    /** A file in the website's folder: Sectigo and the other authorities read it over HTTP (or HTTPS). */
    public function certificateValidationMethods(): array
    {
        return ['http', 'https'];
    }

    /**
     * Saves the validation file under the domain's document root (UAPI DomainInfo::single_domain_data), making the
     * /.well-known/pki-validation folders first (cPanel API 2 Fileman::mkdir; "already exists" is fine), then
     * UAPI Fileman::save_file_content as the account's user.
     */
    public function placeCertificateValidation(Service $hosting, string $method, array $details): void
    {
        $username = $this->username($hosting);
        $path = (string) ($details['path'] ?? '');

        if (! preg_match('#^/\.well-known/pki-validation/[A-Za-z0-9_-]+\.txt$#', $path) || str_contains($path, '..')) {
            throw new ProvisioningException('cPanel: the validation file must be a .txt file under /.well-known/pki-validation/.');
        }

        $root = rtrim($this->documentRoot($hosting), '/');
        $parent = $root;

        foreach (array_filter(explode('/', dirname($path))) as $folder) {
            rescue(fn () => $this->whm->call('cpanel', [
                'cpanel_jsonapi_user' => $username,
                'cpanel_jsonapi_apiversion' => 2,
                'cpanel_jsonapi_module' => 'Fileman',
                'cpanel_jsonapi_func' => 'mkdir',
                'path' => $parent,
                'name' => $folder,
            ]), report: false);
            $parent .= '/'.$folder;
        }

        $this->uapi($username, 'Fileman', 'save_file_content', [
            'dir' => $parent,
            'file' => basename($path),
            'content' => (string) ($details['content'] ?? ''),
        ]);
    }

    /** UAPI SSL::install_ssl as the account's user: installs the certificate and uses it for the domain's website. */
    public function installCertificate(Service $hosting, string $domain, string $certificate, string $privateKey, ?string $caBundle): void
    {
        $this->uapi($this->username($hosting), 'SSL', 'install_ssl', array_filter([
            'domain' => DomainName::toAscii($domain),
            'cert' => $certificate,
            'key' => $privateKey,
            'cabundle' => $caBundle,
        ], fn ($value) => filled($value)));
    }

    /** The folder the domain's website is served from. */
    private function documentRoot(Service $hosting): string
    {
        $data = $this->uapi($this->username($hosting), 'DomainInfo', 'single_domain_data', ['domain' => DomainName::toAscii((string) $hosting->domain)]);

        return (string) ($data['documentroot'] ?? '') ?: throw new ProvisioningException("cPanel did not say where the website of {$hosting->domain} is.");
    }

    /**
     * A UAPI function of the account's user, through WHM's uapi_cpanel; throws with cPanel's errors when it fails.
     *
     * @param  array<string, scalar>  $params
     */
    private function uapi(string $username, string $module, string $function, array $params = []): mixed
    {
        $result = $this->whm->call('uapi_cpanel', ['cpanel.user' => $username, 'cpanel.module' => $module, 'cpanel.function' => $function, ...$params], timeout: 60)['uapi'] ?? [];

        if ((int) ($result['status'] ?? 0) !== 1) {
            $errors = trim(implode(' ', array_map('strval', (array) ($result['errors'] ?? [])))) ?: 'unknown error';

            throw new ProvisioningException("cPanel {$module}::{$function}: {$errors}");
        }

        return $result['data'] ?? null;
    }

    /** The group of GaiaCP's links in the account's cPanel (create_integration_group's group_id). */
    public const LINK_GROUP = 'gaiacp';

    /** Every link key GaiaCP has put in a cPanel (the core's PanelClientLinks::KEYS), so the ones left out are removed. */
    private const LINK_KEYS = ['notices', 'tickets', 'profile', 'upgrade', 'domain'];

    /** create_integration_link's `implements` per link: cPanel also puts billing, support and customer service links in the user menu. */
    private const LINK_IMPLEMENTS = ['notices' => 'billing', 'tickets' => 'support', 'profile' => 'customer_service'];

    /**
     * WHM's integration links (WHM API 1 create_integration_group / create_integration_link, the "cpanel-integration"
     * privilege, which a reseller has only when root gives it): a group with the company's name in the account's
     * cPanel, one link per entry. A link whose `app` already exists is replaced; the ones no longer offered are removed.
     * No autologin_token_url: the link opens the client area, which asks for its login when needed.
     */
    public function linkClientArea(Service $service, string $group, array $links): void
    {
        $user = $this->username($service);

        $this->whm->call('create_integration_group', ['user' => $user, 'group_id' => self::LINK_GROUP, 'label' => $group, 'order' => 1]);

        $order = 1;

        foreach ($links as $key => $link) {
            $this->whm->call('create_integration_link', [
                'user' => $user,
                'app' => self::LINK_GROUP.'_'.$key,
                'label' => $link['label'],
                'url' => $link['url'],
                'group_id' => self::LINK_GROUP,
                'order' => $order++,
                'implements' => self::LINK_IMPLEMENTS[$key] ?? 'billing',
                // Required, and sent only to an autologin_token_url, which these links don't have.
                'subscriber_unique_id' => (string) $service->id,
                'token' => Str::random(32),
            ]);
        }

        foreach (array_diff(self::LINK_KEYS, array_keys($links)) as $key) {
            rescue(fn () => $this->whm->call('remove_integration_link', ['user' => $user, 'app' => self::LINK_GROUP.'_'.$key]), report: false);
        }
    }

    /** A reseller with every account it owns (suspendreseller), else the one account. */
    public function suspendAccount(Service $service, string $reason): void
    {
        $service->reseller
            ? $this->whm->call('suspendreseller', ['user' => $this->username($service), 'reason' => $reason], timeout: 180)
            : $this->whm->call('suspendacct', ['user' => $this->username($service), 'reason' => $reason]);
    }

    public function unsuspendAccount(Service $service): void
    {
        $service->reseller
            ? $this->whm->call('unsuspendreseller', ['user' => $this->username($service)], timeout: 180)
            : $this->whm->call('unsuspendacct', ['user' => $this->username($service)]);
    }

    /** A reseller goes with every account it owns and its own (terminatereseller with `terminatereseller` 1). */
    public function terminateAccount(Service $service): void
    {
        $service->reseller
            ? $this->whm->call('terminatereseller', ['user' => $this->username($service), 'terminatereseller' => 1], timeout: 600)
            : $this->whm->call('removeacct', ['username' => $this->username($service)], timeout: 180);
    }

    /** A reseller also gets its privilege list again (the service's, which may have changed with it). */
    public function changePackage(Service $service, string $package): void
    {
        $this->whm->call('changepackage', ['user' => $this->username($service), 'pkg' => $this->panelPackage($package)]);

        if ($service->reseller) {
            $this->setPrivileges($service);
        }
    }

    public function changePassword(Service $service, string $password): void
    {
        $this->whm->call('passwd', ['user' => $this->username($service), 'password' => $password]);
    }

    /**
     * The package's name on this server. WHM names a reseller's packages "{reseller}_{name}", so a product can say just
     * "pyrgi" and be set up on two reseller logins (ttrpgr_pyrgi, ttrpeu_pyrgi), as with WHMCS. A name the server lists
     * as it is (root's, "default", or one already with a prefix) is used unchanged.
     */
    public function panelPackage(string $package): string
    {
        $login = $this->whm->username();
        $prefixed = "{$login}_{$package}";

        if ($login === 'root' || str_starts_with($package, "{$login}_")) {
            return $package;
        }

        $names = $this->packages();

        return ! in_array($package, $names, true) && in_array($prefixed, $names, true) ? $prefixed : $package;
    }

    private function username(Service $service): string
    {
        return $service->username
            ?: throw new ProvisioningException('This service has no cPanel username.');
    }
}
