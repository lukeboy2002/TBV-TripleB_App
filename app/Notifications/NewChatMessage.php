<?php

namespace App\Notifications;

use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Melding op je telefoon bij een nieuw chatbericht. Gaat via de wachtrij en wacht even ({@see self::DELAY_SECONDS}):
 * wie de chat open heeft, heeft het bericht dan al gezien en krijgt geen melding.
 */
class NewChatMessage extends Notification implements ShouldQueue
{
    use Queueable;

    public const DELAY_SECONDS = 5;

    public function __construct(public ChatMessage $message)
    {
        $this->delay(now()->addSeconds(self::DELAY_SECONDS));
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        return ! $this->message->fresh()?->isDeleted() && ! $notifiable->hasSeenChatMessage($this->message);
    }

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
            ->title($this->mentions($notifiable) ? $this->message->user->displayName().' noemde je' : $this->message->user->displayName())
            ->body($this->message->image_path !== null && $this->message->body === null ? 'Stuurde een foto' : $this->message->excerpt(120))
            ->icon('/icons/icon-192.png')
            ->badge('/icons/icon-192.png')
            ->tag('tripleb-chat')
            ->renotify()
            ->data(['url' => route('chat')]);
    }

    private function mentions(object $notifiable): bool
    {
        return $notifiable instanceof User && in_array(Str::lower($notifiable->username), $this->message->mentionedUsernames(), true);
    }
}
