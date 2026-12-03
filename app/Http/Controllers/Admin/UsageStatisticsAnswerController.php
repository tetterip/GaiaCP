<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\UsageStatistics;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The answer to the usage statistics question in the What's new window (resources/views/filament/whats-new.blade.php),
 * for an install nobody answered for yet. Only a super admin answers (UsageStatistics::asksNow()); it can be changed
 * later under Settings → System → Usage statistics.
 */
class UsageStatisticsAnswerController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless(UsageStatistics::asksNow(), 403);

        $share = $request->boolean('share');
        UsageStatistics::answer($share);

        Notification::make()
            ->success()
            ->title($share ? __('Thank you! Usage statistics are shared once a week.') : __('Usage statistics are not shared.'))
            ->body(__('You can change this under Settings → System → Usage statistics.'))
            ->send();

        return redirect()->back(fallback: filament()->getUrl());
    }
}
