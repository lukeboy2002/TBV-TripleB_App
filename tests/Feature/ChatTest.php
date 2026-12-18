<?php

use App\Actions\Chat\CreateChatPoll;
use App\Actions\Chat\DeleteChatMessage;
use App\Actions\Chat\EditChatMessage;
use App\Actions\Chat\SendChatMessage;
use App\Actions\Chat\ToggleChatReaction;
use App\Actions\Chat\VoteInChatPoll;
use App\Events\ChatMessageDeleted;
use App\Events\ChatMessageEdited;
use App\Events\ChatMessageSent;
use App\Events\ChatPollVoted;
use App\Events\ChatReactionChanged;
use App\Models\ChatMessage;
use App\Models\ChatPoll;
use App\Models\ChatPollVote;
use App\Models\User;
use App\Notifications\NewChatMessage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('a player can send a message to the group chat', function () {
    Event::fake([ChatMessageSent::class]);
    $player = User::factory()->player()->create();

    Livewire::actingAs($player)->test('pages::chat')
        ->set('body', "  Wie komt er vanavond?\nIk ben er om acht uur.  ")
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('body', '')
        ->assertSee('Wie komt er vanavond?');

    $message = ChatMessage::query()->sole();
    expect($message->user_id)->toBe($player->id)
        ->and($message->body)->toBe("Wie komt er vanavond?\nIk ben er om acht uur.");

    Event::assertDispatched(ChatMessageSent::class, fn (ChatMessageSent $event) => $event->messageId === $message->id);
});

test('an empty or too long message is not sent', function (string $body) {
    Event::fake([ChatMessageSent::class]);

    Livewire::actingAs(User::factory()->player()->create())->test('pages::chat')
        ->set('body', $body)
        ->call('send')
        ->assertHasErrors('body');

    expect(ChatMessage::query()->count())->toBe(0);
    Event::assertNotDispatched(ChatMessageSent::class);
})->with([
    'empty' => ['   '],
    'too long' => [str_repeat('a', 1001)],
]);

test('the chat shows messages from everyone with the sender name', function () {
    $player = User::factory()->player()->create();
    $friend = User::factory()->player()->create(['username' => 'albert']);
    ChatMessage::factory()->for($friend)->create(['body' => 'Ik neem de keu mee']);

    $this->actingAs($player)->get(route('chat'))
        ->assertOk()
        ->assertSee('Albert')
        ->assertSee('Ik neem de keu mee');
});

test('the chat button counts messages from others that you have not seen yet', function () {
    $player = User::factory()->player()->create();
    $friend = User::factory()->player()->create();
    ChatMessage::factory()->for($friend)->count(2)->create();
    ChatMessage::factory()->for($player)->create();

    $badge = Livewire::actingAs($player)->test('chat-badge')->assertSeeText('2');

    ChatMessage::factory()->for($friend)->create();
    $badge->dispatch('echo-private:chat,ChatMessageSent')->assertSeeText('3');
});

test('opening the chat marks everything as read', function () {
    $player = User::factory()->player()->create();
    $friend = User::factory()->player()->create();
    ChatMessage::factory()->for($friend)->count(3)->create();

    Livewire::actingAs($player)->test('pages::chat');

    expect($player->fresh()->unreadChatMessagesCount())->toBe(0);
    Livewire::actingAs($player->fresh())->test('chat-badge')->assertDontSeeText('3');

    ChatMessage::factory()->for($friend)->create();
    expect($player->fresh()->unreadChatMessagesCount())->toBe(1);
});

test('a message that arrives while the chat is open is marked as read', function () {
    Event::fake([ChatMessageSent::class]);
    $player = User::factory()->player()->create();
    $friend = User::factory()->player()->create();
    $chat = Livewire::actingAs($player)->test('pages::chat');

    ChatMessage::factory()->for($friend)->create();
    $chat->dispatch('echo-private:chat,ChatMessageSent');

    expect($player->fresh()->unreadChatMessagesCount())->toBe(0);
});

test('a player can send a photo, with or without text', function (string $body) {
    Storage::fake('tripleb');
    Event::fake([ChatMessageSent::class]);
    $player = User::factory()->player()->create();

    Livewire::actingAs($player)->test('pages::chat')
        ->set('photo', UploadedFile::fake()->image('biljart.jpg', 3000, 2000))
        ->set('body', $body)
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('photo', null)
        ->assertSee('Foto van '.$player->displayName());

    $message = ChatMessage::query()->sole();
    expect($message->image_path)->toStartWith('chat-photos/')
        ->and($message->body)->toBe($body === '' ? null : $body);
    Storage::disk('tripleb')->assertExists($message->image_path);
    expect(getimagesizefromstring(Storage::disk('tripleb')->get($message->image_path))[0])->toBe(1600);
})->with([
    'photo only' => [''],
    'photo with text' => ['Kijk deze stoot'],
]);

test('a file that is not a photo is refused', function () {
    Storage::fake('tripleb');

    Livewire::actingAs(User::factory()->player()->create())->test('pages::chat')
        ->set('photo', UploadedFile::fake()->create('notities.pdf', 100, 'application/pdf'))
        ->call('send')
        ->assertHasErrors('photo');

    expect(ChatMessage::query()->count())->toBe(0);
});

test('a chosen photo is shown as a preview before sending', function (string $file, string $expected) {
    Livewire::actingAs(User::factory()->player()->create())->test('pages::chat')
        ->set('photo', UploadedFile::fake()->image($file))
        ->assertSee($expected);
})->with([
    'jpg' => ['stoot.jpg', 'Gekozen foto'],
    'avif' => ['stoot.avif', 'Gekozen foto'],
    'heic' => ['stoot.heic', 'stoot.heic'],
]);

test('a player can react to a message with an emoji, change it and take it back', function () {
    Event::fake([ChatReactionChanged::class]);
    $player = User::factory()->player()->create();
    $message = ChatMessage::factory()->for(User::factory()->player()->create())->create();
    $chat = Livewire::actingAs($player)->test('pages::chat');

    $chat->call('react', $message->id, '👍')->assertSee('👍');
    expect($message->reactions()->sole()->only('user_id', 'emoji'))->toBe(['user_id' => $player->id, 'emoji' => '👍']);

    $chat->call('react', $message->id, '😂');
    expect($message->reactions()->sole()->emoji)->toBe('😂');

    $chat->call('react', $message->id, '😂');
    expect($message->reactions()->count())->toBe(0);

    Event::assertDispatchedTimes(ChatReactionChanged::class, 3);
});

test('reactions of several people are counted per emoji', function () {
    $message = ChatMessage::factory()->create();
    $albert = User::factory()->player()->create(['username' => 'albert']);
    $guus = User::factory()->player()->create(['username' => 'guus']);
    app(ToggleChatReaction::class)($albert, $message, '❤️');
    app(ToggleChatReaction::class)($guus, $message, '❤️');

    Livewire::actingAs($albert)->test('pages::chat')
        ->assertSeeHtml('title="Albert, Guus"');
});

test('only the offered emojis can be used', function () {
    Event::fake([ChatReactionChanged::class]);
    $message = ChatMessage::factory()->create();

    Livewire::actingAs(User::factory()->player()->create())->test('pages::chat')
        ->call('react', $message->id, '💩')
        ->assertHasErrors('emoji');

    expect($message->reactions()->count())->toBe(0);
});

test('a player can reply to a message, which shows the quote above it', function () {
    Event::fake([ChatMessageSent::class]);
    $player = User::factory()->player()->create();
    $original = ChatMessage::factory()->for(User::factory()->player()->create(['username' => 'albert']))->create(['body' => 'Wie komt er vanavond?']);

    Livewire::actingAs($player)->test('pages::chat')
        ->call('replyTo', $original->id)
        ->assertSee('Antwoord aan Albert')
        ->set('body', 'Ik kom!')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('replyToId', null)
        ->assertDontSee('Antwoord aan Albert');

    $reply = ChatMessage::query()->latest('id')->first();
    expect($reply->reply_to_id)->toBe($original->id);
});

test('a reply can be cancelled before sending', function () {
    Event::fake([ChatMessageSent::class]);
    $original = ChatMessage::factory()->create();

    Livewire::actingAs(User::factory()->player()->create())->test('pages::chat')
        ->call('replyTo', $original->id)
        ->call('cancelReply')
        ->set('body', 'Los bericht')
        ->call('send');

    expect(ChatMessage::query()->latest('id')->first()->reply_to_id)->toBeNull();
});

test('a quote of a photo without text says photo', function () {
    $original = ChatMessage::factory()->create(['body' => null, 'image_path' => 'chat-photos/x.jpg']);

    expect($original->excerpt())->toBe('Foto');
});

test('you cannot reply to your own message', function () {
    $player = User::factory()->player()->create();
    $own = ChatMessage::factory()->for($player)->create();

    Livewire::actingAs($player)->test('pages::chat')
        ->call('replyTo', $own->id)
        ->assertSet('replyToId', null)
        ->assertDontSeeHtml('wire:click="replyTo('.$own->id.')"');
});

test('the writer can delete a message, which then shows that it was deleted', function () {
    Storage::fake('tripleb');
    Event::fake([ChatMessageDeleted::class]);
    $player = User::factory()->player()->create();
    $friend = User::factory()->player()->create();
    Storage::disk('tripleb')->put('chat-photos/stoot.jpg', 'foto');
    $message = ChatMessage::factory()->for($player)->create(['body' => 'Oeps, verkeerde groep', 'image_path' => 'chat-photos/stoot.jpg']);
    app(ToggleChatReaction::class)($friend, $message, '😂');

    Livewire::actingAs($player)->test('pages::chat')
        ->call('deleteMessage', $message->id)
        ->assertSee('Je hebt dit bericht verwijderd')
        ->assertDontSee('Oeps, verkeerde groep');

    $message->refresh();
    expect($message->isDeleted())->toBeTrue()
        ->and($message->body)->toBeNull()
        ->and($message->image_path)->toBeNull()
        ->and($message->reactions()->count())->toBe(0);
    Storage::disk('tripleb')->assertMissing('chat-photos/stoot.jpg');
    Event::assertDispatched(ChatMessageDeleted::class, fn (ChatMessageDeleted $event) => $event->messageId === $message->id);

    Livewire::actingAs($friend)->test('pages::chat')->assertSee('Dit bericht is verwijderd');
});

test('you cannot delete someone else\'s message', function () {
    $message = ChatMessage::factory()->create(['body' => 'Van een ander']);

    Livewire::actingAs(User::factory()->player()->create())->test('pages::chat')
        ->call('deleteMessage', $message->id)
        ->assertForbidden();

    expect($message->fresh()->isDeleted())->toBeFalse();
});

test('a quote of a deleted message says so, and deleted messages are not counted as unread', function () {
    $player = User::factory()->player()->create();
    $deleted = ChatMessage::factory()->for(User::factory()->player()->create())->create(['body' => null, 'deleted_at' => now()]);

    expect($deleted->excerpt())->toBe('Dit bericht is verwijderd')
        ->and($player->unreadChatMessagesCount())->toBe(0);
});

test('a message that someone replied to can no longer be deleted', function () {
    $player = User::factory()->player()->create();
    $message = ChatMessage::factory()->for($player)->create(['body' => 'Wie komt er?']);
    ChatMessage::factory()->for(User::factory()->player()->create())->create(['reply_to_id' => $message->id]);

    Livewire::actingAs($player)->test('pages::chat')
        ->assertDontSeeHtml('deleting = '.$message->id)
        ->call('deleteMessage', $message->id)
        ->assertHasErrors('message');

    expect($message->fresh()->isDeleted())->toBeFalse();
});

test('a message can be deleted again when the only reply to it was deleted', function () {
    $player = User::factory()->player()->create();
    $friend = User::factory()->player()->create();
    $message = ChatMessage::factory()->for($player)->create();
    $reply = ChatMessage::factory()->for($friend)->create(['reply_to_id' => $message->id]);
    app(DeleteChatMessage::class)($friend, $reply);

    Livewire::actingAs($player)->test('pages::chat')
        ->assertSeeHtml('deleting = '.$message->id);
});

test('a player can star a message for themselves and take the star away again', function () {
    $player = User::factory()->player()->create();
    $friend = User::factory()->player()->create();
    $message = ChatMessage::factory()->for($friend)->create();
    $chat = Livewire::actingAs($player)->test('pages::chat');

    $chat->call('toggleStar', $message->id)->assertSeeHtml('aria-label="Met ster"');
    expect($message->starredBy()->pluck('users.id')->all())->toBe([$player->id]);

    $chat->call('toggleStar', $message->id)->assertDontSeeHtml('aria-label="Met ster"');
    expect($message->starredBy()->count())->toBe(0);
});

test('a star is only visible to the person who gave it', function () {
    $player = User::factory()->player()->create();
    $friend = User::factory()->player()->create();
    $message = ChatMessage::factory()->for($friend)->create();
    $message->starredBy()->attach($player->id);

    Livewire::actingAs($friend)->test('pages::chat')->assertDontSeeHtml('aria-label="Met ster"');
});

test('the chat can show only starred messages or only photos', function () {
    $player = User::factory()->player()->create();
    $friend = User::factory()->player()->create();
    $starred = ChatMessage::factory()->for($friend)->create(['body' => 'Bewaren: zaal open om 19:00']);
    $starred->starredBy()->attach($player->id);
    ChatMessage::factory()->for($friend)->create(['body' => 'Fotootje', 'image_path' => 'chat-photos/stoot.jpg']);
    ChatMessage::factory()->for($friend)->create(['body' => 'Gewoon een bericht']);

    $chat = Livewire::actingAs($player)->test('pages::chat')
        ->assertSee(['Bewaren', 'Fotootje', 'Gewoon een bericht']);

    $chat->call('showFilter', 'starred')
        ->assertSee('Bewaren')->assertDontSee('Fotootje')->assertDontSee('Gewoon een bericht');

    $chat->call('showFilter', 'photos')
        ->assertSee('Fotootje')->assertDontSee('Bewaren')->assertDontSee('Gewoon een bericht');

    $chat->call('showFilter', 'all')
        ->assertSee(['Bewaren', 'Fotootje', 'Gewoon een bericht']);
});

test('a new message notifies the other players with notifications on, but not the writer', function () {
    Notification::fake();
    $writer = User::factory()->player()->create(['username' => 'albert']);
    $friend = User::factory()->player()->create();
    $withoutNotifications = User::factory()->player()->create();
    foreach ([$writer, $friend] as $index => $user) {
        $user->updatePushSubscription("https://push.example.com/{$index}", 'sleutel', 'geheim', 'aes128gcm');
    }

    $message = app(SendChatMessage::class)($writer, 'Vanavond om acht uur?');

    Notification::assertSentTo($friend, NewChatMessage::class, function (NewChatMessage $notification) use ($friend, $message): bool {
        $push = $notification->toWebPush($friend, $notification)->toArray();

        return $notification->message->is($message)
            && $push['title'] === 'Albert'
            && $push['body'] === 'Vanavond om acht uur?'
            && $push['data']['url'] === route('chat');
    });
    Notification::assertNotSentTo([$writer, $withoutNotifications], NewChatMessage::class);
});

test('no notification for someone who already saw the message in the open chat, or when it was deleted', function () {
    $writer = User::factory()->player()->create();
    $reader = User::factory()->player()->create();
    $message = ChatMessage::factory()->for($writer)->create();
    $notification = new NewChatMessage($message);

    expect($notification->shouldSend($reader, 'webpush'))->toBeTrue();

    $reader->markChatAsRead();
    expect($notification->shouldSend($reader->fresh(), 'webpush'))->toBeFalse();

    $deleted = ChatMessage::factory()->for($writer)->create(['body' => null, 'deleted_at' => now()]);
    expect((new NewChatMessage($deleted))->shouldSend(User::factory()->player()->create(), 'webpush'))->toBeFalse();
});

test('older messages can be loaded when there are more than fit at once', function () {
    $player = User::factory()->player()->create();
    ChatMessage::factory()->create(['body' => 'Het allereerste bericht']);
    ChatMessage::factory()->count(100)->create(['body' => 'Later bericht']);

    $chat = Livewire::actingAs($player)->test('pages::chat')
        ->assertSee('Eerdere berichten laden')
        ->assertDontSee('Het allereerste bericht');

    $chat->call('loadOlderMessages')
        ->assertSee('Het allereerste bericht')
        ->assertDontSee('Eerdere berichten laden');
});

test('there is no button for older messages when everything is shown', function () {
    ChatMessage::factory()->count(3)->create();

    Livewire::actingAs(User::factory()->player()->create())->test('pages::chat')
        ->assertDontSee('Eerdere berichten laden');
});

test('the writer can edit the text of a message, which then shows it was edited', function () {
    Event::fake([ChatMessageEdited::class]);
    $player = User::factory()->player()->create();
    $message = ChatMessage::factory()->for($player)->create(['body' => 'Vanavond om zeven uur']);

    Livewire::actingAs($player)->test('pages::chat')
        ->call('startEditing', $message->id)
        ->assertSet('body', 'Vanavond om zeven uur')
        ->assertSee('Bericht bewerken')
        ->set('body', 'Vanavond om acht uur')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('editingId', null)
        ->assertSee('Vanavond om acht uur')
        ->assertSee('bewerkt');

    expect(ChatMessage::query()->count())->toBe(1)
        ->and($message->fresh()->edited_at)->not->toBeNull();
    Event::assertDispatched(ChatMessageEdited::class, fn (ChatMessageEdited $event) => $event->messageId === $message->id);
});

test('you cannot edit someone else\'s message', function () {
    $message = ChatMessage::factory()->create(['body' => 'Van een ander']);

    expect(fn () => app(EditChatMessage::class)(User::factory()->player()->create(), $message, 'Gehackt'))
        ->toThrow(AuthorizationException::class);
    expect($message->fresh()->body)->toBe('Van een ander');
});

test('after 15 minutes a message can no longer be edited or deleted', function () {
    $player = User::factory()->player()->create();
    $message = ChatMessage::factory()->for($player)->create(['body' => 'Oud bericht', 'created_at' => now()->subMinutes(16)]);

    Livewire::actingAs($player)->test('pages::chat')
        ->assertDontSeeHtml('startEditing('.$message->id.')')
        ->assertDontSeeHtml('deleting = '.$message->id)
        ->call('deleteMessage', $message->id)
        ->assertHasErrors('message');

    expect(fn () => app(EditChatMessage::class)($player, $message, 'Nieuw'))->toThrow(ValidationException::class);
    expect($message->fresh())
        ->body->toBe('Oud bericht')
        ->isDeleted()->toBeFalse();
});

test('a mention of a player is highlighted, and stays escaped', function () {
    $player = User::factory()->player()->create(['username' => 'antoine']);
    User::factory()->player()->create(['username' => 'albert']);
    ChatMessage::factory()->for($player)->create(['body' => 'Hoi @albert en @onbekend <b>vet</b>']);

    Livewire::actingAs($player)->test('pages::chat')
        ->assertSeeHtml('<span class="font-bold">@Albert</span>')
        ->assertSeeHtml('@onbekend &lt;b&gt;vet&lt;/b&gt;');
});

test('the mentions in a message are found by username', function () {
    $message = ChatMessage::factory()->make(['body' => '@Albert kom je? Mail naar jan@example.com, @guus ook. @albert']);

    expect($message->mentionedUsernames())->toBe(['albert', 'guus']);
});

test('someone who is mentioned gets a notification saying so', function () {
    Notification::fake();
    $writer = User::factory()->player()->create(['username' => 'albert']);
    $mentioned = User::factory()->player()->create(['username' => 'guus']);
    $other = User::factory()->player()->create();
    foreach ([$mentioned, $other] as $index => $user) {
        $user->updatePushSubscription("https://push.example.com/{$index}", 'sleutel', 'geheim', 'aes128gcm');
    }

    app(SendChatMessage::class)($writer, '@guus neem jij de keu mee?');

    Notification::assertSentTo($mentioned, NewChatMessage::class, fn (NewChatMessage $notification): bool => $notification->toWebPush($mentioned, $notification)->toArray()['title'] === 'Albert noemde je');
    Notification::assertSentTo($other, NewChatMessage::class, fn (NewChatMessage $notification): bool => $notification->toWebPush($other, $notification)->toArray()['title'] === 'Albert');
});

test('with chat notifications off you only get one when someone mentions you', function () {
    Notification::fake();
    $writer = User::factory()->player()->create(['username' => 'albert']);
    $guus = User::factory()->player()->create(['username' => 'guus', 'push_preferences' => ['chat' => false, 'mentions' => true, 'birthdays' => true]]);
    $guus->updatePushSubscription('https://push.example.com/1', 'sleutel', 'geheim', 'aes128gcm');

    app(SendChatMessage::class)($writer, 'Gewoon een bericht');
    Notification::assertNotSentTo($guus, NewChatMessage::class);

    app(SendChatMessage::class)($writer, '@guus kom je ook?');
    Notification::assertSentToTimes($guus, NewChatMessage::class, 1);
});

test('a player can place a poll in the chat', function () {
    Event::fake([ChatMessageSent::class]);
    $player = User::factory()->player()->create();

    Livewire::actingAs($player)->test('pages::chat')
        ->call('openPollForm')
        ->assertSee('Poll maken')
        ->set('pollQuestion', 'Welke avond spelen we?')
        ->call('addPollOption')
        ->set('pollOptions', ['Dinsdag', ' Donderdag ', ''])
        ->call('createPoll')
        ->assertHasNoErrors()
        ->assertSet('creatingPoll', false)
        ->assertSee('Welke avond spelen we?')
        ->assertSeeInOrder(['Dinsdag', 'Donderdag'])
        ->assertSee('Kies er een');

    $poll = ChatPoll::query()->sole();
    expect($poll->options->pluck('label')->all())->toBe(['Dinsdag', 'Donderdag'])
        ->and($poll->message->user_id)->toBe($player->id)
        ->and($poll->message->excerpt())->toBe('Poll: Welke avond spelen we?');
    Event::assertDispatched(ChatMessageSent::class);
});

test('a poll needs a question and at least two different options', function () {
    $chat = Livewire::actingAs(User::factory()->player()->create())->test('pages::chat')->call('openPollForm');

    $chat->set('pollOptions', ['Ja', 'Nee'])->call('createPoll')->assertHasErrors('pollQuestion');
    $chat->set('pollQuestion', 'Kom je?')->set('pollOptions', ['Ja', ''])->call('createPoll')->assertHasErrors('pollOptions');
    $chat->set('pollOptions', ['Ja', 'ja'])->call('createPoll')->assertHasErrors('pollOptions');

    expect(ChatPoll::query()->count())->toBe(0);
});

test('voting in a poll with one choice replaces your vote, and voting again removes it', function () {
    Event::fake([ChatPollVoted::class]);
    $player = User::factory()->player()->create();
    $friend = User::factory()->player()->create();
    $message = app(CreateChatPoll::class)($friend, 'Welke avond?', ['Dinsdag', 'Donderdag']);
    [$tuesday, $thursday] = $message->poll->options->all();
    $chat = Livewire::actingAs($player)->test('pages::chat');

    $chat->call('vote', $tuesday->id)->assertSee('1 persoon heeft gestemd');
    $chat->call('vote', $thursday->id);
    expect(ChatPollVote::query()->pluck('chat_poll_option_id')->all())->toBe([$thursday->id]);

    $chat->call('vote', $thursday->id)->assertSee('0 mensen hebben gestemd');
    expect(ChatPollVote::query()->count())->toBe(0);
    Event::assertDispatchedTimes(ChatPollVoted::class, 3);
});

test('in a poll with multiple choices you can vote for more than one option', function () {
    $player = User::factory()->player()->create();
    $message = app(CreateChatPoll::class)($player, 'Wat eten we?', ['Pizza', 'Friet', 'Sate'], allowsMultiple: true);
    [$pizza, $fries] = $message->poll->options->all();

    app(VoteInChatPoll::class)($player, $pizza);
    app(VoteInChatPoll::class)($player, $fries);

    expect(ChatPollVote::query()->count())->toBe(2)
        ->and($message->poll->fresh()->load('options.votes')->voterCount())->toBe(1);
});

test('the votes of a poll can be viewed per option', function () {
    $player = User::factory()->player()->create(['username' => 'guus']);
    $message = app(CreateChatPoll::class)($player, 'Welke avond?', ['Dinsdag', 'Donderdag']);
    app(VoteInChatPoll::class)($player, $message->poll->options->first());

    Livewire::actingAs($player)->test('pages::chat')
        ->assertSee('Bekijk stemmen')
        ->assertSeeInOrder(['Dinsdag', 'Guus', 'Donderdag', 'Nog niemand']);
});
