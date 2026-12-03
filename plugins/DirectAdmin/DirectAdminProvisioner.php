<?php

namespace Plugins\DirectAdmin;

use App\Models\Server;
use App\Models\Service;
use App\Provisioning\AccountState;
use App\Provisioning\AccountUsage;
use App\Provisioning\HostingProvisioner;
use App\Provisioning\ListsAccounts;
use App\Provisioning\PanelAccount;
use App\Provisioning\ProvisioningException;
use App\Provisioning\ProvisionsResellers;
use App\Provisioning\ReportsLoad;
use App\Provisioning\ServerLoad;
use App\Support\DomainName;

/**
 * DirectAdmin: one DirectAdmin user per hosting service (the service's username), created by the server's login (the
 * admin or a reseller) on one of its user packages, with the service's domain as the user's domain, on the server's
 * "IP for new accounts" or else the login's first IP. The user's password is its DirectAdmin login.
 *
 * A reseller service (`reseller` on) is a DirectAdmin reseller (CMD_API_ACCOUNT_RESELLER) on one of the reseller
 * packages, on the server's shared IP; only the admin login may make one. Its own user is found among the admin's
 * resellers (SHOW_RESELLERS) and is otherwise handled as a user: suspending or deleting a reseller does the same to
 * its users.
 */
class DirectAdminProvisioner implements HostingProvisioner, ListsAccounts, ProvisionsResellers, ReportsLoad
{
    public function __construct(
        private DirectAdminClient $da,
        private Server $server,
    ) {}

    public function testConnection(): string
    {
        // The users the login owns: proves the login and its API access without needing admin rights.
        $users = $this->list($this->da->get('SHOW_USERS'));

        return sprintf('DirectAdmin, %d account(s) owned by %s', count($users), $this->server->username);
    }

    /** CMD_API_LOAD_AVERAGE (one=…&five=…&fifteen=…); it does not give the cores. */
    public function load(): ServerLoad
    {
        $data = $this->da->get('LOAD_AVERAGE', timeout: 10);

        // The 5-minute load, as often as GaiaCP reads it (the 1-minute one jumps with each short burst)
        return new ServerLoad(ServerLoad::number($data['five'] ?? $data['one'] ?? null));
    }

    public function packages(): array
    {
        return $this->list($this->da->get('PACKAGES_USER', timeout: 8));
    }

    /** The admin's reseller packages (PACKAGES_RESELLER). */
    public function resellerPackages(): array
    {
        return $this->list($this->da->get('PACKAGES_RESELLER', timeout: 8));
    }

    /** A reseller package carries the reseller's permissions. */
    public function resellerPrivileges(): array
    {
        return [];
    }

    public function accountState(Service $service): AccountState
    {
        $config = $this->findUser($service);

        return match (true) {
            $config === null => AccountState::Missing,
            strtolower((string) ($config['suspended'] ?? 'no')) === 'yes' => AccountState::Suspended,
            default => AccountState::Active,
        };
    }

    /** The login's users (SHOW_USERS) and, for the admin, its resellers (SHOW_RESELLERS), each with its SHOW_USER_CONFIG. */
    public function accounts(): array
    {
        $resellers = rescue(fn () => $this->list($this->da->get('SHOW_RESELLERS', timeout: 60)), [], report: false);

        return array_map(function (string $username) {
            $config = $this->da->get('SHOW_USER_CONFIG', ['user' => $username]);

            return new PanelAccount(
                username: $username,
                domain: filled($config['domain'] ?? null) ? (string) $config['domain'] : null,
                package: filled($config['package'] ?? null) ? (string) $config['package'] : null,
                suspended: strtolower((string) ($config['suspended'] ?? 'no')) === 'yes',
            );
        }, array_values(array_unique([...$this->list($this->da->get('SHOW_USERS', timeout: 60)), ...$resellers])));
    }

    public function accountDomain(Service $service): ?string
    {
        $config = $this->findUser($service);

        if ($config === null) {
            return null;
        }

        $domain = (string) ($config['domain'] ?? '');

        return $service->domain && $domain === DomainName::toAscii($service->domain) ? $service->domain : ($domain ?: null);
    }

    public function createAccount(Service $service, string $password): void
    {
        if (! $service->domain || ! $service->package || ! $service->username) {
            throw new ProvisioningException('A DirectAdmin account needs a domain, a package and a username.');
        }

        $this->da->post($service->reseller ? 'ACCOUNT_RESELLER' : 'ACCOUNT_USER', [
            'action' => 'create',
            'add' => 'Submit',
            'username' => $this->username($service),
            'email' => $service->client->email,
            'passwd' => $password,
            'passwd2' => $password,
            'domain' => DomainName::toAscii($service->domain),
            'package' => $service->package,
            // A reseller goes on the server's main shared IP, which its users can then share
            'ip' => $service->reseller ? 'shared' : $this->ip(),
            'notify' => 'no', // GaiaCP sends its own welcome email
        ], secrets: [$password], timeout: 180);
    }

    public function suspendAccount(Service $service, string $reason): void
    {
        // DirectAdmin's legacy API takes no reason; it stays in GaiaCP.
        // dosuspend / dounsuspend say what to do; the older `suspend` is read as a toggle (as Blesta's DirectAdmin module).
        $this->da->post('SELECT_USERS', ['dosuspend' => 'Suspend', 'location' => 'CMD_SELECT_USERS', 'select0' => $this->username($service)], timeout: 120);
    }

    public function unsuspendAccount(Service $service): void
    {
        $this->da->post('SELECT_USERS', ['dounsuspend' => 'Unsuspend', 'location' => 'CMD_SELECT_USERS', 'select0' => $this->username($service)], timeout: 120);
    }

    public function terminateAccount(Service $service): void
    {
        $this->da->post('SELECT_USERS', ['confirmed' => 'Confirm', 'delete' => 'yes', 'select0' => $this->username($service)], timeout: 180);
    }

    public function changePackage(Service $service, string $package): void
    {
        $this->da->post($service->reseller ? 'MODIFY_RESELLER' : 'MODIFY_USER', ['action' => 'package', 'user' => $this->username($service), 'package' => $package], timeout: 120);
    }

    /** The DirectAdmin login, also used for FTP and the databases. */
    public function changePassword(Service $service, string $password): void
    {
        $this->da->post('USER_PASSWD', [
            'username' => $this->username($service),
            'passwd' => $password,
            'passwd2' => $password,
            'options' => 'yes',
            'system' => 'yes',
            'ftp' => 'yes',
            'database' => 'yes',
        ], secrets: [$password]);
    }

    /**
     * A one-time sign-in link from DirectAdmin's JSON API (`POST /api/login` with the user's own login, as Blesta's
     * DirectAdmin module does), else the login page: an older DirectAdmin, two-step login or a changed password.
     */
    public function loginUrl(Service $service, string $clientIp): string
    {
        $username = $this->username($service);

        return (filled($service->password) ? $this->da->loginUrl($username, (string) $service->password) : null) ?? $this->panelUrl();
    }

    /** The same for the server's own login, when it is a password (a login key can't sign in). */
    public function adminLoginUrl(string $clientIp): string
    {
        return $this->da->loginUrl((string) $this->server->username, (string) $this->server->api_token) ?? $this->panelUrl();
    }

    /**
     * SHOW_USER_USAGE (used) against SHOW_USER_CONFIG (limits): disk `quota` and `bandwidth` in MB, limits a number
     * or "unlimited"; mail accounts (`nemails`), databases (`mysql`), domains (`vdomains`), parked domains
     * (`domainptr`) and subdomains (`nsubdomains`).
     */
    public function usage(Service $service): AccountUsage
    {
        $config = $this->findUser($service)
            ?? throw new ProvisioningException("There is no DirectAdmin user {$service->username} on {$this->server->name}.");
        $used = $this->da->get('SHOW_USER_USAGE', ['user' => $this->username($service)]);

        $number = fn (mixed $value) => is_numeric($value) ? (int) $value : null;
        $megabytes = fn (mixed $value) => is_numeric($value) ? (int) round((float) $value * 1024 ** 2) : null;

        $counts = [];
        foreach (['email_accounts' => 'nemails', 'databases' => 'mysql', 'sites' => 'vdomains', 'parked_domains' => 'domainptr', 'subdomains' => 'nsubdomains'] as $key => $field) {
            if (array_key_exists($field, $used)) {
                $counts[$key] = [$number($used[$field]), $number($config[$field] ?? null)];
            }
        }

        return new AccountUsage(
            diskUsed: $megabytes($used['quota'] ?? null),
            diskLimit: $megabytes($config['quota'] ?? null) ?: null,
            bandwidthUsed: $megabytes($used['bandwidth'] ?? null),
            bandwidthLimit: $megabytes($config['bandwidth'] ?? null) ?: null,
            counts: $counts,
        );
    }

    /** @return array<string, mixed>|null the user's SHOW_USER_CONFIG, or null when the login owns no such user */
    private function findUser(Service $service): ?array
    {
        $username = $this->username($service);

        if (! in_array($username, $this->list($this->da->get($service->reseller ? 'SHOW_RESELLERS' : 'SHOW_USERS')), true)) {
            return null;
        }

        return $this->da->get('SHOW_USER_CONFIG', ['user' => $username]);
    }

    /** The IP new accounts go on: the server's "IP for new accounts", else the login's first IP. */
    private function ip(): string
    {
        if (filled($this->server->shared_ip)) {
            return $this->server->shared_ip;
        }

        return $this->list($this->da->get('SHOW_RESELLER_IPS'))[0]
            ?? throw new ProvisioningException("No IP address found for {$this->server->username} on {$this->server->name}; set one on the server in GaiaCP.");
    }

    /**
     * A list reply ("list[]=a&list[]=b"), or [] for an empty one.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function list(array $data): array
    {
        return array_values(array_filter(array_map('strval', (array) ($data['list'] ?? [])), fn (string $value) => $value !== ''));
    }

    private function panelUrl(): string
    {
        return sprintf('https://%s:%d/', $this->server->hostname, $this->server->port);
    }

    private function username(Service $service): string
    {
        return $service->username
            ?: throw new ProvisioningException('This service has no DirectAdmin username.');
    }
}
