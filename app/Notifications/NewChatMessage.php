<?php

namespace App\Notifications;

use App\Models\ChatMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Melding op je telefoon bij een nieuw chatbericht. Gaat via de wachtrij, zodat versturen niet wacht.
 */
class NewChatMessage extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ChatMessage $message) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->message->user->displayName())
            ->body($this->message->body !== null ? $this->message->excerpt(120) : 'Stuurde een foto')
            ->icon('/icons/icon-192.png')
            ->badge('/icons/icon-192.png')
            ->tag('tripleb-chat')
            ->renotify()
            ->data(['url' => route('chat')]);
    }
}
