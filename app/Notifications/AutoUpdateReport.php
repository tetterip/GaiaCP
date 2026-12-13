<?php

namespace App\Notifications;

use App\Filament\Pages\Updates;
use App\Mail\SecurityNoticeMail;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a super admin how an automatic update went (gaiacp:auto-update), in the look of the admins' other system
 * notices. A failed one says whether the old version was put back (the error says so) and links to Settings → Updates.
 */
class AutoUpdateReport extends Notification
{
    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly ?string $error = null,
        public readonly bool $again = false,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** @param  User  $notifiable */
    public function toMail(object $notifiable): SecurityNoticeMail
    {
        $values = ['from' => $this->from, 'version' => $this->to];

        $mail = (new MailMessage)
            ->subject($this->error === null ? __('GaiaCP was updated to :version', $values) : __('The automatic update to GaiaCP :version failed', $values))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]));

        if ($this->error === null) {
            $mail->line(__('GaiaCP updated itself from :from to :version, as Settings → Updates allows. The database was backed up first.', $values));
        } else {
            $mail->line(__('GaiaCP tried to update itself from :from to :version, but it failed:', $values))
                ->line($this->error)
                ->line($this->again
                    ? __('Nothing was changed. It tries again tomorrow at the same time.')
                    : __('It will not try this version again by itself. Install it with the Update button once the cause is fixed, or skip it.'));
        }

        $mail->action(__('Open Settings → Updates'), Updates::getUrl(panel: 'admin'))->salutation('GaiaCP');

        return (new SecurityNoticeMail($mail, false))->to($notifiable->email);
    }
}
