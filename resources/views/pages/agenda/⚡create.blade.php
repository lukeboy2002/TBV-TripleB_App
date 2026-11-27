<?php

use App\Actions\Agenda\CreateEvent;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

new #[Title('Nieuwe uitnodiging')] class extends Component
{
    #[Validate('required|string|max:255', as: 'titel')]
    public string $title = '';

    #[Validate('required|date|after:now', as: 'datum')]
    public string $date = '';

    #[Validate('nullable|date|after:date', as: 'einddatum')]
    public ?string $endDate = null;

    #[Validate('nullable|string|max:255', as: 'korte omschrijving')]
    public ?string $description = null;

    #[Validate('nullable|string|max:5000', as: 'tekst')]
    public ?string $body = null;

    public function mount(): void
    {
        $this->date = now()->next('Wednesday')->setTime(19, 30)->format('Y-m-d\TH:i');
    }

    public function save(CreateEvent $createEvent): void
    {
        $this->validate();

        $event = $createEvent(auth()->user(), [
            'title' => $this->title,
            'date' => Carbon::parse($this->date),
            'end_date' => $this->endDate ? Carbon::parse($this->endDate) : null,
            'description' => $this->description ?: null,
            'body' => $this->body,
        ]);

        $this->redirectRoute('agenda.show', $event, navigate: true);
    }
};
?>

<main class="px-4">
    <a href="{{ route('agenda.index') }}" wire:navigate class="text-sm font-semibold text-blue">‹ Agenda</a>
    <h1 class="mt-2 mb-4 text-2xl font-black tracking-tight">Nieuwe uitnodiging</h1>

    <form wire:submit="save" class="space-y-4 rounded-3xl border border-slate-700 bg-panel p-5">
        @php($inputClass = 'w-full rounded-2xl border border-slate-700 bg-panel2 px-4 py-3 text-slate-100 placeholder:text-muted focus:border-blue focus:outline-none [color-scheme:dark]')

        <div>
            <label for="title" class="mb-1 block text-sm font-semibold text-slate-300">Titel</label>
            <input wire:model="title" id="title" type="text" placeholder="Biljartavond bij De Klok" required class="{{ $inputClass }}">
            @error('title') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="date" class="mb-1 block text-sm font-semibold text-slate-300">Wanneer</label>
                <input wire:model="date" id="date" type="datetime-local" required class="{{ $inputClass }}">
                @error('date') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="endDate" class="mb-1 block text-sm font-semibold text-slate-300">Tot <span class="font-normal text-muted">(optioneel)</span></label>
                <input wire:model="endDate" id="endDate" type="datetime-local" class="{{ $inputClass }}">
                @error('endDate') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label for="description" class="mb-1 block text-sm font-semibold text-slate-300">Korte omschrijving <span class="font-normal text-muted">(optioneel)</span></label>
            <input wire:model="description" id="description" type="text" placeholder="Bijv. waar we spelen" class="{{ $inputClass }}">
            @error('description') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="body" class="mb-1 block text-sm font-semibold text-slate-300">Bericht <span class="font-normal text-muted">(optioneel)</span></label>
            <textarea wire:model="body" id="body" rows="4" class="{{ $inputClass }}"></textarea>
            @error('body') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
        </div>

        <button type="submit" wire:loading.attr="disabled" class="flex w-full items-center justify-center gap-2 rounded-2xl bg-blue py-4 font-bold shadow-lg shadow-blue/20 hover:bg-sky-400 disabled:opacity-60">
            <span wire:loading.remove wire:target="save">✉️ Versturen naar alle spelers</span>
            <span wire:loading wire:target="save">Versturen…</span>
        </button>
        <p class="text-center text-xs text-muted">Iedereen krijgt een mail. Jij staat zelf meteen op "Ik kom".</p>
    </form>
</main>
