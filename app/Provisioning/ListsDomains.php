<?php

namespace App\Provisioning;

/**
 * A HostingProvisioner that can list every domain its accounts serve: each account's main domain and the others in it
 * (cPanel addon and parked domains, Plesk additional domains and aliases). Reports → Sales opportunities counts a
 * domain listed here as hosted (App\Support\HostedDomains). Read only.
 */
interface ListsDomains
{
    /**
     * @return list<string> domain names, in any letter case
     *
     * @throws ProvisioningException
     */
    public function domains(): array;
}
