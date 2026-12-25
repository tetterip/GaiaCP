<?php

namespace App\Http\Controllers\Client;

use App\Actions\ClientEmailChange;
use App\Filament\Client\Pages\Auth\EditProfile;
use App\Http\Controllers\Controller;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The link sent to a client's new email address (ClientEmailChange). Behind the login, so a mail scanner that opens
 * links confirms nothing, and only for the login that asked.
 */
class EmailChangeController extends Controller
{
    public function __invoke(Request $request, ClientEmailChange $change): RedirectResponse
    {
        /** @var User $user */
        $user = Filament::auth()->user();
        $email = (string) $request->query('email');

        $changed = $request->hasValidSignature() && (int) $request->query('user') === $user->id && $change->confirm($user, $email, (string) $request->query('v'));

        $changed
            ? Notification::make()->success()->title(__('Your email address changed'))->body(__('You now log in with :email.', ['email' => e($email)]))->send()
            : Notification::make()->danger()->title(__('This link has expired or was already used. Ask for a new one from your profile.'))->persistent()->send();

        return redirect(EditProfile::getUrl(panel: 'client'));
    }
}
