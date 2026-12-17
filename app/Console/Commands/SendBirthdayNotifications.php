<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\BirthdayToday;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

#[Signature('tripleb:birthdays')]
#[Description('Stuurt een melding op de telefoon voor wie er vandaag jarig is (elke ochtend om 9:00).')]
class SendBirthdayNotifications extends Command
{
    public function handle(): int
    {
        $people = User::query()->appUsers()->with('profile')->get();
        $recipients = User::query()->appUsers()->whereHas('pushSubscriptions')->get()
            ->filter(fn (User $user): bool => $user->wantsPush('birthdays'));

        $birthdayPeople = $people->filter(fn (User $user): bool => (bool) $user->profile?->nextBirthday()?->isToday());

        foreach ($birthdayPeople as $birthdayPerson) {
            Notification::send($recipients, new BirthdayToday($birthdayPerson));
            $this->info($birthdayPerson->displayName().' is vandaag jarig.');
        }

        return self::SUCCESS;
    }
}
