<?php

use App\Models\User;
use App\Notifications\BirthdayToday;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

test('in the morning the birthday person is congratulated and the others hear who has a birthday', function () {
    Notification::fake();
    $this->travelTo(Carbon::create(2027, 4, 20, 9));
    $guus = User::factory()->player()->create(['username' => 'guus']);
    $guus->profile()->create(['birthday_day' => 20, 'birthday_month' => 4]);
    $albert = User::factory()->player()->create(['username' => 'albert']);
    $albert->profile()->create(['birthday_day' => 3, 'birthday_month' => 12]);
    $withoutNotifications = User::factory()->player()->create();
    foreach ([$guus, $albert] as $index => $user) {
        $user->updatePushSubscription("https://push.example.com/{$index}", 'sleutel', 'geheim', 'aes128gcm');
    }

    $this->artisan('tripleb:birthdays')->expectsOutput('Guus is vandaag jarig.')->assertSuccessful();

    Notification::assertSentTo($guus, BirthdayToday::class, fn (BirthdayToday $notification): bool => $notification->toWebPush($guus, $notification)->toArray()['title'] === 'Gefeliciteerd, Guus!');
    Notification::assertSentTo($albert, BirthdayToday::class, fn (BirthdayToday $notification): bool => $notification->toWebPush($albert, $notification)->toArray()['title'] === 'Guus is vandaag jarig');
    Notification::assertNotSentTo($withoutNotifications, BirthdayToday::class);
    Notification::assertSentTimes(BirthdayToday::class, 2);
});

test('no notifications on a day without birthdays', function () {
    Notification::fake();
    $this->travelTo(Carbon::create(2027, 4, 21, 9));
    $guus = User::factory()->player()->create();
    $guus->profile()->create(['birthday_day' => 20, 'birthday_month' => 4]);
    $guus->updatePushSubscription('https://push.example.com/1', 'sleutel', 'geheim', 'aes128gcm');

    $this->artisan('tripleb:birthdays')->assertSuccessful();

    Notification::assertNothingSent();
});

test('someone with birthday notifications off does not get them', function () {
    Notification::fake();
    $this->travelTo(Carbon::create(2027, 4, 20, 9));
    User::factory()->player()->create()->profile()->create(['birthday_day' => 20, 'birthday_month' => 4]);
    $other = User::factory()->player()->create(['push_preferences' => ['chat' => true, 'mentions' => true, 'birthdays' => false]]);
    $other->updatePushSubscription('https://push.example.com/1', 'sleutel', 'geheim', 'aes128gcm');

    $this->artisan('tripleb:birthdays')->assertSuccessful();

    Notification::assertNothingSent();
});
