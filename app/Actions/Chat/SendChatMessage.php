<?php

namespace App\Actions\Chat;

use App\Actions\Photos\StorePhoto;
use App\Events\ChatMessageSent;
use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;

class SendChatMessage
{
    /** Map in de storage van de site waar foto's uit de chat staan. */
    public const PHOTO_DIRECTORY = 'chat-photos';

    public function __construct(private StorePhoto $storePhoto) {}

    /**
     * Plaatst een bericht (tekst, foto of allebei, eventueel als antwoord op een ander bericht) in de groepschat en stuurt het live naar iedereen die de chat open heeft.
     */
    public function __invoke(User $user, ?string $body, ?UploadedFile $photo = null, ?ChatMessage $replyTo = null): ChatMessage
    {
        $body = trim((string) $body);

        $message = ChatMessage::query()->create([
            'user_id' => $user->id,
            'reply_to_id' => $replyTo?->id,
            'body' => $body === '' ? null : $body,
            'image_path' => $photo ? ($this->storePhoto)($photo, self::PHOTO_DIRECTORY) : null,
        ]);

        ChatMessageSent::dispatch($message->id, $user->id);

        return $message;
    }
}
