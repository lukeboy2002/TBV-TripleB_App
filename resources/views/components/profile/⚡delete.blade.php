<?php
use App\Actions\Players\RemoveProfilePhoto;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Profiel, onderdeel Account verwijderen. Je wedstrijden en antwoorden in de agenda gaan mee.
 * Zelfde onderdeel en teksten als op de website.
 */
new class extends Component
{
    public bool $confirming = false;

    public string $password = '';

    public function ask(): void
    {
        $this->confirming = true;
        $this->reset('password');
        $this->resetErrorBag();
    }

    public function cancel(): void
    {
        $this->reset('confirming', 'password');
        $this->resetErrorBag();
    }

    public function deleteAccount(RemoveProfilePhoto $removeProfilePhoto): void
    {
        $this->resetErrorBag();

        /** @var User $user */
        $user = Auth::user();

        if (! Hash::check($this->password, $user->password)) {
            throw ValidationException::withMessages(['password' => 'Dit wachtwoord klopt niet.']);
        }

        // Alleen een eigen foto weggooien, nooit de standaardfoto in members/.
        $removeProfilePhoto($user);

        // Eerst uitloggen: uitloggen slaat de gebruiker op en zou hem anders opnieuw aanmaken.
        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();

        // Rollen en tokens van de site hangen niet met een foreign key aan de gebruiker.
        DB::table('model_has_roles')->where('model_type', 'user')->where('model_id', $user->id)->delete();
        if (Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->whereIn('tokenable_type', ['user', User::class])->delete();
        }
        $user->delete();

        $this->redirectRoute('login');
    }
};
?>

<section class="rounded-3xl border border-red-500/30 bg-panel/90 p-4">
    <h2 class="font-bold">Account verwijderen</h2>
    <p class="text-xs text-muted">Je account verdwijnt van de site en uit de app, met je wedstrijden, punten en antwoorden in de agenda. Dit kan niet ongedaan worden.</p>

    @if ($confirming)
        <form wire:submit="deleteAccount" class="mt-3 space-y-3 rounded-2xl border border-red-500/30 bg-red-500/10 p-4">
            <p class="text-sm text-slate-100">Weet je het zeker? Bevestig met je wachtwoord.</p>
            @include('partials.password-input', ['id' => 'delete-password', 'model' => 'password', 'label' => 'Wachtwoord', 'autocomplete' => 'current-password'])
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" wire:click="cancel" class="rounded-2xl border border-slate-700 bg-panel2 px-5 py-3 text-sm font-bold text-slate-200 hover:bg-slate-700">Annuleren</button>
                <button type="submit" class="rounded-2xl bg-red-500 px-5 py-3 text-sm font-bold text-white hover:bg-red-400">Account definitief verwijderen</button>
            </div>
        </form>
    @else
        <div class="mt-3 flex justify-end">
            <button type="button" wire:click="ask" class="rounded-2xl px-5 py-3 text-sm font-bold text-red-400 hover:bg-red-500/10">Account verwijderen</button>
        </div>
    @endif
</section>
