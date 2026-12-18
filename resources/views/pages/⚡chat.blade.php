<?php

use App\Actions\Chat\CreateChatPoll;
use App\Actions\Chat\DeleteChatMessage;
use App\Actions\Chat\EditChatMessage;
use App\Actions\Chat\SendChatMessage;
use App\Actions\Chat\ToggleChatReaction;
use App\Actions\Chat\VoteInChatPoll;
use App\Models\ChatMessage;
use App\Models\ChatMessageReaction;
use App\Models\ChatPoll;
use App\Models\ChatPollOption;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Chat')] class extends Component
{
    use WithFileUploads;

    /** Hoeveel berichten de chat laat zien. */
    public const MESSAGE_LIMIT = 100;

    /** Zoveel eerdere berichten komen er per keer bij. */
    public const OLDER_MESSAGES_STEP = 50;

    #[Locked]
    public int $messageLimit = self::MESSAGE_LIMIT;

    /** De tijdzone waarin de tijden van berichten getoond worden. */
    public const DISPLAY_TIMEZONE = 'Europe/Amsterdam';

    /** Welke berichten je ziet: alle, alleen met ster of alleen foto's. */
    public const FILTERS = ['all' => 'Alle berichten', 'starred' => 'Met ster', 'photos' => "Foto's"];

    #[Locked]
    public string $filter = 'all';

    public string $body = '';

    public ?TemporaryUploadedFile $photo = null;

    /** Het bericht waarop je antwoordt (citaat boven je bericht). */
    public ?int $replyToId = null;

    /** Het eigen bericht dat je nu aan het bewerken bent. */
    public ?int $editingId = null;

    /** Een nieuwe poll maken: staat het formulier open, en wat is er ingevuld. */
    public bool $creatingPoll = false;

    public string $pollQuestion = '';

    /** @var list<string> */
    public array $pollOptions = ['', ''];

    public bool $pollAllowsMultiple = false;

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
        return $this->messagesQuery()
            ->with(['user.profile', 'reactions.user', 'replyTo.user', 'replyTo.poll', 'poll.options.votes.user.profile'])
            ->withExists(['replies as has_replies' => fn ($query) => $query->whereNull('deleted_at')])
            ->withExists(['starredBy as starred_by_me' => fn ($query) => $query->whereKey(auth()->id())])
            ->latest('id')
            ->limit($this->messageLimit)
            ->get()
            ->reverse()
            ->values();
    }

    #[Computed]
    public function hasOlderMessages(): bool
    {
        return $this->messagesQuery()->count() > $this->messageLimit;
    }

    public function loadOlderMessages(): void
    {
        $this->messageLimit += self::OLDER_MESSAGES_STEP;
        unset($this->messages, $this->hasOlderMessages);
    }

    /**
     * De berichten die bij het gekozen filter horen.
     *
     * @return Builder<ChatMessage>
     */
    private function messagesQuery(): Builder
    {
        return ChatMessage::query()
            ->when($this->filter === 'starred', fn ($query) => $query->whereHas('starredBy', fn ($query) => $query->whereKey(auth()->id())))
            ->when($this->filter === 'photos', fn ($query) => $query->whereNotNull('image_path')->whereNull('deleted_at'));
    }

    public function showFilter(string $filter): void
    {
        $this->filter = array_key_exists($filter, self::FILTERS) ? $filter : 'all';
        $this->messageLimit = self::MESSAGE_LIMIT;
        unset($this->messages, $this->hasOlderMessages);
        $this->dispatch('chat-updated');
    }

    /**
     * Wie je met @naam kunt noemen: gebruikersnaam (kleine letters) => naam zoals getoond.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function people(): array
    {
        return User::query()->appUsers()->orderBy('username')->get()
            ->mapWithKeys(fn (User $user): array => [Str::lower($user->username) => $user->displayName()])
            ->all();
    }

    #[Computed]
    public function clubPhotoUrl(): ?string
    {
        $disk = Storage::disk('tripleb');

        return $disk->exists('assets/members.jpg') ? $disk->url('assets/members.jpg') : null;
    }

    public function send(SendChatMessage $sendChatMessage, EditChatMessage $editChatMessage): void
    {
        $this->body = trim($this->body);

        if ($this->editingId !== null) {
            $this->validate(['body' => ['required', 'string', 'max:1000']], [
                'body.required' => 'Een bericht kan niet leeg zijn. Wil je het weg? Verwijder het dan.',
                'body.max' => 'Je bericht is te lang (max. 1000 tekens).',
            ]);

            $editChatMessage(auth()->user(), ChatMessage::query()->findOrFail($this->editingId), $this->body);

            $this->cancelEditing();
            $this->refreshReactions();

            return;
        }

        $this->validate([
            'body' => ['nullable', 'required_without:photo', 'string', 'max:1000'],
            'photo' => ['nullable', 'image', 'max:12288'],
        ], [
            'body.required_without' => 'Typ een bericht of kies een foto.',
            'body.max' => 'Je bericht is te lang (max. 1000 tekens).',
            'photo.image' => 'Dit is geen foto.',
            'photo.max' => 'De foto is te groot (max. 12 MB).',
        ]);

        $sendChatMessage(auth()->user(), $this->body, $this->photo, $this->replyingTo);

        $this->reset('body', 'photo', 'replyToId');
        unset($this->replyingTo);
        $this->refreshMessages();
    }

    #[On('echo-private:chat,ChatReactionChanged')]
    #[On('echo-private:chat,ChatMessageDeleted')]
    #[On('echo-private:chat,ChatMessageEdited')]
    #[On('echo-private:chat,ChatPollVoted')]
    public function refreshReactions(): void
    {
        unset($this->messages);
    }

    public function react(int $messageId, string $emoji, ToggleChatReaction $toggleChatReaction): void
    {
        $message = ChatMessage::query()->findOrFail($messageId);

        if ($message->isDeleted()) {
            return;
        }

        $toggleChatReaction(auth()->user(), $message, $emoji);

        $this->refreshReactions();
    }

    /**
     * De reacties op een bericht per emoji, met wie ze gaf.
     *
     * @return Collection<string, array{count: int, names: string, mine: bool}>
     */
    public function reactionSummary(ChatMessage $message): Collection
    {
        return $message->reactions
            ->groupBy('emoji')
            ->map(fn (Collection $reactions): array => [
                'count' => $reactions->count(),
                'names' => $reactions->map(fn (ChatMessageReaction $reaction): string => $reaction->user->displayName())->join(', '),
                'mine' => $reactions->contains('user_id', auth()->id()),
            ]);
    }

    public function deleteMessage(int $messageId, DeleteChatMessage $deleteChatMessage): void
    {
        $deleteChatMessage(auth()->user(), ChatMessage::query()->findOrFail($messageId));

        if ($this->replyToId === $messageId) {
            $this->cancelReply();
        }

        if ($this->editingId === $messageId) {
            $this->cancelEditing();
        }

        $this->refreshReactions();
    }

    public function toggleStar(int $messageId): void
    {
        $message = ChatMessage::query()->findOrFail($messageId);

        if ($message->isDeleted()) {
            return;
        }

        $message->starredBy()->toggle(auth()->id());
        unset($this->messages);
    }

    public function replyTo(int $messageId): void
    {
        $message = ChatMessage::query()->findOrFail($messageId);

        // Je eigen bericht en een verwijderd bericht beantwoord je niet met een citaat.
        if ($message->user_id === auth()->id() || $message->isDeleted()) {
            return;
        }

        if ($this->editingId !== null) {
            $this->cancelEditing();
        }

        $this->replyToId = $message->id;
        unset($this->replyingTo);
    }

    public function openPollForm(): void
    {
        $this->cancelEditing();
        $this->resetErrorBag();
        $this->reset('pollQuestion', 'pollOptions', 'pollAllowsMultiple');
        $this->creatingPoll = true;
    }

    public function closePollForm(): void
    {
        $this->reset('creatingPoll', 'pollQuestion', 'pollOptions', 'pollAllowsMultiple');
        $this->resetErrorBag();
    }

    public function addPollOption(): void
    {
        if (count($this->pollOptions) < ChatPoll::MAX_OPTIONS) {
            $this->pollOptions[] = '';
        }
    }

    public function removePollOption(int $index): void
    {
        if (count($this->pollOptions) > ChatPoll::MIN_OPTIONS) {
            unset($this->pollOptions[$index]);
            $this->pollOptions = array_values($this->pollOptions);
        }
    }

    public function createPoll(CreateChatPoll $createChatPoll): void
    {
        $this->pollQuestion = trim($this->pollQuestion);
        $this->pollOptions = array_map(fn (mixed $option): string => trim((string) $option), $this->pollOptions);
        $filledOptions = array_values(array_filter($this->pollOptions, fn (string $option): bool => $option !== ''));

        $this->validate([
            'pollQuestion' => ['required', 'string', 'max:255'],
            'pollOptions' => ['array', 'max:'.ChatPoll::MAX_OPTIONS],
            'pollOptions.*' => ['nullable', 'string', 'max:100'],
        ], [
            'pollQuestion.required' => 'Typ een vraag.',
            'pollQuestion.max' => 'De vraag is te lang (max. 255 tekens).',
            'pollOptions.*.max' => 'Een keuze is te lang (max. 100 tekens).',
        ]);

        if (count($filledOptions) < ChatPoll::MIN_OPTIONS) {
            $this->addError('pollOptions', 'Vul minstens '.ChatPoll::MIN_OPTIONS.' keuzes in.');

            return;
        }

        if (count(array_unique(array_map(Str::lower(...), $filledOptions))) !== count($filledOptions)) {
            $this->addError('pollOptions', 'Twee keuzes zijn hetzelfde.');

            return;
        }

        $createChatPoll(auth()->user(), $this->pollQuestion, $filledOptions, $this->pollAllowsMultiple);

        $this->closePollForm();
        $this->refreshMessages();
    }

    public function vote(int $optionId, VoteInChatPoll $voteInChatPoll): void
    {
        $option = ChatPollOption::query()->with('poll.message')->findOrFail($optionId);

        if ($option->poll->message->isDeleted()) {
            return;
        }

        $voteInChatPoll(auth()->user(), $option);
        $this->refreshReactions();
    }

    public function startEditing(int $messageId): void
    {
        $message = ChatMessage::query()->findOrFail($messageId);

        if ($message->user_id !== auth()->id() || ! $message->canBeEdited()) {
            return;
        }

        $this->cancelReply();
        $this->reset('photo');
        $this->resetErrorBag();
        $this->editingId = $message->id;
        $this->body = (string) $message->body;
    }

    public function cancelEditing(): void
    {
        $this->reset('editingId', 'body');
    }

    public function cancelReply(): void
    {
        $this->reset('replyToId');
        unset($this->replyingTo);
    }

    #[Computed]
    public function replyingTo(): ?ChatMessage
    {
        return $this->replyToId ? ChatMessage::query()->with('user')->find($this->replyToId) : null;
    }

    public function removePhoto(): void
    {
        $this->reset('photo');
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

<main class="px-4 pb-28"
      x-data="{ viewer: null, menu: null, press: null, deleting: null, toBottom() { $nextTick(() => window.scrollTo({ top: document.body.scrollHeight })) } }"
      x-init="toBottom()"
      x-on:chat-updated.window="toBottom()">
    <div class="relative mb-4" x-data="{ open: false, online: window.onlinePeople ?? [] }" x-on:online-changed.window="online = $event.detail" x-on:keydown.escape.window="open = false">
        <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-controls="chat-menu"
                class="flex items-center gap-3 text-left">
            @if ($this->clubPhotoUrl)
                <img src="{{ $this->clubPhotoUrl }}" alt="Clubfoto" class="h-11 w-11 shrink-0 rounded-full border border-slate-700 object-cover">
            @else
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-panel2 font-black text-muted">B</span>
            @endif
            <span>
                <span class="flex items-center gap-1 text-2xl font-extrabold leading-tight">
                    Chat
                    <svg viewBox="0 0 24 24" class="h-5 w-5 text-muted transition" x-bind:class="open && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <span class="block text-xs font-semibold text-muted">
                    {{ self::FILTERS[$filter] }}
                    <span x-show="online.length" x-cloak> · <span class="inline-block h-2 w-2 rounded-full bg-emerald-400 align-middle" aria-hidden="true"></span> <span x-text="online.length + ' online'"></span></span>
                </span>
            </span>
        </button>

        <div id="chat-menu" x-show="open" x-cloak x-transition.opacity x-on:click.outside="open = false"
             class="absolute top-full left-0 z-30 mt-2 w-56 overflow-hidden rounded-2xl border border-slate-700 bg-panel shadow-2xl">
            <div x-show="online.length" class="border-b-4 border-slate-700 px-4 py-3 text-sm">
                <div class="flex items-center gap-2 text-xs font-bold text-emerald-400">
                    <span class="h-2 w-2 rounded-full bg-emerald-400" aria-hidden="true"></span>
                    <span x-text="online.length + ' online'"></span>
                </div>
                <div class="mt-1 text-slate-200" x-text="online.map((person) => person.name).sort().join(', ')"></div>
            </div>
            @foreach (self::FILTERS as $key => $label)
                <button type="button" wire:click="showFilter('{{ $key }}')" x-on:click="open = false"
                        @class(['flex w-full items-center gap-3 px-4 py-3 text-left font-semibold hover:bg-panel2', 'text-blue' => $filter === $key, 'text-slate-100' => $filter !== $key, 'border-t border-slate-700' => ! $loop->first])>
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">{!! [
                        'all' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-4.6A8 8 0 1 1 21 12Z" stroke-linejoin="round"/>',
                        'starred' => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9Z" stroke-linejoin="round"/>',
                        'photos' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
                    ][$key] !!}</svg>
                    <span class="flex-1">{{ $label }}</span>
                    @if ($filter === $key)
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m5 12 5 5 9-10" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    @endif
                </button>
            @endforeach
        </div>
    </div>

    @if ($filter !== 'all')
        <div class="mb-3 flex items-center justify-between rounded-2xl bg-panel px-4 py-2 text-sm">
            <span class="text-muted">Je ziet alleen: <b class="text-slate-100">{{ self::FILTERS[$filter] }}</b></span>
            <button type="button" wire:click="showFilter('all')" class="font-semibold text-blue">Alles tonen</button>
        </div>
    @endif

    @php($previous = null)
    <div class="space-y-1">
        @if ($this->hasOlderMessages)
            <div class="mb-3 text-center">
                <button type="button" wire:loading.attr="disabled" wire:target="loadOlderMessages"
                        x-on:click="const height = document.body.scrollHeight; $wire.loadOlderMessages().then(() => requestAnimationFrame(() => window.scrollBy(0, document.body.scrollHeight - height)))"
                        class="rounded-full bg-panel2 px-4 py-2 text-sm font-semibold text-slate-200 hover:bg-slate-700 disabled:opacity-60">
                    <span wire:loading.remove wire:target="loadOlderMessages">Eerdere berichten laden</span>
                    <span wire:loading wire:target="loadOlderMessages">Laden…</span>
                </button>
            </div>
        @endif
        @forelse ($this->messages as $message)
            @php($isMine = $message->user_id === auth()->id())
            @php($day = $this->dayLabel($message))
            @php($newDay = $previous === null || $this->dayLabel($previous) !== $day)
            @php($startsRun = $newDay || $previous->user_id !== $message->user_id)

            <div wire:key="message-{{ $message->id }}" id="message-{{ $message->id }}" class="scroll-mt-24">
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

                    @php($isDeleted = $message->isDeleted())
                    <div class="group relative max-w-[62%]"
                         @unless ($isDeleted)
                         x-on:contextmenu.prevent="menu = {{ $message->id }}"
                         x-on:touchstart.passive="press = setTimeout(() => menu = {{ $message->id }}, 450)"
                         x-on:touchend="clearTimeout(press)" x-on:touchmove.passive="clearTimeout(press)"
                         @endunless>
                    @unless ($isDeleted)
                    {{-- Reageren: lang drukken (telefoon), rechtsklik of het smiley-knopje (computer) --}}
                    <div x-show="menu === {{ $message->id }}" x-cloak x-transition.opacity x-on:click.outside="menu = null"
                         @class(['absolute bottom-full z-20 mb-1 flex w-max items-center gap-1 rounded-full border border-slate-700 bg-panel2 px-2 py-1 shadow-xl', 'right-0' => $isMine, 'left-0' => ! $isMine])>
                        @foreach (ChatMessageReaction::EMOJIS as $emoji)
                            <button type="button" wire:click="react({{ $message->id }}, @js($emoji))" x-on:click="menu = null"
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xl transition hover:bg-slate-700 active:scale-90"
                                    aria-label="Reageer met {{ $emoji }}">{{ $emoji }}</button>
                        @endforeach
                    </div>
                    {{-- Knopjes naast het bericht: beantwoorden met citaat en een emoji kiezen --}}
                    <div @class(['absolute top-1/2 flex -translate-y-1/2 gap-1 opacity-0 transition group-hover:opacity-100', 'right-full mr-1.5 flex-row-reverse' => $isMine, 'left-full ml-1.5' => ! $isMine])
                         x-bind:class="menu === {{ $message->id }} && 'opacity-100'">
                        @unless ($isMine)
                        <button type="button" wire:click="replyTo({{ $message->id }})" x-on:click="$nextTick(() => document.getElementById('chat-body')?.focus())"
                                class="flex h-7 w-7 items-center justify-center rounded-full bg-panel2 text-muted transition hover:text-slate-100 active:scale-90"
                                aria-label="Beantwoorden" title="Beantwoorden">
                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M9 14 4 9l5-5" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 9h10a6 6 0 0 1 6 6v5" stroke-linecap="round"/></svg>
                        </button>
                        @endunless
                        <button type="button" x-on:click.stop="menu = menu === {{ $message->id }} ? null : {{ $message->id }}"
                                class="flex h-7 w-7 items-center justify-center rounded-full bg-panel2 text-muted transition hover:text-slate-100 active:scale-90"
                                aria-label="Reageren met een emoji" title="Reageren met een emoji">
                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8.5 14.5a4.5 4.5 0 0 0 7 0" stroke-linecap="round"/><path d="M9 9.5h.01M15 9.5h.01" stroke-linecap="round" stroke-width="3"/></svg>
                        </button>
                        <button type="button" wire:click="toggleStar({{ $message->id }})" x-on:click="menu = null"
                                @class(['flex h-7 w-7 items-center justify-center rounded-full bg-panel2 transition active:scale-90', 'text-amber-400' => $message->starred_by_me, 'text-muted hover:text-slate-100' => ! $message->starred_by_me])
                                aria-label="{{ $message->starred_by_me ? 'Ster weghalen' : 'Ster geven' }}" title="{{ $message->starred_by_me ? 'Ster weghalen' : 'Ster geven' }}">
                            <svg viewBox="0 0 24 24" class="h-4 w-4" @if ($message->starred_by_me) fill="currentColor" @else fill="none" @endif stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9Z" stroke-linejoin="round"/></svg>
                        </button>
                        @if ($isMine && $message->canBeEdited())
                            <button type="button" wire:click="startEditing({{ $message->id }})" x-on:click="menu = null; $nextTick(() => document.getElementById('chat-body')?.focus())"
                                    class="flex h-7 w-7 items-center justify-center rounded-full bg-panel2 text-muted transition hover:text-slate-100 active:scale-90"
                                    aria-label="Bewerken" title="Bewerken">
                                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16v4Z" stroke-linejoin="round"/><path d="m13.5 6.5 4 4"/></svg>
                            </button>
                        @endif
                        @if ($isMine && $message->canBeDeleted())
                            <button type="button" x-on:click="deleting = {{ $message->id }}; menu = null"
                                    class="flex h-7 w-7 items-center justify-center rounded-full bg-panel2 text-muted transition hover:text-red-400 active:scale-90"
                                    aria-label="Verwijderen" title="Verwijderen">
                                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </button>
                        @endif
                    </div>
                    @endunless
                    <div @class([
                        'rounded-2xl px-3 py-2 select-none [-webkit-touch-callout:none]',
                        'rounded-br-md bg-blue text-white' => $isMine,
                        'rounded-bl-md bg-panel text-slate-100' => ! $isMine,
                    ])>
                        @if ($startsRun && ! $isMine)
                            <div class="text-xs font-bold text-blue">{{ $message->user->displayName() }}</div>
                        @endif
                        @if ($isDeleted)
                            <p @class(['flex items-center gap-1.5 italic', 'text-white/80' => $isMine, 'text-muted' => ! $isMine])>
                                <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/></svg>
                                {{ $isMine ? 'Je hebt dit bericht verwijderd' : 'Dit bericht is verwijderd' }}
                            </p>
                        @endif
                        @if ($message->replyTo && ! $isDeleted)
                            <button type="button" x-on:click="document.getElementById('message-{{ $message->reply_to_id }}')?.scrollIntoView({ behavior: 'smooth', block: 'center' })"
                                    @class(['mt-1 mb-1 block w-full rounded-lg border-l-4 px-2 py-1 text-left text-sm', 'border-white/70 bg-white/15' => $isMine, 'border-blue bg-ink/40' => ! $isMine])>
                                <span @class(['block text-xs font-bold', 'text-white' => $isMine, 'text-blue' => ! $isMine])>{{ $message->replyTo->user->displayName() }}</span>
                                <span @class(['line-clamp-2', 'text-white/80' => $isMine, 'text-slate-300' => ! $isMine])>{{ $message->replyTo->excerpt() }}</span>
                            </button>
                        @endif
                        @if ($imageUrl = $message->imageUrl())
                            <button type="button" x-on:click="viewer = @js($imageUrl)" class="-mx-1 mt-1 mb-1 block overflow-hidden rounded-xl">
                                <img src="{{ $imageUrl }}" alt="Foto van {{ $message->user->displayName() }}" loading="lazy" class="max-h-80 w-full object-cover">
                            </button>
                        @endif
                        @if ($message->poll && ! $isDeleted)
                            @php($poll = $message->poll)
                            @php($voterCount = $poll->voterCount())
                            <div class="min-w-56 py-1">
                                <p class="flex items-center gap-1.5 font-bold">
                                    <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 20V10M12 20V4M19 20v-7" stroke-linecap="round"/></svg>
                                    {{ $poll->question }}
                                </p>
                                <p @class(['mb-2 text-xs', 'text-white/70' => $isMine, 'text-muted' => ! $isMine])>{{ $poll->allows_multiple ? 'Kies een of meer' : 'Kies er een' }}</p>
                                <div class="space-y-1.5">
                                    @foreach ($poll->options as $option)
                                        @php($votes = $option->votes)
                                        @php($votedByMe = $votes->contains('user_id', auth()->id()))
                                        @php($percentage = $voterCount > 0 ? (int) round($votes->count() / $voterCount * 100) : 0)
                                        <button type="button" wire:key="poll-option-{{ $option->id }}" wire:click="vote({{ $option->id }})"
                                                title="{{ $votes->map(fn ($vote) => $vote->user->displayName())->sort()->implode(', ') ?: 'Nog geen stemmen' }}"
                                                @class(['relative block w-full overflow-hidden rounded-xl border px-3 py-2 text-left text-sm transition active:scale-[0.98]', 'border-white/30 bg-white/10' => $isMine, 'border-slate-600 bg-ink/40' => ! $isMine])>
                                            <span @class(['absolute inset-y-0 left-0 transition-all', 'bg-white/25' => $isMine, 'bg-blue/30' => ! $isMine]) style="width: {{ $percentage }}%" aria-hidden="true"></span>
                                            <span class="relative flex items-center gap-2">
                                                <span @class(['flex h-4 w-4 shrink-0 items-center justify-center border-2', 'rounded-full' => ! $poll->allows_multiple, 'rounded' => $poll->allows_multiple, 'border-current bg-current' => $votedByMe, 'border-current opacity-60' => ! $votedByMe])>
                                                    @if ($votedByMe)
                                                        <svg viewBox="0 0 24 24" @class(['h-3 w-3', 'text-blue' => $isMine, 'text-panel' => ! $isMine]) fill="none" stroke="currentColor" stroke-width="4" aria-hidden="true"><path d="m5 12 5 5 9-10" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                    @endif
                                                </span>
                                                <span class="flex-1 font-semibold">{{ $option->label }}</span>
                                                <span class="text-xs font-bold tabular-nums">{{ $votes->count() }}</span>
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                                <div x-data="{ showVotes: false }" class="mt-1.5 flex items-center justify-between gap-2 text-xs">
                                    <span @class(['text-white/70' => $isMine, 'text-muted' => ! $isMine])>{{ $voterCount === 1 ? '1 persoon heeft gestemd' : $voterCount.' mensen hebben gestemd' }}</span>
                                    @if ($voterCount > 0)
                                        <button type="button" x-on:click="showVotes = true" @class(['font-bold underline-offset-2 hover:underline', 'text-white' => $isMine, 'text-blue' => ! $isMine])>Bekijk stemmen</button>
                                        <template x-teleport="body">
                                            <div x-show="showVotes" x-cloak x-transition.opacity x-on:keydown.escape.window="showVotes = false"
                                                 class="fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-4 sm:items-center" role="dialog" aria-modal="true">
                                                <div x-on:click.outside="showVotes = false" class="max-h-[80vh] w-full max-w-sm overflow-y-auto rounded-3xl border border-slate-700 bg-panel p-5 text-slate-100 shadow-2xl">
                                                    <h2 class="text-lg font-bold">{{ $poll->question }}</h2>
                                                    <p class="text-sm text-muted">{{ $voterCount === 1 ? '1 persoon heeft gestemd' : $voterCount.' mensen hebben gestemd' }}</p>
                                                    <div class="mt-4 space-y-4">
                                                        @foreach ($poll->options as $option)
                                                            <div wire:key="poll-votes-{{ $option->id }}">
                                                                <div class="flex items-center justify-between border-b border-slate-700 pb-1">
                                                                    <span class="font-semibold">{{ $option->label }}</span>
                                                                    <span class="text-sm font-bold text-muted tabular-nums">{{ $option->votes->count() }}</span>
                                                                </div>
                                                                <div class="mt-2 space-y-2">
                                                                    @forelse ($option->votes->sortBy(fn ($vote) => $vote->user->displayName()) as $vote)
                                                                        <div class="flex items-center gap-2">
                                                                            <x-avatar :user="$vote->user" size="h-7 w-7"/>
                                                                            <span class="text-sm">{{ $vote->user->displayName() }}</span>
                                                                        </div>
                                                                    @empty
                                                                        <p class="text-sm text-muted">Nog niemand</p>
                                                                    @endforelse
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                    <button type="button" x-on:click="showVotes = false" class="mt-5 w-full rounded-2xl bg-panel2 py-3 font-semibold text-slate-200 hover:bg-slate-700">Sluiten</button>
                                                </div>
                                            </div>
                                        </template>
                                    @endif
                                </div>
                            </div>
                        @endif
                        @if ($message->body !== null)
                            <p class="break-words whitespace-pre-line">{{ $message->bodyHtml($this->people, auth()->user()->username) }}</p>
                        @endif
                        <div @class(['mt-0.5 text-right text-[11px]', 'text-white/70' => $isMine, 'text-muted' => ! $isMine])>
                            @if ($message->starred_by_me && ! $isDeleted)<span @class(['mr-0.5', 'text-amber-300' => $isMine, 'text-amber-400' => ! $isMine]) aria-label="Met ster">★</span>@endif
                            @if ($message->edited_at && ! $isDeleted)<span class="mr-0.5 italic">bewerkt</span>@endif
                            {{ $message->created_at->setTimezone(self::DISPLAY_TIMEZONE)->format('H:i') }}
                        </div>
                    </div>
                    @if ($message->reactions->isNotEmpty())
                        <div @class(['-mt-1.5 flex flex-wrap gap-1', 'justify-end pr-2' => $isMine, 'pl-2' => ! $isMine])>
                            @foreach ($this->reactionSummary($message) as $emoji => $reaction)
                                <button type="button" wire:click="react({{ $message->id }}, @js($emoji))" title="{{ $reaction['names'] }}"
                                        @class(['flex items-center gap-1 rounded-full border px-2 py-0.5 text-sm', 'border-blue bg-blue/20' => $reaction['mine'], 'border-slate-700 bg-panel2' => ! $reaction['mine']])>
                                    <span>{{ $emoji }}</span>
                                    @if ($reaction['count'] > 1)
                                        <span class="text-xs font-semibold text-slate-200">{{ $reaction['count'] }}</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @endif
                    </div>
                </div>
            </div>

            @php($previous = $message)
        @empty
            <p class="rounded-2xl bg-panel p-5 text-center text-muted">
                {{ match ($filter) { 'starred' => 'Je hebt nog geen berichten een ster gegeven.', 'photos' => "Er zijn nog geen foto's gestuurd.", default => 'Nog geen berichten. Zeg als eerste iets!' } }}
            </p>
        @endforelse
    </div>

    <form wire:submit="send"
          x-data="{
              people: @js(collect($this->people)->except(Str::lower(auth()->user()->username))->map(fn ($name, $username) => ['username' => $username, 'name' => $name])->values()),
              query: null,
              matches() { return this.query === null ? [] : this.people.filter((person) => person.username.startsWith(this.query.toLowerCase()) || person.name.toLowerCase().startsWith(this.query.toLowerCase())).slice(0, 6) },
              check(field) { const typed = field.value.slice(0, field.selectionStart).match(/(?:^|\s)@([\w-]*)$/); this.query = typed ? typed[1] : null },
              pick(person, field) {
                  const before = field.value.slice(0, field.selectionStart).replace(/@([\w-]*)$/, '@' + person.username + ' ');
                  field.value = before + field.value.slice(field.selectionStart);
                  field.dispatchEvent(new Event('input'));
                  this.query = null;
                  field.focus();
                  field.setSelectionRange(before.length, before.length);
              },
          }"
          class="fixed bottom-[max(6.5rem,calc(5rem+env(safe-area-inset-bottom)))] left-1/2 z-10 w-full max-w-md -translate-x-1/2 border-t border-slate-700 bg-ink px-4 py-3">
        @if ($editingId)
            <div class="mb-2 flex items-center gap-2 rounded-xl border-l-4 border-amber-400 bg-panel px-3 py-2">
                <div class="flex-1 text-xs font-bold text-amber-400">Bericht bewerken</div>
                <button type="button" wire:click="cancelEditing" aria-label="Niet meer bewerken" class="text-muted hover:text-slate-200">✕</button>
            </div>
        @endif
        @if ($replying = $this->replyingTo)
            <div class="mb-2 flex items-start gap-2 rounded-xl border-l-4 border-blue bg-panel px-3 py-2">
                <div class="min-w-0 flex-1 text-sm">
                    <div class="text-xs font-bold text-blue">Antwoord aan {{ $replying->user->displayName() }}</div>
                    <div class="truncate text-slate-300">{{ $replying->excerpt() }}</div>
                </div>
                <button type="button" wire:click="cancelReply" aria-label="Niet meer beantwoorden" class="text-muted hover:text-slate-200">✕</button>
            </div>
        @endif
        @if ($photo)
            <div class="relative mb-2 inline-block">
                @if ($photo->isPreviewable())
                    <img src="{{ $photo->temporaryUrl() }}" alt="Gekozen foto" class="h-24 rounded-xl object-cover">
                @else
                    <div class="flex h-24 max-w-56 items-center gap-2 rounded-xl bg-panel px-3 text-sm text-slate-200">
                        <svg viewBox="0 0 24 24" class="h-6 w-6 shrink-0 text-muted" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/></svg>
                        <span class="truncate">{{ $photo->getClientOriginalName() }}</span>
                    </div>
                @endif
                <button type="button" wire:click="removePhoto" aria-label="Foto weghalen"
                        class="absolute -top-2 -right-2 flex h-7 w-7 items-center justify-center rounded-full bg-slate-700 text-white ring-2 ring-ink">✕</button>
            </div>
        @endif
        <div wire:loading.flex wire:target="photo" class="mb-2 items-center gap-2 text-sm text-muted">Foto laden…</div>

        {{-- @naam: kies wie je wilt noemen --}}
        <div x-show="matches().length" x-cloak class="absolute right-4 bottom-full left-4 mb-2 overflow-hidden rounded-2xl border border-slate-700 bg-panel shadow-2xl" role="listbox" aria-label="Iemand noemen">
            <template x-for="person in matches()" x-bind:key="person.username">
                <button type="button" x-on:mousedown.prevent x-on:click="pick(person, $refs.body)" role="option"
                        class="flex w-full items-center gap-2 border-t border-slate-700 px-4 py-2.5 text-left first:border-t-0 hover:bg-panel2">
                    <span class="font-semibold text-slate-100" x-text="person.name"></span>
                    <span class="text-sm text-muted" x-text="'@' + person.username"></span>
                </button>
            </template>
        </div>

        <div class="flex items-end gap-2">
            <button type="button" wire:click="openPollForm" @class(['flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-panel2 text-slate-300 hover:bg-slate-700', 'hidden' => $editingId]) aria-label="Poll maken" title="Poll maken">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 20V10M12 20V4M19 20v-7" stroke-linecap="round"/></svg>
            </button>
            <label @class(['flex h-11 w-11 shrink-0 cursor-pointer items-center justify-center rounded-full bg-panel2 text-slate-300 hover:bg-slate-700', 'hidden' => $editingId]) title="Foto toevoegen">
                <span class="sr-only">Foto toevoegen</span>
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <rect x="3" y="5" width="18" height="15" rx="3"/><circle cx="12" cy="12.5" r="3.5"/><path d="M8 5l1.5-2h5L16 5"/>
                </svg>
                <input type="file" wire:model="photo" accept="image/*" class="sr-only">
            </label>
            <label for="chat-body" class="sr-only">Bericht</label>
            <textarea id="chat-body" x-ref="body" wire:model="body" rows="1" maxlength="1000" placeholder="Typ een bericht"
                      x-on:input="check($el)" x-on:click="check($el)" x-on:keydown.escape="query = null"
                      x-on:keydown.enter="if (matches().length) { $event.preventDefault(); pick(matches()[0], $el) } else if (! $event.shiftKey && window.matchMedia('(pointer: fine)').matches) { $event.preventDefault(); $wire.send() }"
                      class="max-h-32 min-h-11 flex-1 resize-none rounded-2xl border border-slate-700 bg-panel px-4 py-2.5 text-slate-100 placeholder:text-muted focus:border-blue focus:outline-none"></textarea>
            <button type="submit" aria-label="Versturen" wire:loading.attr="disabled" wire:target="send,photo"
                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-blue text-white active:scale-95 disabled:opacity-60">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="currentColor"><path d="M3 20.5 21 12 3 3.5 3 10l12 2-12 2z"/></svg>
            </button>
        </div>

        <p class="mt-1.5 text-center text-xs text-muted">Typ <b class="text-slate-300">@</b> om iemand te noemen · houd een bericht ingedrukt om te reageren</p>
        @error('body') <p class="mt-2 text-sm text-red-400">{{ $message }}</p> @enderror
        @error('photo') <p class="mt-2 text-sm text-red-400">{{ $message }}</p> @enderror
        @error('message') <p class="mt-2 text-sm text-red-400">{{ $message }}</p> @enderror
    </form>

    {{-- Een poll maken --}}
    @if ($creatingPoll)
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="poll-title"
             x-on:keydown.escape.window="$wire.closePollForm()">
            <form wire:submit="createPoll" class="max-h-[85vh] w-full max-w-sm overflow-y-auto rounded-3xl border border-slate-700 bg-panel p-5 shadow-2xl">
                <h2 id="poll-title" class="text-lg font-bold">Poll maken</h2>

                <label for="poll-question" class="mt-4 mb-1 block text-sm font-semibold text-slate-300">Vraag</label>
                <input wire:model="pollQuestion" id="poll-question" type="text" maxlength="255" placeholder="Bijv. Welke avond spelen we?" autofocus
                       class="w-full rounded-2xl border border-slate-700 bg-panel2 px-4 py-3 text-slate-100 placeholder:text-muted focus:border-blue focus:outline-none">
                @error('pollQuestion') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror

                <p class="mt-4 mb-1 text-sm font-semibold text-slate-300">Keuzes</p>
                <div class="space-y-2">
                    @foreach ($pollOptions as $index => $option)
                        <div wire:key="poll-form-option-{{ $index }}" class="flex items-center gap-2">
                            <label for="poll-option-{{ $index }}" class="sr-only">Keuze {{ $index + 1 }}</label>
                            <input wire:model="pollOptions.{{ $index }}" id="poll-option-{{ $index }}" type="text" maxlength="100" placeholder="Keuze {{ $index + 1 }}"
                                   class="min-w-0 flex-1 rounded-2xl border border-slate-700 bg-panel2 px-4 py-2.5 text-slate-100 placeholder:text-muted focus:border-blue focus:outline-none">
                            @if (count($pollOptions) > ChatPoll::MIN_OPTIONS)
                                <button type="button" wire:click="removePollOption({{ $index }})" aria-label="Keuze {{ $index + 1 }} weghalen" title="Keuze weghalen"
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-panel2 text-muted transition hover:text-red-400 active:scale-90">
                                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </button>
                            @endif
                        </div>
                    @endforeach
                </div>
                @error('pollOptions') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
                @error('pollOptions.*') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
                @if (count($pollOptions) < ChatPoll::MAX_OPTIONS)
                    <button type="button" wire:click="addPollOption" class="mt-2 text-sm font-semibold text-blue">+ Keuze toevoegen</button>
                @endif

                <label class="mt-4 flex cursor-pointer items-center gap-3">
                    <input type="checkbox" wire:model="pollAllowsMultiple" class="checkbox">
                    <span class="text-sm font-semibold">Meerdere keuzes toestaan</span>
                </label>

                <div class="mt-5 grid grid-cols-2 gap-3">
                    <button type="button" wire:click="closePollForm" class="rounded-2xl bg-panel2 py-3 font-semibold text-slate-200 hover:bg-slate-700">Annuleren</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="createPoll" class="rounded-2xl bg-blue py-3 font-semibold text-white disabled:opacity-60">Plaatsen</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Bevestigen voordat je een bericht verwijdert --}}
    <div x-show="deleting" x-cloak x-transition.opacity x-on:keydown.escape.window="deleting = null"
         class="fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-4 sm:items-center"
         role="dialog" aria-modal="true" aria-labelledby="delete-title">
        <div x-on:click.outside="deleting = null" x-show="deleting" x-transition
             class="w-full max-w-sm rounded-3xl border border-slate-700 bg-panel p-5 shadow-2xl">
            <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-red-500/15 text-red-400">
                <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
            <h2 id="delete-title" class="text-center text-lg font-bold">Bericht verwijderen?</h2>
            <p class="mt-1 text-center text-sm text-muted">Het bericht verdwijnt voor iedereen. In de chat staat dan "Dit bericht is verwijderd".</p>
            <div class="mt-5 grid grid-cols-2 gap-3">
                <button type="button" x-on:click="deleting = null"
                        class="rounded-2xl bg-panel2 py-3 font-semibold text-slate-200 hover:bg-slate-700">Annuleren</button>
                <button type="button" x-on:click="$wire.deleteMessage(deleting); deleting = null"
                        class="rounded-2xl bg-red-500 py-3 font-semibold text-white hover:bg-red-600">Verwijderen</button>
            </div>
        </div>
    </div>

    {{-- Foto groot bekijken --}}
    <div x-show="viewer" x-cloak x-transition.opacity x-on:click="viewer = null" x-on:keydown.escape.window="viewer = null"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/90 p-4">
        <img x-bind:src="viewer" alt="Foto" class="max-h-full max-w-full rounded-xl">
        <button type="button" aria-label="Sluiten" class="absolute top-[max(1rem,env(safe-area-inset-top))] right-4 flex h-10 w-10 items-center justify-center rounded-full bg-white/15 text-xl text-white">✕</button>
    </div>
</main>
