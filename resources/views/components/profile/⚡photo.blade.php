<?php

use App\Actions\Players\ChangeProfilePhoto;
use App\Actions\Players\RemoveProfilePhoto;
use App\Models\User;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Profiel, onderdeel Foto: eigen foto kiezen of terug naar de standaardfoto (members/…).
 * Zelfde onderdeel en teksten als op de website.
 */
new class extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $photo = null;

    /**
     * Zodra een foto gekozen is, wordt hij meteen je nieuwe profielfoto.
     */
    public function updatedPhoto(ChangeProfilePhoto $changeProfilePhoto): void
    {
        $this->validate([
            'photo' => ['required', 'image', 'max:12288'],
        ], [
            'photo.image' => 'Dit is geen foto.',
            'photo.max' => 'De foto is te groot (max. 12 MB).',
        ]);

        $changeProfilePhoto($this->user(), $this->photo);

        $this->reset('photo');
    }

    /**
     * Terug naar de standaardfoto van de site.
     */
    public function removePhoto(RemoveProfilePhoto $removeProfilePhoto): void
    {
        $removeProfilePhoto($this->user());
    }

    private function user(): User
    {
        /** @var User */
        return User::query()->with('profile')->findOrFail(auth()->id());
    }

    public function with(): array
    {
        return ['user' => $this->user()];
    }
};
?>

<section class="pool-felt overflow-hidden rounded-3xl border border-slate-700/80 p-5 shadow-xl">
    <div class="flex items-center gap-4">
        <x-avatar :user="$user" size="h-20 w-20" class="border-2 border-white/30 object-top" />
        <div class="min-w-0">
            <h2 class="truncate text-2xl font-black tracking-tight">{{ $user->displayName() }}</h2>
            <p class="truncate text-sm text-slate-200">{{ $user->name }}@if ($user->profile?->city) · {{ $user->profile->city }}@endif</p>
        </div>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2">
        <label class="cursor-pointer rounded-full bg-white/15 px-4 py-2 text-sm font-semibold hover:bg-white/25">
            <span wire:loading.remove wire:target="photo">📷 Foto wijzigen</span>
            <span wire:loading wire:target="photo">Foto opslaan…</span>
            <input type="file" accept="image/*" wire:model="photo" class="sr-only">
        </label>
        @if ($user->profile_photo_path)
            <button type="button" wire:click="removePhoto" wire:confirm="Je eigen foto verwijderen en de standaardfoto terugzetten?"
                    class="rounded-full px-4 py-2 text-sm font-semibold text-slate-200 hover:bg-white/10">Standaardfoto terugzetten</button>
        @endif
    </div>
    @error('photo')
        <p class="mt-2 text-sm text-red-300">{{ $message }}</p>
    @enderror
</section>
