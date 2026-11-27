<?php

use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Rood bolletje op de Agenda-tab: hoeveel komende uitnodigingen je nog moet beantwoorden.
 */
new class extends Component
{
    #[On('echo-private:agenda,AgendaUpdated')]
    #[On('attendance-updated')]
    public function refreshCount(): void
    {
        unset($this->unansweredCount);
    }

    #[Computed]
    public function unansweredCount(): int
    {
        return auth()->user()->unansweredEventsCount();
    }
};
?>

<span class="pointer-events-none absolute -top-1.5 -right-2.5">
    @if ($this->unansweredCount > 0)
        <span class="flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[11px] leading-none font-bold text-white ring-2 ring-ink"
              aria-label="{{ $this->unansweredCount }} nog te beantwoorden">{{ $this->unansweredCount > 9 ? '9+' : $this->unansweredCount }}</span>
    @endif
</span>
