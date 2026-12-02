<?php

namespace App\Enums;

enum ServiceVisitStatus: string
{
    case Scheduled = 'scheduled';
    case EnRoute = 'en_route';
    case Arrived = 'arrived';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Incomplete = 'incomplete';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::EnRoute => 'En Route',
            self::Arrived => 'Arrived',
            self::InProgress => 'In Progress',
            self::Completed => 'Completed',
            self::Incomplete => 'Incomplete',
            self::Cancelled => 'Cancelled',
            self::NoShow => 'No Show',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Scheduled => 'info',
            self::EnRoute, self::Arrived, self::InProgress => 'primary',
            self::Completed => 'success',
            self::Incomplete, self::NoShow => 'warning',
            self::Cancelled => 'danger',
        };
    }

    /**
     * @return list<string>
     */
    public static function activeJobStatuses(): array
    {
        return [
            self::EnRoute->value,
            self::Arrived->value,
            self::InProgress->value,
        ];
    }
}
