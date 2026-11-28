<?php

namespace App\Provisioning;

use App\Models\Service;

/**
 * A HostingProvisioner whose panel can show links to the client area inside the client's own control panel (cPanel:
 * WHM's integration links): payment notices, tickets, profile, upgrade, a new domain (App\Support\PanelClientLinks).
 */
interface LinksClientArea
{
    /**
     * Put the links in the account's panel, under a group named $group, replacing the ones added before; a link added
     * before whose key is not in $links any more is taken away.
     *
     * @param  array<string, array{label: string, url: string}>  $links  key (letters, digits, _) => translated label and URL, in display order
     */
    public function linkClientArea(Service $service, string $group, array $links): void;
}
