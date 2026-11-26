<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Attending = 'attending';
    case NotAttending = 'not_attending';
    case Maybe = 'maybe';
}
