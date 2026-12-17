<?php

use App\Actions\Push\SavePushSubscription;
use Livewire\Component;

/**
 * Vraagt één keer per toestel of je meldingen wilt. Staat bovenaan elke pagina zolang je nog niet gekozen hebt.
 */
new class extends Component
{
    /**
     * @param  array<mixed>  $subscription
     */
    public function savePushSubscription(array $subscription, SavePushSubscription $savePushSubscription): void
    {
        $savePushSubscription(auth()->user(), $subscription);
    }

    public function removePushSubscription(string $endpoint): void
    {
        auth()->user()->deletePushSubscription($endpoint);
    }
};
?>

<div x-data="pushToggle(@js(config('webpush.vapid.public_key')), $wire)">
    <div x-show="canAsk" x-cloak x-transition class="mx-4 mb-4 flex items-center gap-3 rounded-3xl border border-blue/40 bg-blue/10 p-4">
        <svg class="h-6 w-6 shrink-0 text-blue" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9" stroke-linejoin="round"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" stroke-linecap="round"/></svg>
        <div class="min-w-0 flex-1">
            <p class="font-bold">Meldingen aanzetten?</p>
            <p class="text-xs text-muted">Voor nieuwe chatberichten en verjaardagen. Aanpassen kan in je profiel.</p>
        </div>
        <div class="flex shrink-0 flex-col gap-1.5">
            <button type="button" x-on:click="toggle()" x-bind:disabled="busy" class="rounded-xl bg-blue px-3 py-1.5 text-sm font-bold text-white disabled:opacity-60">Aanzetten</button>
            <button type="button" x-on:click="notNow()" class="text-xs font-semibold text-muted hover:text-slate-200">Niet nu</button>
        </div>
    </div>
</div>
