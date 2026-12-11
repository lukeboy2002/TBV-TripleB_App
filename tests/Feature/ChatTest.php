<?php

use App\Events\ChatMessageSent;
use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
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
