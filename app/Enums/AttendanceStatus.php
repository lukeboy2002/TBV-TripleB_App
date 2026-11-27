<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Attending = 'attending';
    case NotAttending = 'not_attending';
    case Maybe = 'maybe';

    public function label(): string
    {
        return match ($this) {
            self::Attending => 'Ik kom',
            self::Maybe => 'Misschien',
            self::NotAttending => 'Ik kom niet',
        };
    }

    public function groupLabel(): string
    {
        return match ($this) {
            self::Attending => 'Komen',
            self::Maybe => 'Misschien',
            self::NotAttending => 'Komen niet',
        };
    }
}
