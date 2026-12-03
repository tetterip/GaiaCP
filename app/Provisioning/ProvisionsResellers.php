<?php

namespace App\Provisioning;

/**
 * A HostingProvisioner that can make a service's account a reseller (a hosting service with `reseller` on: the product's
 * "Reseller account"). Its HostingProvisioner methods then act on the reseller: createAccount() makes one, and suspend,
 * unsuspend, terminate (which removes the accounts the reseller made too), package, password, login and usage work on
 * it. A panel without this interface never gets a reseller service: ServiceLifecycle refuses to create one there.
 */
interface ProvisionsResellers
{
    /**
     * What a reseller account is made from, for the package picker: the account's own package on cPanel, the reseller
     * plans on Plesk, the reseller packages on DirectAdmin. Read only and quick, like packages(); throws
     * ProvisioningException when the panel cannot be read.
     *
     * @return list<string>
     */
    public function resellerPackages(): array;

    /**
     * Named lists of a reseller's privileges, where the panel keeps them apart from the package (WHM's ACL lists, the
     * service's `reseller_acl`); [] where the package or plan carries them. Read only and quick.
     *
     * @return list<string>
     */
    public function resellerPrivileges(): array;
}
