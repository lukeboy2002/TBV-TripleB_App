<?php

use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mijn profiel: zelfde onderdelen, volgorde en teksten als op de website.
 */
new #[Title('Mijn profiel')] class extends Component
{
    //
};
?>

<main class="space-y-4 px-4">
    <h1 class="text-2xl font-black tracking-tight">Mijn profiel</h1>

    <livewire:profile.photo />
    <livewire:profile.details />
    <livewire:profile.notifications />
    <livewire:profile.password />
    <livewire:profile.two-factor />
    <livewire:passkey-manager />
    <livewire:profile.sessions />
    <livewire:profile.delete />
</main>
