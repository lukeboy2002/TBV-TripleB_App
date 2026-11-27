<?php

namespace App\Actions\Agenda;

use App\Enums\AttendanceStatus;
use App\Events\AgendaUpdated;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\User;

class SetAttendance
{
    /**
     * Legt vast of iemand komt, misschien komt of niet komt (één regel per persoon per event).
     */
    public function __invoke(Event $event, User $user, AttendanceStatus $status): EventAttendance
    {
        $attendance = EventAttendance::query()->updateOrCreate(
            ['event_id' => $event->id, 'user_id' => $user->id],
            ['status' => $status],
        );

        AgendaUpdated::dispatch($event->id);

        return $attendance;
    }
}
