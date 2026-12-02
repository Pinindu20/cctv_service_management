<?php

namespace App\Enums;

enum AssetStatus: string
{
    case Active = 'active';
    case Faulty = 'faulty';
    case UnderRepair = 'under_repair';
    case Decommissioned = 'decommissioned';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Faulty => 'Faulty',
            self::UnderRepair => 'Under Repair',
            self::Decommissioned => 'Decommissioned',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Faulty => 'danger',
            self::UnderRepair => 'warning',
            self::Decommissioned => 'neutral',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
