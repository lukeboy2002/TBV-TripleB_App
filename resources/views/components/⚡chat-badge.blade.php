<?php

use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Rood bolletje op de chatknop: hoeveel berichten je nog niet hebt gezien.
 * Op de chatpagina zelf zie je alles al, dus daar blijft het leeg.
 */
new class extends Component
{
    #[Locked]
    public bool $onChatPage = false;

    /** In een menuregel naast de tekst in plaats van op de hoek van een icoon. */
    #[Locked]
    public bool $inline = false;

    public function mount(): void
    {
        $this->onChatPage = request()->routeIs('chat');
    }

    #[On('echo-private:chat,ChatMessageSent')]
    public function refreshCount(): void
    {
        unset($this->unreadCount);
    }

    #[Computed]
    public function unreadCount(): int
    {
        return $this->onChatPage ? 0 : auth()->user()->unreadChatMessagesCount();
    }
};
?>

<span @class(['pointer-events-none', 'absolute -top-1.5 -right-2.5' => ! $inline])>
    @if ($this->unreadCount > 0)
        <span class="flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[11px] leading-none font-bold text-white ring-2 ring-ink"
              aria-label="{{ $this->unreadCount }} ongelezen berichten">{{ $this->unreadCount > 9 ? '9+' : $this->unreadCount }}</span>
    @endif
</span>
