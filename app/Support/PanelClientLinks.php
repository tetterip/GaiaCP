<?php

namespace App\Support;

use App\Actions\UpgradeRequests;
use App\Models\Service;

/**
 * The client area's links that a hosting account's control panel shows the client (LinksClientArea: cPanel), so they
 * reach their payment notices, tickets, profile, a package change and a new domain from inside their panel. Each opens
 * the client area, which asks them to log in first when they are not. Settings → Client area → Hosting → Client area
 * links in the control panel (client_area.panel_links). Labels are in the client's language.
 */
class PanelClientLinks
{
    /** The link keys, in display order (the panel keeps them by these, so they are never renamed). */
    public const KEYS = ['notices', 'tickets', 'profile', 'upgrade', 'domain'];

    public static function enabled(): bool
    {
        return (bool) config('gaiacp.client_area.panel_links');
    }

    /** The group's name in the panel: the company's. */
    public static function group(): string
    {
        return (string) (config('gaiacp.company.name') ?: 'GaiaCP');
    }

    /** @return array<string, array{label: string, url: string}> key => label and URL, only the parts the client area offers */
    public static function for(Service $service): array
    {
        $locale = $service->client?->preferredLocale();
        $label = fn (string $text) => __($text, [], $locale);

        $links = [
            'notices' => ['label' => $label('Payment notices'), 'url' => route('filament.client.resources.payment-notices.index')],
        ];

        if (config('gaiacp.support.client_tickets')) {
            $links['tickets'] = ['label' => $label('Support tickets'), 'url' => route('filament.client.resources.tickets.create')];
        }

        $links['profile'] = ['label' => $label('My profile'), 'url' => route('filament.client.auth.profile')];

        if (UpgradeRequests::products($service)->exists()) {
            $links['upgrade'] = ['label' => $label('Upgrade / downgrade'), 'url' => route('filament.client.resources.services.view', ['record' => $service, 'action' => 'requestUpgrade'])];
        }

        if (config('gaiacp.client_area.orders') && DomainSearch::tlds() !== []) {
            $links['domain'] = ['label' => $label('Register a domain'), 'url' => route('filament.client.pages.domain-search')];
        }

        return $links;
    }
}
