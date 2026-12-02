<?php

namespace App\Enums;

enum TechnicianDutyStatus: string
{
    case OffDuty = 'off_duty';
    case Available = 'available';
    case Busy = 'busy';
    case OnBreak = 'on_break';

    public function label(): string
    {
        return match ($this) {
            self::OffDuty => 'Off Duty',
            self::Available => 'Available',
            self::Busy => 'Busy / On Job',
            self::OnBreak => 'On Break',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Busy => 'primary',
            self::OnBreak => 'warning',
            self::OffDuty => 'neutral',
        };
    }
}
