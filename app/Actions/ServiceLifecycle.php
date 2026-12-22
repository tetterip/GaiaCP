<?php

namespace App\Actions;

use App\Enums\MailTemplate;
use App\Enums\ServiceStatus;
use App\Mail\ClientMailer;
use App\Models\ActivityLog;
use App\Models\Service;
use App\Provisioning\AccountState;
use App\Provisioning\AccountUsage;
use App\Provisioning\ChecksUsernames;
use App\Provisioning\ControlsPower;
use App\Provisioning\DescribesMachine;
use App\Provisioning\HostingProvisioner;
use App\Provisioning\IssuesFreeCertificates;
use App\Provisioning\LinksClientArea;
use App\Provisioning\MachineDetails;
use App\Provisioning\ManagesWordPress;
use App\Provisioning\OffersShortcuts;
use App\Provisioning\ProvisionerFactory;
use App\Provisioning\ProvisioningException;
use App\Provisioning\ProvisionsResellers;
use App\Provisioning\SharesPanelLogin;
use App\Provisioning\UsernameGenerator;
use App\Provisioning\WordPressInstall;
use App\Provisioning\WordPressSite;
use App\Support\DomainName;
use App\Support\PanelClientLinks;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Create / suspend / unsuspend / terminate / change package.
 *
 * Hosting services with a server go through the panel API; every other
 * service (domain, maintenance, …) only changes status here. Each method
 * checks the current state first, so calling it twice is harmless, and
 * every outcome, including failures, lands in the activity log. A failed
 * API call leaves the service unchanged and throws ProvisioningException.
 * Creating, suspending and unsuspending email the client (when that template is on).
 */
class ServiceLifecycle
{
    /** How long a usage reading is kept before the panel is asked again. */
    public const USAGE_MINUTES = 15;

    /** The suspension reason of a service marked suspended because its account was suspended on the server. */
    public const SUSPENDED_ON_SERVER = 'Suspended on the server';

    /** How long the list of an account's WordPress sites is kept. */
    public const WORDPRESS_MINUTES = 5;

    public function __construct(
        private ProvisionerFactory $provisioners,
        private UsernameGenerator $usernames,
        private ClientMailer $mailer,
    ) {}

    /**
     * Create the account on the service's server. A pending service becomes active and gets the
     * welcome email. An active or suspended one is created again, for when it was moved to another
     * server: the old server is not touched, a suspended one is suspended on the new server too,
     * and the welcome email goes out only when asked.
     *
     * An account that is already there is taken for a pending service's own only when GaiaCP asked for it before (a try
     * whose answer never came); any other one, even with this username and domain, belongs to someone until an admin
     * says it is this client's ($linkExisting). It is then linked as it is, its password unknown here, so without a
     * welcome email.
     */
    public function create(Service $service, bool $sendWelcome = true, bool $linkExisting = false): void
    {
        if (! $this->onPanel($service)) {
            throw new ProvisioningException('Only hosting services with a server can be created on a panel.');
        }

        if (! in_array($service->status, [ServiceStatus::Pending, ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            throw new ProvisioningException('Only pending, active or suspended services can be created.');
        }

        $wasPending = $service->status === ServiceStatus::Pending;

        $service->username = $service->username ?: $this->usernames->forService($service);
        $service->save();
        $account = "account:{$service->server_id}:".mb_strtolower("{$service->username}:{$service->domain}");

        $linked = $this->panel($service, 'account.created', function (HostingProvisioner $panel) use ($service, $account, $wasPending, $linkExisting): bool {
            if ($service->reseller && ! $panel instanceof ProvisionsResellers) {
                throw new ProvisioningException("The panel of {$service->server->name} can't make reseller accounts.");
            }

            if ($panel->accountState($service) === AccountState::Missing) {
                if ($wasPending && ! $service->askedFor($account) && $panel instanceof ChecksUsernames && $panel->usernameTaken($service->username)) {
                    throw new ProvisioningException("{$service->server->name} already has a user {$service->username}, which GaiaCP did not create for this service. Change the username.");
                }

                $service->password = $service->password ?: Str::password(16, symbols: false);
                $service->rememberAsking($account);
                $panel->createAccount($service, $service->password);

                if ($service->status === ServiceStatus::Suspended) {
                    $panel->suspendAccount($service, (string) $service->suspension_reason);
                }

                return false;
            }

            // The same cPanel username, or the domain under another Plesk customer
            $domain = $panel->accountDomain($service);

            if (strcasecmp((string) $domain, (string) $service->domain) !== 0) {
                throw new ProvisioningException("{$service->server->name} already has a different account for this service ({$domain}). Change the username or check the server.");
            }

            if ($wasPending && ! $service->askedFor($account)) {
                if (! $linkExisting) {
                    $service->rememberFinding($account);

                    throw new ProvisioningException("{$service->server->name} already has the account {$service->username} for {$domain}, which GaiaCP did not create for this service. If it belongs to this client, open the service, choose Account → Create on server and turn on \"Use the account that is already there\".");
                }

                $service->rememberAsking($account); // its own from now on

                return true;
            }

            // The first try may have made the reseller and then failed on its privilege list: give it again, so the
            // account never stays with the server's default privileges (only WHM keeps a list apart from the package)
            if ($service->reseller && filled($service->reseller_acl) && filled($service->package)) {
                $panel->changePackage($service, $service->package);
            }

            return false;
        });

        if ($wasPending) {
            $service->update(['status' => ServiceStatus::Active]);
        }

        if ($linked) {
            ActivityLog::record('account.linked', "Account {$service->username} was already on {$service->server->name} and is linked to this service", $service);

            return;
        }

        ActivityLog::record('account.created', ($service->reseller ? 'Reseller account' : 'Account')." {$service->username} created on {$service->server->name}", $service);

        // The client area's links inside the new account's panel; a refusal (a reseller without the right) never undoes the account.
        if (PanelClientLinks::enabled() && $this->linksClientArea($service)) {
            rescue(fn () => $this->linkClientArea($service), report: false);
        }

        if ($wasPending || $sendWelcome) {
            $this->mailer->hostingWelcome($service);
        }
    }

    /**
     * Suspend on the panel and here. Also allowed on a service already marked suspended,
     * since the status field can be edited by hand: the panel is checked either way.
     */
    public function suspend(Service $service, string $reason): void
    {
        if (! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            throw new ProvisioningException('Only active or suspended services can be suspended.');
        }

        $acted = false;

        if ($this->onPanel($service)) {
            $acted = $this->panel($service, 'account.suspended', function (HostingProvisioner $panel) use ($service, $reason) {
                if ($panel->accountState($service) !== AccountState::Active) {
                    return false;
                }

                $panel->suspendAccount($service, $reason);

                return true;
            }, ['reason' => $reason]); // the module queue retries it with the same reason
        }

        $wasActive = $service->status === ServiceStatus::Active;

        if (! $wasActive && ! $acted) {
            return; // suspended on both sides already
        }

        $service->update(['status' => ServiceStatus::Suspended, 'suspension_reason' => $reason]);
        ActivityLog::record('service.suspended', "Suspended: {$reason}", $service);

        if ($wasActive) {
            $this->mailer->service(MailTemplate::ServiceSuspension, $service, ['suspension_reason' => $reason]);
        }
    }

    /** Unsuspend on the panel and here; like suspend(), also on a service already marked active. */
    public function unsuspend(Service $service): void
    {
        if (! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            return;
        }

        $acted = false;

        if ($this->onPanel($service)) {
            $acted = $this->panel($service, 'account.unsuspended', function (HostingProvisioner $panel) use ($service) {
                if ($panel->accountState($service) !== AccountState::Suspended) {
                    return false;
                }

                $panel->unsuspendAccount($service);

                return true;
            });
        }

        $wasSuspended = $service->status === ServiceStatus::Suspended;

        if (! $wasSuspended && ! $acted) {
            return; // active on both sides already
        }

        $service->update(['status' => ServiceStatus::Active, 'suspension_reason' => null]);
        ActivityLog::record('service.unsuspended', 'Unsuspended', $service);

        if ($wasSuspended) {
            $this->mailer->service(MailTemplate::ServiceUnsuspension, $service);
        }
    }

    public function terminate(Service $service): void
    {
        if (in_array($service->status, [ServiceStatus::Terminated, ServiceStatus::Cancelled], true)) {
            return;
        }

        // A pending service was never created on the panel.
        if ($this->onPanel($service) && $service->status !== ServiceStatus::Pending) {
            $this->panel($service, 'account.terminated', function (HostingProvisioner $panel) use ($service) {
                if ($panel->accountState($service) !== AccountState::Missing) {
                    $panel->terminateAccount($service);
                }
            });
        }

        $service->update(['status' => ServiceStatus::Terminated, 'suspension_reason' => null]);
        ActivityLog::record('service.terminated', 'Terminated'.($this->onPanel($service) ? "; account {$service->username} removed" : ''), $service);
    }

    /**
     * Set a new login password on the panel, then store it (encrypted). With $sharedLogin, the client's panel login
     * shared by their accounts there (SharesPanelLogin: Plesk's customer) gets it too, first. The password itself is
     * never logged.
     */
    public function changePassword(Service $service, string $password, bool $sharedLogin = false): void
    {
        if (! $this->onPanel($service)) {
            throw new ProvisioningException('Only hosting services with a server have a panel password.');
        }

        if (! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            throw new ProvisioningException('Only active or suspended accounts can change password.');
        }

        $login = $this->panel($service, 'account.password_changed', function (HostingProvisioner $panel) use ($service, $password, $sharedLogin): ?string {
            $login = $sharedLogin && $panel instanceof SharesPanelLogin ? $panel->sharedLogin($service) : null;

            // First, since a panel's rules are usually stricter for its login: a refusal changes nothing.
            if ($login !== null) {
                $panel->changeSharedLoginPassword($service, $password);
            }

            $panel->changePassword($service, $password);

            return $login;
        });

        $service->update(['password' => $password]);
        ActivityLog::record('account.password_changed', "Password of {$service->username} changed on {$service->server->name}".($login !== null ? ", and of the panel login {$login}" : ''), $service);
    }

    /**
     * The client's panel login shared by their accounts on that panel (SharesPanelLogin), when it is not the service's
     * own username; null when it is, when the panel has none or can't be reached. Kept 5 minutes (a plain string).
     */
    public function sharedLogin(Service $service): ?string
    {
        if (! $this->onPanel($service) || ! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            return null;
        }

        $login = Cache::remember("service-shared-login:{$service->id}", 300, fn (): string => (string) rescue(function () use ($service) {
            $panel = $this->provisioners->forService($service);

            return $panel instanceof SharesPanelLogin ? $panel->sharedLogin($service) : null;
        }, null, report: false));

        return $login !== '' ? $login : null;
    }

    /**
     * A one-time control panel login link for an active account (the client area's "Log in to …"). Logged without
     * the link, which carries the session.
     */
    public function loginUrl(Service $service, string $clientIp, ?string $shortcut = null): string
    {
        if (! $this->onPanel($service) || $service->status !== ServiceStatus::Active) {
            throw new ProvisioningException('Only active hosting services with a server have a panel login.');
        }

        $url = $this->panel($service, 'account.panel_login', function (HostingProvisioner $panel) use ($service, $clientIp, $shortcut) {
            if ($shortcut === null) {
                return $panel->loginUrl($service, $clientIp);
            }

            if (! $panel instanceof OffersShortcuts || ! array_key_exists($shortcut, $panel->shortcuts())) {
                throw new ProvisioningException("The panel of {$service->server->name} has no shortcut {$shortcut}.");
            }

            return $panel->shortcutUrl($service, $shortcut, $clientIp);
        });

        ActivityLog::record('account.panel_login', "Panel login link for {$service->username} created on {$service->server->name}".($shortcut !== null ? " (shortcut: {$shortcut})" : ''), $service);

        return $url;
    }

    /**
     * Whether the account exists on its server and is active or suspended there, read from the panel at most once a
     * minute ($fresh reads it now). Shown on the admin's service page beside the status stored here, which can be
     * edited by hand. Only a reading, so it is not logged; a failure throws ProvisioningException.
     */
    public function serverState(Service $service, bool $fresh = false): AccountState
    {
        if (! $this->onPanel($service) || blank($service->username)) {
            throw new ProvisioningException('Only hosting services with a server and a username have an account there.');
        }

        $key = "service-server-state:{$service->id}";

        if ($fresh) {
            Cache::forget($key);
        }

        // Kept as the case's name: the cache unserializes no objects (cache.serializable_classes).
        $name = Cache::remember($key, 60, fn (): string => $this->provisioners->forService($service)->accountState($service)->name);

        return constant(AccountState::class.'::'.$name);
    }

    /**
     * The service page's "Mark as … here": the status stored here takes the account's state on the server, without
     * touching the server or emailing the client. Nothing changes when they already agree or the account is missing.
     */
    public function followServer(Service $service): void
    {
        if (! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            throw new ProvisioningException('Only active or suspended services follow the server.');
        }

        $state = $this->serverState($service, fresh: true);
        $status = match ($state) {
            AccountState::Active => ServiceStatus::Active,
            AccountState::Suspended => ServiceStatus::Suspended,
            AccountState::Missing => null,
        };

        if ($status === null || $status === $service->status) {
            return;
        }

        $service->update([
            'status' => $status,
            'suspension_reason' => $status === ServiceStatus::Suspended ? ($service->suspension_reason ?: self::SUSPENDED_ON_SERVER) : null,
        ]);
        ActivityLog::record('service.status_matched', "Status set to {$status->value} to match the account on {$service->server->name}", $service);
    }

    /**
     * Disk space and bandwidth of an active or suspended account, read from the panel at most every USAGE_MINUTES
     * ($fresh reads it now). Only a reading, so it is not logged; a failure throws ProvisioningException.
     */
    public function usage(Service $service, bool $fresh = false): AccountUsage
    {
        if (! $this->onPanel($service) || ! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            throw new ProvisioningException('Only active or suspended hosting services with a server have usage.');
        }

        $key = "service-usage:{$service->id}";

        if ($fresh) {
            Cache::forget($key);
        }

        // Kept as an array: the cache unserializes no objects (cache.serializable_classes).
        return AccountUsage::fromArray(Cache::remember($key, now()->addMinutes(self::USAGE_MINUTES), fn () => $this->provisioners->forService($service)
            ->usage($service)
            ->readAt(CarbonImmutable::now())
            ->toArray()));
    }

    /** Whether an active account's panel manages WordPress (ManagesWordPress); asks nothing of the panel. */
    public function managesWordPress(Service $service): bool
    {
        return $this->onPanel($service) && $service->status === ServiceStatus::Active
            && rescue(fn () => $this->provisioners->forService($service) instanceof ManagesWordPress, false, report: false);
    }

    /**
     * The WordPress sites of an active account, read from the panel at most every WORDPRESS_MINUTES ($fresh reads them
     * now). Only a reading, so it is not logged; a failure throws ProvisioningException.
     *
     * @return list<WordPressSite>
     */
    public function wordPressSites(Service $service, bool $fresh = false): array
    {
        if (! $this->managesWordPress($service)) {
            throw new ProvisioningException('Only active hosting services on a panel that manages WordPress have WordPress sites.');
        }

        $key = "service-wordpress:{$service->id}";

        if ($fresh) {
            Cache::forget($key);
        }

        $panel = $this->provisioners->forService($service);

        if (! $panel instanceof ManagesWordPress) {
            throw new ProvisioningException("The panel of {$service->server->name} does not manage WordPress.");
        }

        // Kept as plain arrays: the cache unserializes no objects.
        $sites = Cache::remember($key, now()->addMinutes(self::WORDPRESS_MINUTES), fn () => array_map(
            fn (WordPressSite $site) => $site->toArray(),
            $panel->wordPressSites($service),
        ));

        return $this->withoutOthersSites($service, array_map(WordPressSite::fromArray(...), $sites));
    }

    /**
     * Leaves out the sites on a subdomain that is another hosting service's domain on the same server (a client given
     * blog.agency.gr while agency.gr is someone else's): WP Toolkit lists every site its login sees, and the panel
     * plugins keep only the account's domain and its subdomains (by the panel's domain of each site, never its URL).
     *
     * @param  list<WordPressSite>  $sites
     * @return list<WordPressSite>
     */
    private function withoutOthersSites(Service $service, array $sites): array
    {
        $own = mb_strtolower(DomainName::toAscii((string) $service->domain));

        $others = Service::query()
            ->where('server_id', $service->server_id)
            ->whereKeyNot($service->getKey())
            ->whereNotIn('status', [ServiceStatus::Cancelled, ServiceStatus::Terminated])
            ->whereNotNull('domain')
            ->pluck('domain')
            ->map(fn (string $domain) => mb_strtolower(DomainName::toAscii($domain)))
            ->filter(fn (string $domain) => str_ends_with($domain, '.'.$own))
            ->all();

        if ($others === []) {
            return $sites;
        }

        return array_values(array_filter($sites, function (WordPressSite $site) use ($others) {
            // Whose a site is goes by the panel's domain (as WpToolkit::sitesOf() keeps them), not the site's own URL
            $host = $site->domain ?? mb_strtolower(DomainName::toAscii((string) parse_url($site->url, PHP_URL_HOST)));

            foreach ($others as $other) {
                if ($host === $other || str_ends_with($host, '.'.$other)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * A one-time link into the dashboard of one of the account's own WordPress sites (read again from the panel, so a
     * site of another account is refused). Logged without the link.
     */
    public function wordPressLoginUrl(Service $service, string $siteId, string $clientIp): string
    {
        $site = collect($this->wordPressSites($service, fresh: true))->first(fn (WordPressSite $site) => $site->id === $siteId)
            ?? throw new ProvisioningException("{$service->username} has no WordPress site {$siteId}.");

        $url = $this->panel($service, 'account.wordpress_login', function (HostingProvisioner $panel) use ($service, $site, $clientIp) {
            if (! $panel instanceof ManagesWordPress) {
                throw new ProvisioningException("The panel of {$service->server->name} does not manage WordPress.");
            }

            return $panel->wordPressLoginUrl($service, $site, $clientIp);
        });

        ActivityLog::record('account.wordpress_login', "WordPress login link for {$site->url} created on {$service->server->name}", $service);

        return $url;
    }

    /** Starts a WordPress install on the account's main domain; the list is read again next time. */
    public function installWordPress(Service $service, WordPressInstall $install): void
    {
        if (! $this->managesWordPress($service)) {
            throw new ProvisioningException('Only active hosting services on a panel that manages WordPress can install WordPress.');
        }

        $this->panel($service, 'account.wordpress_installed', function (HostingProvisioner $panel) use ($service, $install) {
            if (! $panel instanceof ManagesWordPress) {
                throw new ProvisioningException("The panel of {$service->server->name} does not manage WordPress.");
            }

            $panel->installWordPress($service, $install);
        });

        Cache::forget("service-wordpress:{$service->id}");

        $where = rtrim("{$service->domain}/".trim($install->path, '/'), '/');
        ActivityLog::record('account.wordpress_installed', "WordPress install started on {$where} (admin {$install->username}) on {$service->server->name}", $service);
    }

    /**
     * Start, shut down, restart or stop an active account's machine (ControlsPower: a Proxmox VPS). A suspended one
     * stays off: unsuspending starts it.
     */
    public function power(Service $service, string $action): void
    {
        if (! $this->onPanel($service) || $service->status !== ServiceStatus::Active) {
            throw new ProvisioningException('Only active hosting services with a server can be started or stopped.');
        }

        if (! in_array($action, ControlsPower::ACTIONS, true)) {
            throw new ProvisioningException("Unknown power action {$action}.");
        }

        $this->panel($service, 'account.power', function (HostingProvisioner $panel) use ($service, $action) {
            if (! $panel instanceof ControlsPower) {
                throw new ProvisioningException("The panel of {$service->server->name} cannot start or stop accounts.");
            }

            $panel->power($service, $action);
        });

        ActivityLog::record('account.power', "Power {$action} for {$service->username} on {$service->server->name}", $service, properties: ['action' => $action]);
    }

    /**
     * Has the panel issue a free certificate (Let's Encrypt, IssuesFreeCertificates) for an active account's domain.
     *
     * @return list<string> the names the certificate covers
     */
    public function issueFreeCertificate(Service $service): array
    {
        if (! $this->onPanel($service) || $service->status !== ServiceStatus::Active) {
            throw new ProvisioningException('Only active hosting services with a server can get a free certificate.');
        }

        $names = $this->panel($service, 'account.free_certificate', function (HostingProvisioner $panel) use ($service) {
            if (! $panel instanceof IssuesFreeCertificates) {
                throw new ProvisioningException("The panel of {$service->server->name} cannot issue free certificates.");
            }

            return $panel->issueFreeCertificate($service);
        });

        ActivityLog::record('account.free_certificate', "Free SSL certificate (Let's Encrypt) for ".implode(', ', $names)." on {$service->server->name}", $service, properties: ['names' => $names]);

        return $names;
    }

    /** Whether the panel of an active account can issue it a free certificate; asks nothing of the panel. */
    public function issuesFreeCertificates(Service $service): bool
    {
        return $this->onPanel($service)
            && $service->status === ServiceStatus::Active
            && rescue(fn () => $this->provisioners->forService($service) instanceof IssuesFreeCertificates, false, report: false);
    }

    /**
     * Puts the client area's links (PanelClientLinks: payment notices, tickets, profile, upgrade, new domain) in an
     * account's own control panel (LinksClientArea: cPanel), replacing the ones put there before.
     *
     * @return list<string> the labels of the links now there
     */
    public function linkClientArea(Service $service): array
    {
        if (! $this->onPanel($service) || ! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true) || blank($service->username)) {
            throw new ProvisioningException('Only active or suspended hosting accounts on a server can get the client area links.');
        }

        $links = PanelClientLinks::for($service);

        $this->panel($service, 'account.client_links', function (HostingProvisioner $panel) use ($service, $links) {
            if (! $panel instanceof LinksClientArea) {
                throw new ProvisioningException("The panel of {$service->server->name} cannot show links to the client area.");
            }

            $panel->linkClientArea($service, PanelClientLinks::group(), $links);
        });

        $labels = array_column($links, 'label');

        ActivityLog::record('account.client_links', "Client area links put in the panel of {$service->username} on {$service->server->name}", $service, properties: ['links' => array_keys($links)]);

        return $labels;
    }

    /** Whether the account's panel can show links to the client area (LinksClientArea); asks nothing of the panel. */
    public function linksClientArea(Service $service): bool
    {
        return $this->onPanel($service)
            && rescue(fn () => $this->provisioners->forService($service) instanceof LinksClientArea, false, report: false);
    }

    /** Whether the service is a machine (DescribesMachine: a Proxmox VPS) rather than a website; asks nothing of the panel. */
    public function isMachine(Service $service): bool
    {
        return $this->onPanel($service)
            && rescue(fn () => $this->provisioners->forService($service) instanceof DescribesMachine, false, report: false);
    }

    /**
     * An active or suspended machine's state, size and addresses, read at most once a minute (power actions read it
     * again).
     */
    public function machine(Service $service, bool $fresh = false): MachineDetails
    {
        if (! $this->isMachine($service) || ! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            throw new ProvisioningException('Only active or suspended machines can be described.');
        }

        $key = "service-machine:{$service->id}";

        if ($fresh) {
            Cache::forget($key);
        }

        // Kept as an array: the cache unserializes no objects (cache.serializable_classes).
        return MachineDetails::fromArray(Cache::remember($key, now()->addMinute(), function () use ($service) {
            $panel = $this->provisioners->forService($service);

            return $panel instanceof DescribesMachine ? $panel->machine($service)->readAt(CarbonImmutable::now())->toArray() : [];
        }));
    }

    /**
     * Whether a new password reaches the machine only at its next start: it runs, and no guest agent answers in it to
     * set the password at once. False for anything that is not a machine, or that cannot be asked.
     */
    public function passwordWaitsForRestart(Service $service): bool
    {
        if (! $this->isMachine($service)) {
            return false;
        }

        $machine = rescue(fn () => $this->machine($service, fresh: true), null, report: false);

        return $machine !== null && $machine->running && ! $machine->agent;
    }

    /** Whether the account's machine is running, or null when its panel has no power control or cannot be asked. */
    public function isRunning(Service $service): ?bool
    {
        if (! $this->onPanel($service)) {
            return null;
        }

        return rescue(function () use ($service) {
            $panel = $this->provisioners->forService($service);

            return $panel instanceof ControlsPower ? $panel->isRunning($service) : null;
        }, null, report: false);
    }

    /**
     * Set the package on the panel, then on the service. The panel is told even when the service already names that
     * package: the stored one can be edited by hand (the service form), so it says nothing about the server.
     */
    public function changePackage(Service $service, string $package): void
    {
        $onPanel = $this->onPanel($service);

        if ($package === $service->package && ! $onPanel) {
            return;
        }

        if (! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            throw new ProvisioningException('Only active or suspended services can change package.');
        }

        if ($onPanel) {
            $this->panel($service, 'account.package_changed', fn (HostingProvisioner $panel) => $panel->changePackage($service, $package));
        }

        $old = $service->package;

        if ($package === $old) {
            ActivityLog::record('service.package_changed', "Package {$package} set on the server", $service);

            return;
        }

        $service->update(['package' => $package]);
        ActivityLog::record('service.package_changed', "Package changed from {$old} to {$package}", $service);
    }

    /** Set the panel's package to the service's own again (Compare with the server, when the two differ). */
    public function applyPackage(Service $service): void
    {
        if (! $this->onPanel($service) || blank($service->package) || ! in_array($service->status, [ServiceStatus::Active, ServiceStatus::Suspended], true)) {
            throw new ProvisioningException('Only an active or suspended hosting account with a package can have it set on the server.');
        }

        $this->panel($service, 'account.package_changed', fn (HostingProvisioner $panel) => $panel->changePackage($service, $service->package));
        ActivityLog::record('service.package_changed', "Package {$service->package} set on the server again", $service);
    }

    private function onPanel(Service $service): bool
    {
        return $service->type->needsServer() && $service->server_id !== null;
    }

    /**
     * @template T
     *
     * @param  Closure(HostingProvisioner): T  $call
     * @param  array<string, mixed>  $properties  kept with the failure, for the module queue
     * @return T
     */
    private function panel(Service $service, string $event, Closure $call, array $properties = []): mixed
    {
        try {
            return $call($this->provisioners->forService($service));
        } catch (ProvisioningException $e) {
            ActivityLog::record('provisioning.failed', "{$event} failed: {$e->getMessage()}", $service, properties: ['event' => $event, ...$properties]);

            throw $e;
        } finally {
            // A power action, suspension or package change changes the machine: read it again next time
            Cache::forget("service-machine:{$service->id}");
            // ... and the account's state on the server
            Cache::forget("service-server-state:{$service->id}");
        }
    }
}
