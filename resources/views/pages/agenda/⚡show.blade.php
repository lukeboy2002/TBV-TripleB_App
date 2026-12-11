<?php

use App\Actions\Agenda\SetAttendance;
use App\Enums\AttendanceStatus;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Agenda')] class extends Component
{
    #[Locked]
    public int $eventId;

    public function mount(Event $event): void
    {
        $this->eventId = $event->id;
    }

    #[On('echo-private:agenda,AgendaUpdated')]
    public function refreshEvent(): void
    {
        unset($this->event, $this->attendances, $this->notResponded);
    }

    #[Computed]
    public function event(): Event
    {
        return Event::query()->with('user')->findOrFail($this->eventId);
    }

    /**
     * @return Collection<int, EventAttendance>
     */
    #[Computed]
    public function attendances(): Collection
    {
        return $this->event->attendances()->with('user.profile')->get();
    }

    /**
     * Spelers die nog niets hebben laten weten.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function notResponded(): Collection
    {
        return User::query()->players()
            ->whereNotIn('id', $this->attendances->pluck('user_id'))
            ->with('profile')
            ->orderBy('username')
            ->get();
    }

    public function myStatus(): ?AttendanceStatus
    {
        return $this->attendances->firstWhere('user_id', auth()->id())?->status;
    }

    public function respond(string $status, SetAttendance $setAttendance): void
    {
        $setAttendance($this->event, auth()->user(), AttendanceStatus::from($status));

        $this->refreshEvent();
        $this->dispatch('attendance-updated');
    }
};
?>

<main class="px-4">
    @php($event = $this->event)
    @php($myStatus = $this->myStatus())

    <a href="{{ route('agenda.index') }}" wire:navigate class="text-sm font-semibold text-blue">‹ Agenda</a>

    <section class="pool-felt mt-2 overflow-hidden rounded-3xl border border-slate-700/80 p-5 shadow-xl">
        <p class="text-xs font-semibold tracking-[.18em] text-cyan-100/80 uppercase">Uitnodiging van {{ $event->user->displayName() }}</p>
        <h1 class="mt-2 text-3xl font-black tracking-tight">{{ $event->title }}</h1>
        @if ($event->description)
            <p class="mt-1 text-sm text-slate-200">{{ $event->description }}</p>
        @endif
        <p class="mt-4 flex items-center gap-2 border-t border-white/20 pt-4 text-sm text-slate-200">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>
            {{ ucfirst($event->date->translatedFormat('l j F · H:i')) }}@if ($event->end_date) – {{ $event->end_date->isSameDay($event->date) ? $event->end_date->format('H:i') : $event->end_date->translatedFormat('j F H:i') }}@endif
        </p>
    </section>

    <div class="mt-4 grid grid-cols-3 gap-2">
        @foreach ([AttendanceStatus::Attending, AttendanceStatus::Maybe, AttendanceStatus::NotAttending] as $status)
            <button type="button" wire:key="respond-{{ $status->value }}" wire:click="respond('{{ $status->value }}')"
                    aria-pressed="{{ $myStatus === $status ? 'true' : 'false' }}"
                    @class([
                        'rounded-2xl border py-4 text-sm font-bold transition',
                        'border-emerald-400 bg-emerald-500/20 text-emerald-200' => $myStatus === $status && $status === AttendanceStatus::Attending,
                        'border-amber-300 bg-amber-400/20 text-amber-100' => $myStatus === $status && $status === AttendanceStatus::Maybe,
                        'border-red-400 bg-red-500/20 text-red-200' => $myStatus === $status && $status === AttendanceStatus::NotAttending,
                        'border-slate-700 bg-panel2 text-slate-200 hover:bg-slate-700' => $myStatus !== $status,
                    ])>{{ $status->label() }}</button>
        @endforeach
    </div>

    @if (trim(strip_tags($event->body)) !== '')
        <section class="mt-4 space-y-2 rounded-3xl border border-slate-700 bg-panel/90 p-4 text-slate-200 [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc">
            {!! $event->safeBody() !!}
        </section>
    @endif

    <section class="mt-4 rounded-3xl border border-slate-700 bg-panel/90 p-4">
        @foreach ([AttendanceStatus::Attending, AttendanceStatus::Maybe, AttendanceStatus::NotAttending] as $status)
            @php($group = $this->attendances->where('status', $status))
            @if ($group->isNotEmpty())
                <h2 wire:key="group-{{ $status->value }}" class="mt-3 mb-2 text-sm font-bold first:mt-0">{{ $status->groupLabel() }} <span class="text-muted">({{ $group->count() }})</span></h2>
                <div class="flex flex-wrap gap-2">
                    @foreach ($group as $attendance)
                        <span wire:key="attendance-{{ $attendance->id }}" class="flex items-center gap-2 rounded-full bg-panel2 py-1 pr-3 pl-1 text-sm">
                            <x-avatar :user="$attendance->user" size="h-7 w-7" /> {{ $attendance->user->displayName() }}
                        </span>
                    @endforeach
                </div>
            @endif
        @endforeach

        @if ($this->notResponded->isNotEmpty())
            <h2 class="mt-3 mb-2 text-sm font-bold text-muted">Nog niet gereageerd ({{ $this->notResponded->count() }})</h2>
            <div class="flex flex-wrap gap-2">
                @foreach ($this->notResponded as $player)
                    <span wire:key="pending-{{ $player->id }}" class="flex items-center gap-2 rounded-full border border-slate-700 py-1 pr-3 pl-1 text-sm text-muted">
                        <x-avatar :user="$player" size="h-7 w-7" /> {{ $player->displayName() }}
                    </span>
                @endforeach
            </div>
        @endif
    </section>
</main>
