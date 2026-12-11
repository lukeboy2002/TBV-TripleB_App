<?php

use App\Actions\Chat\SendChatMessage;
use App\Models\ChatMessage;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

new #[Title('Chat')] class extends Component
{
    /** Hoeveel berichten de chat laat zien. */
    public const MESSAGE_LIMIT = 100;

    /** De tijdzone waarin de tijden van berichten getoond worden. */
    public const DISPLAY_TIMEZONE = 'Europe/Amsterdam';

    #[Validate('required|string|max:1000', as: 'bericht')]
    public string $body = '';

    public function mount(): void
    {
        auth()->user()->markChatAsRead();
    }

    #[On('echo-private:chat,ChatMessageSent')]
    public function refreshMessages(): void
    {
        unset($this->messages);
        auth()->user()->markChatAsRead();
        $this->dispatch('chat-updated');
    }

    /**
     * De laatste berichten, oudste bovenaan.
     *
     * @return Collection<int, ChatMessage>
     */
    #[Computed]
    public function messages(): Collection
    {
        return ChatMessage::query()
            ->with('user.profile')
            ->latest('id')
            ->limit(self::MESSAGE_LIMIT)
            ->get()
            ->reverse()
            ->values();
    }

    public function send(SendChatMessage $sendChatMessage): void
    {
        $this->body = trim($this->body);
        $this->validate();

        $sendChatMessage(auth()->user(), $this->body);

        $this->reset('body');
        $this->refreshMessages();
    }

    public function dayLabel(ChatMessage $message): string
    {
        $date = $message->created_at->setTimezone(self::DISPLAY_TIMEZONE);
        $today = now(self::DISPLAY_TIMEZONE);

        return match (true) {
            $date->isSameDay($today) => 'Vandaag',
            $date->isSameDay($today->copy()->subDay()) => 'Gisteren',
            default => $date->translatedFormat('l j F Y'),
        };
    }
};
?>

<main class="px-4 pb-24"
      x-data="{ toBottom() { $nextTick(() => window.scrollTo({ top: document.body.scrollHeight })) } }"
      x-init="toBottom()"
      x-on:chat-updated.window="toBottom()">
    <h1 class="mb-4 text-2xl font-extrabold">Chat</h1>

    @php($previous = null)
    <div class="space-y-1">
        @forelse ($this->messages as $message)
            @php($isMine = $message->user_id === auth()->id())
            @php($day = $this->dayLabel($message))
            @php($newDay = $previous === null || $this->dayLabel($previous) !== $day)
            @php($startsRun = $newDay || $previous->user_id !== $message->user_id)

            <div wire:key="message-{{ $message->id }}">
                @if ($newDay)
                    <div class="my-4 text-center">
                        <span class="rounded-full bg-panel2 px-3 py-1 text-xs font-semibold text-muted">{{ $day }}</span>
                    </div>
                @endif

                <div @class(['flex items-end gap-2', 'justify-end' => $isMine, 'mt-3' => $startsRun && ! $newDay])>
                    @unless ($isMine)
                        @if ($startsRun)
                            <x-avatar :user="$message->user" size="h-8 w-8"/>
                        @else
                            <span class="w-8 shrink-0"></span>
                        @endif
                    @endunless

                    <div @class([
                        'max-w-[78%] rounded-2xl px-3 py-2',
                        'rounded-br-md bg-blue text-white' => $isMine,
                        'rounded-bl-md bg-panel text-slate-100' => ! $isMine,
                    ])>
                        @if ($startsRun && ! $isMine)
                            <div class="text-xs font-bold text-blue">{{ $message->user->username }}</div>
                        @endif
                        <p class="break-words whitespace-pre-line">{{ $message->body }}</p>
                        <div @class(['mt-0.5 text-right text-[11px]', 'text-white/70' => $isMine, 'text-muted' => ! $isMine])>
                            {{ $message->created_at->setTimezone(self::DISPLAY_TIMEZONE)->format('H:i') }}
                        </div>
                    </div>
                </div>
            </div>

            @php($previous = $message)
        @empty
            <p class="rounded-2xl bg-panel p-5 text-center text-muted">Nog geen berichten. Zeg als eerste iets!</p>
        @endforelse
    </div>

    <form wire:submit="send"
          class="fixed bottom-[max(6.5rem,calc(5rem+env(safe-area-inset-bottom)))] left-1/2 z-10 flex w-full max-w-md -translate-x-1/2 items-end gap-2 border-t border-slate-700 bg-ink px-4 py-3">
        <label for="chat-body" class="sr-only">Bericht</label>
        <textarea id="chat-body" wire:model="body" rows="1" maxlength="1000" placeholder="Typ een bericht"
                  x-on:keydown.enter="if (! $event.shiftKey && window.matchMedia('(pointer: fine)').matches) { $event.preventDefault(); $wire.send() }"
                  class="max-h-32 min-h-11 flex-1 resize-none rounded-2xl border border-slate-700 bg-panel px-4 py-2.5 text-slate-100 placeholder:text-muted focus:border-blue focus:outline-none"></textarea>
        <button type="submit" aria-label="Versturen" wire:loading.attr="disabled"
                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-blue text-white active:scale-95 disabled:opacity-60">
            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="currentColor"><path d="M3 20.5 21 12 3 3.5 3 10l12 2-12 2z"/></svg>
        </button>
    </form>
    @error('body')
        <p class="fixed bottom-[max(11.5rem,calc(10rem+env(safe-area-inset-bottom)))] left-1/2 z-10 -translate-x-1/2 rounded-xl bg-red-600 px-3 py-1 text-sm">{{ $message }}</p>
    @enderror
</main>
