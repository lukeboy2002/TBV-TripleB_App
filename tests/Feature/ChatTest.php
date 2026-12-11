<?php

use App\Events\ChatMessageSent;
use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Support\Facades\Event;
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
        ->assertSee('albert')
        ->assertSee('Ik neem de keu mee');
});
