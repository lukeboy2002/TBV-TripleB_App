<?php

namespace App\Actions\Agenda;

use App\Enums\AttendanceStatus;
use App\Events\AgendaUpdated;
use App\Models\Event;
use App\Models\User;
use App\Notifications\EventInvitation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class CreateEvent
{
    public function __construct(private SetAttendance $setAttendance) {}

    /**
     * Maakt een uitnodiging. De maker komt zelf, alle andere spelers krijgen een uitnodiging.
     *
     * @param  array{title: string, date: Carbon, end_date: Carbon|null, description: string|null, body: string|null}  $details
     */
    public function __invoke(User $creator, array $details): Event
    {
        $event = DB::transaction(function () use ($creator, $details): Event {
            $event = Event::create([
                'user_id' => $creator->id,
                'title' => $details['title'],
                'slug' => Event::uniqueSlugFor($details['title']),
                'description' => $details['description'],
                'body' => $this->toHtml($details['body'] ?? ''),
                'date' => $details['date'],
                'end_date' => $details['end_date'],
                'private' => true,
            ]);

            ($this->setAttendance)($event, $creator, AttendanceStatus::Attending);

            return $event;
        });

        $invitees = User::query()->players()->whereKeyNot($creator->id)->get();
        Notification::send($invitees, new EventInvitation($event, $creator));

        AgendaUpdated::dispatch($event->id);

        return $event;
    }

    /**
     * De website verwacht HTML in "body"; gewone tekst wordt alinea's.
     */
    private function toHtml(string $text): string
    {
        $paragraphs = preg_split('/\R{2,}/', trim($text)) ?: [];

        return collect($paragraphs)
            ->filter()
            ->map(fn (string $paragraph): string => '<p>'.nl2br(e(trim($paragraph)), false).'</p>')
            ->implode('');
    }
}
