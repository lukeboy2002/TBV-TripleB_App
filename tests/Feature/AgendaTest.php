<?php

use App\Actions\Agenda\CreateEvent;
use App\Actions\Agenda\SetAttendance;
use App\Enums\AttendanceStatus;
use App\Events\AgendaUpdated;
use App\Models\Event;
use App\Models\Profile;
use App\Models\User;
use App\Notifications\EventInvitation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/**
 * @return array{title: string, date: Carbon, end_date: null, description: string|null, body: string|null}
 */
function eventDetails(string $title = 'Biljartavond'): array
{
    return ['title' => $title, 'date' => now()->addWeek(), 'end_date' => null, 'description' => 'Bij De Klok', 'body' => null];
}

test('a player can send an invitation from the app', function () {
    Notification::fake();
    $creator = User::factory()->player()->create();

    Livewire::actingAs($creator)->test('pages::agenda.create')
        ->set('title', 'Biljartavond De Klok')
        ->set('date', now()->addDays(3)->format('Y-m-d\TH:i'))
        ->set('description', 'Om half acht')
        ->set('body', "Neem je eigen keu mee.\n\nTot dan!")
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('agenda.show', 'biljartavond-de-klok'));

    $event = Event::query()->sole();
    expect($event->user_id)->toBe($creator->id)
        ->and($event->private)->toBeTrue()
        ->and($event->body)->toBe('<p>Neem je eigen keu mee.</p><p>Tot dan!</p>');
});

test('all other players get an invitation, the creator and the admin do not', function () {
    Notification::fake();
    $creator = User::factory()->player()->create();
    $others = User::factory()->player()->count(3)->create();
    $admin = User::factory()->player('admin')->create();
    $banned = User::factory()->banned()->player()->create();

    $event = app(CreateEvent::class)($creator, eventDetails());

    Notification::assertSentTo($others, EventInvitation::class, fn (EventInvitation $notification) => $notification->event->is($event));
    Notification::assertNotSentTo([$creator, $admin, $banned], EventInvitation::class);
});

test('the invitation mail links to the event in the app', function () {
    $creator = User::factory()->player()->create(['username' => 'antoine']);
    $invitee = User::factory()->player()->create();
    $event = Event::factory()->create(['title' => 'Biljartavond', 'user_id' => $creator->id]);

    $mail = (new EventInvitation($event, $creator))->toMail($invitee);

    expect($mail->subject)->toBe('Uitnodiging: Biljartavond')
        ->and($mail->actionUrl)->toBe(route('agenda.show', $event))
        ->and(implode(' ', $mail->introLines))->toContain('Antoine nodigt je uit');
});

test('the creator is attending straight away', function () {
    Notification::fake();
    $creator = User::factory()->player()->create();

    $event = app(CreateEvent::class)($creator, eventDetails());

    expect($event->attendances()->sole()->status)->toBe(AttendanceStatus::Attending);
});

test('slugs stay unique like on the website', function () {
    Notification::fake();
    $creator = User::factory()->player()->create();

    $first = app(CreateEvent::class)($creator, eventDetails('Biljartavond'));
    $second = app(CreateEvent::class)($creator, eventDetails('Biljartavond'));

    expect($first->slug)->toBe('biljartavond')->and($second->slug)->toBe('biljartavond-1');
});

test('an invitation needs a title and a date in the future', function () {
    $creator = User::factory()->player()->create();

    Livewire::actingAs($creator)->test('pages::agenda.create')
        ->set('title', '')
        ->set('date', now()->subDay()->format('Y-m-d\TH:i'))
        ->call('save')
        ->assertHasErrors(['title', 'date']);
});

test('players can say whether they are coming and change their mind', function () {
    $event = Event::factory()->create();
    $player = User::factory()->player()->create();

    $page = Livewire::actingAs($player)->test('pages::agenda.show', ['event' => $event])
        ->assertSee('Nog niet gereageerd')
        ->call('respond', 'attending')
        ->assertSeeText('Komen (1)');

    $page->call('respond', 'not_attending')->assertSeeText('Komen niet (1)');

    expect($event->attendances()->sole())
        ->user_id->toBe($player->id)
        ->status->toBe(AttendanceStatus::NotAttending);
});

test('an unknown attendance status is rejected', function () {
    $event = Event::factory()->create();
    $player = User::factory()->player()->create();

    Livewire::actingAs($player)->test('pages::agenda.show', ['event' => $event])->call('respond', 'yes');
})->throws(ValueError::class);

test('attendance changes are broadcast so other screens update', function () {
    Illuminate\Support\Facades\Event::fake([AgendaUpdated::class]);
    $event = Event::factory()->create();

    app(SetAttendance::class)($event, User::factory()->player()->create(), AttendanceStatus::Maybe);

    Illuminate\Support\Facades\Event::assertDispatched(AgendaUpdated::class, fn (AgendaUpdated $broadcast) => $broadcast->eventId === $event->id);
});

test('the agenda lists upcoming events with my answer', function () {
    $player = User::factory()->player()->create();
    $upcoming = Event::factory()->create(['title' => 'Komende avond']);
    Event::factory()->create(['title' => 'Oude avond', 'date' => now()->subWeek()]);
    app(SetAttendance::class)($upcoming, $player, AttendanceStatus::Maybe);

    Livewire::actingAs($player)->test('pages::agenda.index')
        ->assertSee('Komende avond')
        ->assertSee('Misschien')
        ->assertDontSee('Oude avond');
});

test('event text from the website is shown without scripts', function () {
    $event = Event::factory()->create(['body' => '<p onclick="alert(1)">Hallo <strong>allemaal</strong></p><script>alert(2)</script>']);

    expect($event->safeBody())->toBe('<p>Hallo <strong>allemaal</strong></p>alert(2)');
});

test('the agenda pages open for players', function (string $routeName) {
    $player = User::factory()->player()->create();
    $event = Event::factory()->create();

    $this->actingAs($player)->get(route($routeName, $routeName === 'agenda.show' ? $event : []))->assertOk();
})->with(['agenda.index', 'agenda.create', 'agenda.show']);

test('the invitation mail is in Dutch', function () {
    $creator = User::factory()->player()->create();
    $event = Event::factory()->create(['user_id' => $creator->id]);

    $html = (string) (new EventInvitation($event, $creator))->toMail($creator)->render();

    expect($html)->toContain('Werkt de knop')->not->toContain('having trouble');
});

test('the agenda shows how many come, maybe come, do not come and have not answered', function () {
    $players = User::factory()->player()->count(6)->create();
    $event = Event::factory()->create(['user_id' => $players[0]->id]);
    app(SetAttendance::class)($event, $players[0], AttendanceStatus::Attending);
    app(SetAttendance::class)($event, $players[1], AttendanceStatus::Attending);
    app(SetAttendance::class)($event, $players[2], AttendanceStatus::Maybe);
    app(SetAttendance::class)($event, $players[3], AttendanceStatus::NotAttending);

    Livewire::actingAs($players[0])->test('pages::agenda.index')
        ->assertSeeText('✓ 2 komen')
        ->assertSeeText('? 1 misschien')
        ->assertSeeText('✕ 1 niet')
        ->assertSeeText('… 2 open');
});

test('the agenda tab shows how many upcoming invitations I still have to answer', function () {
    $player = User::factory()->player()->create();
    $answered = Event::factory()->create();
    Event::factory()->count(2)->create();
    Event::factory()->create(['date' => now()->subWeek()]);
    app(SetAttendance::class)($answered, $player, AttendanceStatus::NotAttending);

    expect($player->unansweredEventsCount())->toBe(2);

    Livewire::actingAs($player)->test('agenda-badge')->assertSeeText('2');
});

test('the badge goes down after answering', function () {
    $player = User::factory()->player()->create();
    $event = Event::factory()->create();

    $badge = Livewire::actingAs($player)->test('agenda-badge')->assertSeeText('1');

    Livewire::actingAs($player)->test('pages::agenda.show', ['event' => $event])
        ->call('respond', 'maybe')
        ->assertDispatched('attendance-updated');

    $badge->call('refreshCount')->assertDontSeeText('1');
});

test('the admin never gets a badge', function () {
    $admin = User::factory()->player('admin')->create();
    Event::factory()->create();

    expect($admin->unansweredEventsCount())->toBe(0);
});

test('upcoming birthdays are shown in the agenda between the events', function () {
    $this->travelTo(Carbon::create(2027, 4, 15, 12));
    $player = User::factory()->player()->create(['username' => 'antoine']);
    User::factory()->player()->create(['username' => 'guus'])->profile()->create(['birthday_day' => 20, 'birthday_month' => 4]);
    User::factory()->player()->create(['username' => 'albert'])->profile()->create(['birthday_day' => 3, 'birthday_month' => 12]);
    Event::factory()->create(['title' => 'Biljartavond', 'date' => Carbon::create(2027, 4, 18, 20)]);

    Livewire::actingAs($player)->test('pages::agenda.index')
        ->assertSeeInOrder(['Biljartavond', 'Guus is jarig'])
        ->assertDontSee('Albert is jarig');
});

test('a birthday on 29 February is on 28 February in an ordinary year, and today counts', function () {
    $profile = new Profile(['birthday_day' => 29, 'birthday_month' => 2]);

    expect($profile->nextBirthday(Carbon::create(2027, 1, 10))->toDateString())->toBe('2027-02-28')
        ->and($profile->nextBirthday(Carbon::create(2028, 2, 29, 18))->toDateString())->toBe('2028-02-29')
        ->and($profile->nextBirthday(Carbon::create(2027, 3, 1))->toDateString())->toBe('2028-02-29')
        ->and((new Profile)->nextBirthday())->toBeNull();
});
