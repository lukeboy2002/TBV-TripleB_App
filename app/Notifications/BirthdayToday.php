<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Melding op je telefoon als iemand jarig is: de jarige krijgt een felicitatie, de anderen horen wie er jarig is.
 */
class BirthdayToday extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public User $birthdayPerson) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $isBirthdayPerson = $notifiable instanceof User && $notifiable->is($this->birthdayPerson);

        return (new WebPushMessage)
            ->title($isBirthdayPerson ? 'Gefeliciteerd, '.$this->birthdayPerson->displayName().'!' : $this->birthdayPerson->displayName().' is vandaag jarig')
            ->body($isBirthdayPerson ? 'Iedereen van TripleB wenst je een fijne verjaardag.' : 'Stuur een felicitatie in de chat.')
            ->icon('/icons/icon-192.png')
            ->badge('/icons/icon-192.png')
            ->tag('tripleb-birthday-'.$this->birthdayPerson->id)
            ->data(['url' => route($isBirthdayPerson ? 'agenda.index' : 'chat')]);
    }
}
