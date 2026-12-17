<?php

use App\Enums\AttendanceStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Agenda')] class extends Component
{
    #[On('echo-private:agenda,AgendaUpdated')]
    public function refreshAgenda(): void
    {
        unset($this->events, $this->playerIds, $this->items);
    }

    /**
     * @return Collection<int, Event>
     */
    #[Computed]
    public function events(): Collection
    {
        return Event::query()
            ->upcoming()
            ->with('attendances:id,event_id,user_id,status')
            ->get();
    }

    /** Verjaardagen tot zoveel dagen vooruit staan tussen de agenda-items. */
    public const BIRTHDAY_DAYS_AHEAD = 90;

    /**
     * Agenda-items en verjaardagen samen, op datum. Een verjaardag staat vóór een item op dezelfde dag.
     *
     * @return Collection<int, array{date: Carbon, event: Event|null, user: User|null}>
     */
    #[Computed]
    public function items(): Collection
    {
        $until = now()->startOfDay()->addDays(self::BIRTHDAY_DAYS_AHEAD);

        $birthdays = User::query()->appUsers()->with('profile')->get()
            ->map(fn (User $user): array => ['date' => $user->profile?->nextBirthday(), 'event' => null, 'user' => $user])
            ->filter(fn (array $item): bool => $item['date'] !== null && $item['date']->lessThanOrEqualTo($until));

        $events = $this->events->map(fn (Event $event): array => ['date' => $event->date, 'event' => $event, 'user' => null]);

        return $birthdays->concat($events)
            ->sortBy([fn (array $a, array $b): int => $a['date'] <=> $b['date']])
            ->values();
    }

    /**
     * @return Collection<int, int>
     */
    #[Computed]
    public function playerIds(): Collection
    {
        return User::query()->players()->pluck('id');
    }

    /**
     * Aantallen per antwoord, plus spelers die nog niet gereageerd hebben.
     *
     * @return array{attending: int, maybe: int, not_attending: int, not_responded: int}
     */
    public function countsFor(Event $event): array
    {
        $respondedIds = $event->attendances->pluck('user_id');

        return [
            'attending' => $event->attendances->where('status', AttendanceStatus::Attending)->count(),
            'maybe' => $event->attendances->where('status', AttendanceStatus::Maybe)->count(),
            'not_attending' => $event->attendances->where('status', AttendanceStatus::NotAttending)->count(),
            'not_responded' => $this->playerIds->diff($respondedIds)->count(),
        ];
    }
};
?>

<main class="px-4">
    <div class="mb-4 flex items-center justify-between">
        <h1 class="text-2xl font-black tracking-tight">Agenda</h1>
        <a href="{{ route('agenda.create') }}" wire:navigate class="rounded-2xl bg-blue px-4 py-2.5 text-sm font-bold shadow-lg shadow-blue/20 hover:bg-sky-400">+ Uitnodiging</a>
    </div>

    <div class="space-y-3">
        @forelse ($this->items as $item)
            @if ($item['user'])
                @php($birthdayUser = $item['user'])
                <a href="{{ route('players.show', $birthdayUser) }}" wire:navigate wire:key="birthday-{{ $birthdayUser->id }}"
                   class="flex items-center gap-4 rounded-3xl border border-amber-400/30 bg-amber-400/5 p-4 hover:border-amber-400/60">
                    <div class="flex h-16 w-14 shrink-0 flex-col items-center justify-center rounded-2xl bg-amber-400/15 text-amber-200">
                        <span class="text-xs font-semibold uppercase">{{ $item['date']->translatedFormat('M') }}</span>
                        <span class="text-2xl font-black tabular-nums">{{ $item['date']->format('j') }}</span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-lg font-bold">{{ $birthdayUser->is(auth()->user()) ? 'Je bent jarig' : $birthdayUser->displayName().' is jarig' }}</p>
                        <p @class(['text-sm', 'font-bold text-amber-300' => $item['date']->isToday(), 'text-muted' => ! $item['date']->isToday()])>
                            {{ $item['date']->isToday() ? 'Vandaag! Gefeliciteerd' : ucfirst($item['date']->translatedFormat('l')) }}
                        </p>
                    </div>
                    <svg class="h-8 w-8 shrink-0 text-amber-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M4 21h16M5 21v-7a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v7" stroke-linejoin="round"/>
                        <path d="M5 16c1.5 1 3 1 4.5 0s3-1 4.5 0 3 1 4.5 0M12 12V8" stroke-linecap="round"/>
                        <path d="M12 3.5c.8 1 1.2 1.8 1.2 2.5a1.2 1.2 0 0 1-2.4 0c0-.7.4-1.5 1.2-2.5Z" fill="currentColor"/>
                    </svg>
                </a>
                @continue
            @endif
            @php($event = $item['event'])
            @php($myStatus = $event->attendances->firstWhere('user_id', auth()->id())?->status)
            @php($counts = $this->countsFor($event))
            <a href="{{ route('agenda.show', $event) }}" wire:navigate wire:key="event-{{ $event->id }}"
               class="flex gap-4 rounded-3xl border border-slate-700 bg-panel/90 p-4 hover:border-slate-500">
                <div class="flex h-16 w-14 shrink-0 flex-col items-center justify-center self-start rounded-2xl bg-panel2">
                    <span class="text-xs font-semibold text-muted uppercase">{{ $event->date->translatedFormat('M') }}</span>
                    <span class="text-2xl font-black tabular-nums">{{ $event->date->format('j') }}</span>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-lg font-bold">{{ $event->title }}</p>
                    <p class="text-sm text-muted">{{ ucfirst($event->date->translatedFormat('l · H:i')) }}</p>
                    <div class="mt-2 flex flex-wrap gap-1.5 text-xs font-semibold">
                        <span class="rounded-full bg-emerald-500/15 px-2 py-0.5 text-emerald-300" title="Komen">✓ {{ $counts['attending'] }} komen</span>
                        <span class="rounded-full bg-amber-400/15 px-2 py-0.5 text-amber-200" title="Misschien">? {{ $counts['maybe'] }} misschien</span>
                        <span class="rounded-full bg-red-500/15 px-2 py-0.5 text-red-300" title="Komen niet">✕ {{ $counts['not_attending'] }} niet</span>
                        <span class="rounded-full border border-slate-700 px-2 py-0.5 text-muted" title="Nog niet gereageerd">… {{ $counts['not_responded'] }} open</span>
                    </div>
                    <p @class([
                        'mt-1 text-sm font-semibold',
                        'text-emerald-400' => $myStatus === AttendanceStatus::Attending,
                        'text-amber-300' => $myStatus === AttendanceStatus::Maybe,
                        'text-red-400' => $myStatus === AttendanceStatus::NotAttending,
                        'text-blue' => $myStatus === null,
                    ])>{{ $myStatus?->label() ?? 'Geef aan of je komt ›' }}</p>
                </div>
            </a>
        @empty
            <p class="rounded-3xl border border-slate-700 bg-panel p-6 text-center text-muted">Er staat nog niets in de agenda.</p>
        @endforelse
    </div>
</main>
