<?php

namespace App\Http\Controllers\Client;

use App\Actions\ServiceLifecycle;
use App\Filament\Client\Actions\HostingSelfService;
use App\Filament\Client\Resources\Services\Pages\ViewService;
use App\Filament\Client\Resources\Services\ServiceResource;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Provisioning\ProvisioningException;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The client area's "Log in to WordPress": a fresh one-time WP Toolkit login on each click, for one of the account's own
 * sites (ServiceLifecycle reads the list again and refuses another's). Only the signed-in client's own services
 * (ServiceResource's scope: another's is a 404).
 */
class WordPressLoginController extends Controller
{
    /** One-click logins one client login may ask for in a minute. */
    public const PER_MINUTE = 10;

    public function __invoke(Request $request, int $service, string $site, ServiceLifecycle $lifecycle): RedirectResponse
    {
        /** @var Service $record */
        $record = ServiceResource::getEloquentQuery()->findOrFail($service);

        abort_unless(HostingSelfService::canUseWordPress($record), 404);

        // Each call makes a session on the server: a few a minute is plenty for a person, and a page that
        // opens this address in a loop (from another site, in the client's browser) stops here
        if (! RateLimiter::attempt('wordpress-login:'.$request->user()?->getAuthIdentifier(), self::PER_MINUTE, fn () => true)) {
            Notification::make()->title(__('Too many logins in a short time. Try again in a minute.'))->warning()->send();

            return redirect(ViewService::getUrl(['record' => $record]));
        }

        try {
            return redirect()->away($lifecycle->wordPressLoginUrl($record, $site, (string) $request->ip()));
        } catch (ProvisioningException) {
            Notification::make()
                ->title(__('We could not open WordPress.'))
                ->body(__('Please try again later, or contact us.'))
                ->danger()
                ->persistent()
                ->send();

            return redirect(ViewService::getUrl(['record' => $record]));
        }
    }
}
