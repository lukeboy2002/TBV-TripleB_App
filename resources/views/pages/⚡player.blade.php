<?php

use App\Actions\Players\ChangeProfilePhoto;
use App\Actions\Players\PlayerStatistics;
use App\Actions\Players\RemoveProfilePhoto;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Speler')] class extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $playerId;

    public ?TemporaryUploadedFile $newPhoto = null;

    /** Leeg = alle jaren. */
    #[Url(as: 'jaar')]
    public ?int $year = null;

    public function mount(User $player): void
    {
        abort_unless(User::query()->players()->whereKey($player->id)->exists(), 404);

        $this->playerId = $player->id;
    }

    #[On('echo-private:games,GameUpdated')]
    public function refreshStatistics(): void
    {
        unset($this->statistics, $this->years);
    }

    #[Computed]
    public function player(): User
    {
        return User::query()->with('profile')->findOrFail($this->playerId);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function statistics(): array
    {
        return app(PlayerStatistics::class)($this->player, $this->year);
    }

    /**
     * @return Collection<int, int>
     */
    #[Computed]
    public function years(): Collection
    {
        return app(PlayerStatistics::class)->yearsPlayed($this->player);
    }

    #[Computed]
    public function isOwnPage(): bool
    {
        return auth()->id() === $this->playerId;
    }

    /**
     * Zodra een foto gekozen is, wordt hij meteen je nieuwe profielfoto.
     */
    public function updatedNewPhoto(ChangeProfilePhoto $changeProfilePhoto): void
    {
        abort_unless($this->isOwnPage, 403);

        $this->validate([
            'newPhoto' => ['required', 'image', 'max:12288'],
        ], [
            'newPhoto.image' => 'Dit is geen foto.',
            'newPhoto.max' => 'De foto is te groot (max. 12 MB).',
        ]);

        $changeProfilePhoto($this->player, $this->newPhoto);

        $this->redirectRoute('players.show', $this->player, navigate: true);
    }

    /**
     * Terug naar de standaardfoto van de site.
     */
    public function removePhoto(RemoveProfilePhoto $removeProfilePhoto): void
    {
        abort_unless($this->isOwnPage, 403);

        $removeProfilePhoto($this->player);

        $this->redirectRoute('players.show', $this->player, navigate: true);
    }

    public function selectYear(?int $year): void
    {
        $this->year = $year;
        unset($this->statistics);
    }
};
?>

<main class="px-4">
    @php($player = $this->player)
    @php($stats = $this->statistics)

    <a href="{{ route('players') }}" wire:navigate class="text-sm font-semibold text-blue">‹ Spelers</a>

    {{-- Profiel --}}
    <section class="pool-felt mt-2 overflow-hidden rounded-3xl border border-slate-700/80 p-5 shadow-xl">
        <div class="flex items-center gap-4">
            <x-avatar :user="$player" size="h-20 w-20" class="border-2 border-white/30" />
            <div class="min-w-0">
                <h1 class="truncate text-3xl font-black tracking-tight">{{ $player->username }}</h1>
                <p class="truncate text-sm text-slate-200">{{ $player->name }}@if ($player->profile?->city) · {{ $player->profile->city }}@endif</p>
                @if ($stats['rank'])
                    <p class="mt-1 text-sm font-semibold text-cyan-100">#{{ $stats['rank'] }} van {{ $stats['players_ranked'] }} in de stand</p>
                @endif
            </div>
        </div>

        @if ($this->isOwnPage)
            <div class="mt-4 flex flex-wrap items-center gap-2">
                <label class="cursor-pointer rounded-full bg-white/15 px-4 py-2 text-sm font-semibold hover:bg-white/25">
                    <span wire:loading.remove wire:target="newPhoto">📷 Foto wijzigen</span>
                    <span wire:loading wire:target="newPhoto">Foto opslaan…</span>
                    <input type="file" accept="image/*" wire:model="newPhoto" class="sr-only">
                </label>
                @if ($player->profile_photo_path)
                    <button type="button" wire:click="removePhoto" wire:confirm="Je eigen foto verwijderen en de standaardfoto terugzetten?" class="rounded-full px-4 py-2 text-sm font-semibold text-slate-200 hover:bg-white/10">Standaardfoto terugzetten</button>
                @endif
            </div>
            @error('newPhoto')
                <p class="mt-2 text-sm text-red-300">{{ $message }}</p>
            @enderror
        @endif
    </section>

    {{-- Jaar --}}
    @if ($this->years->count() > 1)
        <div class="mt-4 flex gap-2 overflow-x-auto pb-1">
            <button type="button" wire:click="selectYear(null)" @class(['shrink-0 rounded-full border px-4 py-2 text-sm font-semibold', 'border-blue bg-blue/15 text-blue' => $year === null, 'border-slate-700 bg-panel text-slate-300' => $year !== null])>Alles</button>
            @foreach ($this->years as $playedYear)
                <button type="button" wire:key="year-{{ $playedYear }}" wire:click="selectYear({{ $playedYear }})" @class(['shrink-0 rounded-full border px-4 py-2 text-sm font-semibold', 'border-blue bg-blue/15 text-blue' => $year === $playedYear, 'border-slate-700 bg-panel text-slate-300' => $year !== $playedYear])>{{ $playedYear }}</button>
            @endforeach
        </div>
    @endif

    {{-- Cijfers --}}
    <div class="mt-4 grid grid-cols-3 gap-2">
        @foreach ([
            ['label' => 'Punten', 'value' => $stats['points']],
            ['label' => 'Gespeeld', 'value' => $stats['played']],
            ['label' => 'Gem. punten', 'value' => number_format($stats['average_points'], 2, ',', '.')],
            ['label' => '👑 Gewonnen', 'value' => $stats['won']],
            ['label' => 'Winst %', 'value' => $stats['win_percentage'].'%'],
            ['label' => '🏆 Bekers', 'value' => $stats['cups']],
            ['label' => 'Gem. plek', 'value' => $stats['average_place'] !== null ? number_format($stats['average_place'], 1, ',', '.') : '–'],
            ['label' => 'Beste plek', 'value' => $stats['best_place'] ? $stats['best_place'].'e' : '–'],
            ['label' => 'Plek stand', 'value' => $stats['rank'] ? '#'.$stats['rank'] : '–'],
        ] as $tile)
            <div wire:key="tile-{{ $loop->index }}" class="rounded-2xl border border-slate-700 bg-gradient-to-b from-panel2 to-panel p-3 text-center">
                <p class="text-2xl font-black tabular-nums">{{ $tile['value'] }}</p>
                <p class="text-xs text-muted">{{ $tile['label'] }}</p>
            </div>
        @endforeach
    </div>

    {{-- Vorm --}}
    @if ($stats['form']->isNotEmpty())
        <section class="mt-4 rounded-3xl border border-slate-700 bg-panel/90 p-4">
            <h2 class="mb-1 font-bold">Vorm</h2>
            <p class="mb-3 text-xs text-muted">Eindplaats in {{ $stats['form']->count() === 1 ? 'de laatste wedstrijd' : 'de laatste '.$stats['form']->count().' wedstrijden' }}, nieuwste links</p>
            <div class="flex flex-wrap gap-1.5">
                @foreach ($stats['form'] as $result)
                    <span wire:key="form-{{ $loop->index }}" title="{{ $result['place'] }}e van {{ $result['players'] }}"
                          @class([
                              'flex h-9 min-w-9 items-center justify-center rounded-xl px-1.5 text-sm font-black tabular-nums',
                              'bg-blue text-white' => $result['is_winner'],
                              'bg-amber-400 text-slate-900' => $result['is_cup'],
                              'bg-panel2 text-slate-200' => ! $result['is_winner'] && ! $result['is_cup'],
                          ])>{{ $result['is_winner'] ? '👑' : ($result['is_cup'] ? '🏆' : $result['place']) }}</span>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Recente uitslagen --}}
    @if ($stats['recent']->isNotEmpty())
        <section class="mt-4 rounded-3xl border border-slate-700 bg-panel/90 p-4">
            <h2 class="mb-2 font-bold">Laatste wedstrijden</h2>
            @foreach ($stats['recent'] as $gamePlayer)
                <div wire:key="recent-{{ $gamePlayer->id }}" class="flex items-center gap-3 border-b border-slate-700/70 py-2.5 text-sm last:border-0">
                    <span class="flex-1 text-slate-300">{{ ucfirst($gamePlayer->game->date->translatedFormat('D j M Y')) }}</span>
                    <span class="text-muted">{{ $gamePlayer->finishingPlace($gamePlayer->game->game_players_count) }}e van {{ $gamePlayer->game->game_players_count }}</span>
                    <b class="w-12 text-right tabular-nums">{{ $gamePlayer->points }} pt</b>
                </div>
            @endforeach
        </section>
    @elseif ($stats['played'] === 0)
        <p class="mt-4 rounded-3xl border border-slate-700 bg-panel p-6 text-center text-muted">Nog geen wedstrijden gespeeld{{ $year ? ' in '.$year : '' }}.</p>
    @endif

    {{-- Bekerfoto's --}}
    @if ($stats['cup_photos']->isNotEmpty())
        <section class="mt-4 rounded-3xl border border-amber-400/40 bg-panel/90 p-4">
            <h2 class="mb-3 font-bold">🏆 Bekerfoto's</h2>
            <div class="grid grid-cols-3 gap-2">
                @foreach ($stats['cup_photos'] as $gamePlayer)
                    <figure wire:key="cup-{{ $gamePlayer->id }}" class="overflow-hidden rounded-xl">
                        <img src="{{ $gamePlayer->cupPhotoUrl() }}" alt="Bekerfoto {{ $gamePlayer->game->date->format('j-n-Y') }}" loading="lazy" class="aspect-square w-full object-cover">
                    </figure>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Over mij --}}
    @if ($player->profile && trim(strip_tags((string) $player->profile->body)) !== '')
        <section class="mt-4 space-y-2 rounded-3xl border border-slate-700 bg-panel/90 p-4 text-sm text-slate-200 [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc">
            <h2 class="text-base font-bold text-slate-100">Over {{ $player->username }}</h2>
            {!! $player->profile->safeBody() !!}
        </section>
    @endif

    @if ($this->isOwnPage)
        <livewire:passkey-manager />
    @endif
</main>
