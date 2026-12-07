<?php

use App\Actions\Games\CalculatePoints;
use App\Actions\Games\EliminatePlayer;
use App\Actions\Games\IsFirstGameOfDay;
use App\Actions\Games\SaveCupPhoto;
use App\Actions\Games\SortRemainingPlayers;
use App\Actions\Games\StartGame;
use App\Actions\Games\UndoLastElimination;
use App\Enums\AttendanceStatus;
use App\Models\Event;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Spel')] class extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $cupPhoto = null;

    /** @var array<int, int> */
    public array $selectedPlayers = [];

    /**
     * Iemand (op dit of een ander toestel) heeft de wedstrijd bijgewerkt: opnieuw laden.
     */
    #[On('echo-private:games,GameUpdated')]
    public function refreshGame(): void
    {
        unset($this->currentGame, $this->lastGame, $this->cupPlayer);
    }

    /**
     * Iemand heeft een uitnodiging gemaakt of gereageerd: de afspraak-kaart bijwerken.
     */
    #[On('echo-private:agenda,AgendaUpdated')]
    public function refreshNextEvent(): void
    {
        unset($this->nextEvent);
    }

    #[Computed]
    public function currentGame(): ?Game
    {
        return Game::query()->inProgress()->with('gamePlayers.user.profile')->latest()->first();
    }

    /**
     * Wie de beker wint: de eerste afvaller van de eerste wedstrijd van de dag.
     * Kijkt naar de lopende wedstrijd, of anders naar de laatst afgeronde.
     */
    #[Computed]
    public function cupPlayer(): ?GamePlayer
    {
        $game = $this->currentGame ?? $this->lastGame;

        if (! $game || ! app(IsFirstGameOfDay::class)($game)) {
            return null;
        }

        return $game->gamePlayers->firstWhere('position', 1);
    }

    #[Computed]
    public function lastGame(): ?Game
    {
        return Game::query()->completed()->with('gamePlayers.user.profile')->latest('completed_at')->first();
    }

    /**
     * @return Collection<int, \App\Models\GamePlayer>
     */
    #[Computed]
    public function remainingPlayers(): Collection
    {
        return $this->currentGame ? app(SortRemainingPlayers::class)($this->currentGame) : collect();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function players(): Collection
    {
        return User::query()->players()->with('profile')->orderBy('username')->get();
    }

    #[Computed]
    public function nextEvent(): ?Event
    {
        return Event::query()->upcoming()
            ->withCount(['attendances as attending_count' => fn ($query) => $query->where('status', AttendanceStatus::Attending)])
            ->first();
    }

    /**
     * Hoeveel punten de volgende speler krijgt die afvalt.
     */
    #[Computed]
    public function nextPoints(): ?int
    {
        $game = $this->currentGame;

        if (! $game) {
            return null;
        }

        $position = $game->gamePlayers->whereNotNull('position')->count() + 1;

        return app(CalculatePoints::class)($game->gamePlayers->count(), $position);
    }

    public function togglePlayer(int $userId): void
    {
        $this->selectedPlayers = in_array($userId, $this->selectedPlayers, true)
            ? array_values(array_diff($this->selectedPlayers, [$userId]))
            : [...$this->selectedPlayers, $userId];
    }

    /**
     * Neem de spelers van de vorige wedstrijd over.
     */
    public function selectLastPlayers(): void
    {
        $this->selectedPlayers = $this->lastGame?->gamePlayers->pluck('user_id')->map(fn ($id) => (int) $id)->all() ?? [];
    }

    public function startGame(StartGame $startGame): void
    {
        $startGame($this->selectedPlayers);

        $this->selectedPlayers = [];
        $this->refreshGame();
    }

    public function eliminate(int $userId, EliminatePlayer $eliminatePlayer): void
    {
        $game = $this->currentGame;

        if (! $game) {
            $this->addError('game', 'Er loopt geen wedstrijd.');

            return;
        }

        $eliminatePlayer($game, $userId);
        $this->refreshGame();
    }

    /**
     * Zodra de foto gemaakt (of gekozen) is, wordt hij meteen opgeslagen.
     */
    public function updatedCupPhoto(SaveCupPhoto $saveCupPhoto): void
    {
        $this->validate([
            'cupPhoto' => ['required', 'image', 'max:12288'],
        ], [
            'cupPhoto.image' => 'Dit is geen foto.',
            'cupPhoto.max' => 'De foto is te groot (max. 12 MB).',
        ]);

        $cupPlayer = $this->cupPlayer;

        if (! $cupPlayer) {
            $this->addError('cupPhoto', 'Er is (nog) geen bekerwinnaar.');

            return;
        }

        $saveCupPhoto($cupPlayer, $this->cupPhoto);

        $this->reset('cupPhoto');
        $this->refreshGame();
    }

    public function undo(UndoLastElimination $undoLastElimination): void
    {
        if ($this->currentGame) {
            $undoLastElimination($this->currentGame);
        }

        $this->refreshGame();
    }
};
?>

<div>
    @if ($this->nextEvent)
        <a href="{{ route('agenda.show', $this->nextEvent) }}" wire:navigate class="pool-felt mx-4 block overflow-hidden rounded-3xl border border-slate-700/80 p-5 shadow-xl hover:border-slate-500">
            <div class="flex min-h-28 items-end justify-between">
                <div>
                    <p class="text-xs font-semibold tracking-[.18em] text-cyan-100/80 uppercase">
                        {{ $this->nextEvent->date->isToday() ? 'Vandaag' : 'Volgende afspraak' }}
                    </p>
                    <h2 class="mt-2 text-3xl font-black tracking-tight">{{ $this->nextEvent->title }}</h2>
                    @if ($this->nextEvent->description)
                        <p class="mt-1 line-clamp-2 text-sm text-slate-200">{{ $this->nextEvent->description }}</p>
                    @endif
                </div>
                <div class="mr-1 mb-1 flex h-16 w-16 shrink-0 items-center justify-center rounded-full border border-white/30 bg-gradient-to-br from-white via-slate-300 to-slate-800 shadow-2xl">
                    <div class="flex h-8 w-8 items-center justify-center rounded-full bg-white text-lg font-black text-slate-900">8</div>
                </div>
            </div>
            <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-white/20 pt-4 text-sm text-slate-200">
                <span class="flex items-center gap-2">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M16 11a3 3 0 1 0-3-3 3 3 0 0 0 3 3ZM8 11a3 3 0 1 0-3-3 3 3 0 0 0 3 3Zm0 2c-2.7 0-6 1.3-6 3v2h12v-2c0-1.7-3.3-3-6-3Zm8 0c-.4 0-.8 0-1.2.1 1.3.8 2.2 1.8 2.2 2.9v2h5v-2c0-1.7-3.3-3-6-3Z"/></svg>
                    {{ $this->nextEvent->attending_count }} {{ $this->nextEvent->attending_count === 1 ? 'komt' : 'komen' }}
                </span>
                <span class="flex items-center gap-2">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>
                    {{ ucfirst($this->nextEvent->date->translatedFormat('l j F · H:i')) }}
                </span>
            </div>
        </a>
    @endif

    <main class="px-4 pt-6">
        @error('game') <p class="mb-4 rounded-2xl border border-red-500/40 bg-red-500/10 px-4 py-3 text-sm text-red-300">{{ $message }}</p> @enderror

        @if ($game = $this->currentGame)
            {{-- Lopende wedstrijd --}}
            @if ($this->cupPlayer)
                <x-cup-photo :game-player="$this->cupPlayer" class="mb-6" />
            @endif

            <div class="mb-4 flex items-center gap-3">
                <div class="h-px flex-1 bg-slate-700"></div>
                <div class="rounded-full border border-slate-700 bg-panel px-5 py-2 text-sm">
                    Nog in het spel: <span class="font-bold text-blue">{{ $this->remainingPlayers->count() }}</span>
                    · volgende af krijgt <span class="font-bold text-blue">{{ $this->nextPoints }}</span> pt
                </div>
                <div class="h-px flex-1 bg-slate-700"></div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                @foreach ($this->remainingPlayers as $gamePlayer)
                    <button type="button" wire:key="remaining-{{ $gamePlayer->id }}"
                            wire:click="eliminate({{ $gamePlayer->user_id }})"
                            wire:confirm="{{ $gamePlayer->user->username }} valt af?"
                            wire:loading.attr="disabled"
                            @class([
                                'rounded-3xl p-4 text-center transition active:scale-95 disabled:opacity-60',
                                'border-2 border-blue bg-gradient-to-b from-blue-700/90 to-blue-950/90 shadow-lg' => $loop->first,
                                'border border-slate-700 bg-gradient-to-b from-panel2 to-panel hover:border-slate-500' => ! $loop->first,
                            ])>
                        <x-avatar :user="$gamePlayer->user" size="h-14 w-14" class="mx-auto" />
                        <p class="mt-2 truncate text-lg font-bold">{{ $gamePlayer->user->username }}</p>
                        @if ($loop->first && $game->gamePlayers->whereNotNull('position')->isEmpty())
                            <p class="text-sm font-semibold text-blue-100">▶ Begint · tik als je af bent</p>
                        @else
                            <p class="text-sm text-slate-300">Tik als je af bent</p>
                        @endif
                    </button>
                @endforeach
            </div>

            @php($eliminated = $game->gamePlayers->whereNotNull('position')->sortByDesc('position'))

            @if ($eliminated->isNotEmpty())
                <section class="mt-6 rounded-3xl border border-slate-700 bg-panel/90 p-4">
                    <div class="mb-2 flex items-center justify-between">
                        <h3 class="font-bold">Afgevallen</h3>
                        <button type="button" wire:click="undo" wire:confirm="Laatste afvaller terugzetten?" class="text-sm font-semibold text-blue">↶ Ongedaan maken</button>
                    </div>
                    <div class="text-sm">
                        @foreach ($eliminated as $gamePlayer)
                            <div wire:key="eliminated-{{ $gamePlayer->id }}" class="flex items-center gap-3 border-b border-slate-700/70 py-3 last:border-0">
                                @php($isCupWinner = (bool) $this->cupPlayer?->is($gamePlayer))
                                <i @class(['h-7 w-1 rounded-full', 'bg-amber-400' => $isCupWinner, 'bg-slate-500' => ! $isCupWinner])></i>
                                <span class="w-6 text-muted tabular-nums">{{ $gamePlayer->position }}.</span>
                                <span class="flex-1">{{ $gamePlayer->user->username }} @if ($isCupWinner) 🏆 @endif</span>
                                <b class="tabular-nums">{{ $gamePlayer->points }} pt</b>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        @else
            {{-- Nieuwe wedstrijd --}}
            @if ($this->cupPlayer && $this->lastGame?->date->isToday())
                <x-cup-photo :game-player="$this->cupPlayer" class="mb-6" />
            @endif

            @if (Storage::disk('tripleb')->exists('assets/members.jpg'))
                <figure class="mb-6 overflow-hidden rounded-3xl border border-slate-700 shadow-xl">
                    <img src="{{ Storage::disk('tripleb')->url('assets/members.jpg') }}" alt="Teamfoto TBV-TripleB" class="w-full object-cover">
                </figure>
            @endif

            @if ($lastGame = $this->lastGame)
                <section class="mb-6 rounded-3xl border border-slate-700 bg-panel/90 p-4">
                    <div class="mb-2 flex items-center justify-between">
                        <h3 class="font-bold">Laatste uitslag</h3>
                        <a href="{{ route('history') }}" wire:navigate class="text-sm font-semibold text-blue">Bekijk alles ›</a>
                    </div>
                    <div class="text-sm">
                        @foreach ($lastGame->gamePlayers->sortByDesc('position')->take(3) as $gamePlayer)
                            <div wire:key="last-{{ $gamePlayer->id }}" class="flex items-center gap-3 border-b border-slate-700/70 py-3 last:border-0">
                                <i @class(['h-7 w-1 rounded-full', 'bg-blue' => $gamePlayer->is_winner, 'bg-slate-500' => ! $gamePlayer->is_winner])></i>
                                <span class="flex-1">{{ $gamePlayer->user->username }} @if ($gamePlayer->is_winner) 👑 @endif</span>
                                <b class="tabular-nums">{{ $gamePlayer->points }} pt</b>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="rounded-3xl border border-slate-700 bg-panel/90 p-4">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="font-bold">Nieuwe wedstrijd</h3>
                    @if ($this->lastGame)
                        <button type="button" wire:click="selectLastPlayers" class="text-sm font-semibold text-blue">Zelfde spelers</button>
                    @endif
                </div>

                <div class="grid grid-cols-3 gap-2">
                    @foreach ($this->players as $player)
                        @php($isSelected = in_array($player->id, $selectedPlayers, true))
                        <button type="button" wire:key="player-{{ $player->id }}" wire:click="togglePlayer({{ $player->id }})"
                                aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                                @class([
                                    'flex flex-col items-center gap-1 rounded-2xl border p-2 text-xs transition',
                                    'border-blue bg-blue/15 text-white' => $isSelected,
                                    'border-slate-700 bg-panel2 text-slate-300' => ! $isSelected,
                                ])>
                            <x-avatar :user="$player" size="h-11 w-11" />
                            <span class="w-full truncate text-center font-semibold">{{ $player->username }}</span>
                        </button>
                    @endforeach
                </div>

                @error('selectedPlayers') <p class="mt-3 text-sm text-red-400">{{ $message }}</p> @enderror

                <button type="button" wire:click="startGame" wire:loading.attr="disabled" @disabled(count($selectedPlayers) < 2)
                        class="mt-4 flex w-full items-center justify-center gap-2 rounded-2xl bg-blue py-4 font-bold shadow-lg shadow-blue/20 hover:bg-sky-400 disabled:cursor-not-allowed disabled:opacity-50">
                    🎱 Start met {{ count($selectedPlayers) }} {{ count($selectedPlayers) === 1 ? 'speler' : 'spelers' }}
                </button>
            </section>
        @endif
    </main>
</div>
