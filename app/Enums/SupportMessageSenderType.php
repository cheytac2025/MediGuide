<?php

namespace App\Enums;

enum SupportMessageSenderType: string
{
    case Patient = 'patient';
    case Admin = 'admin';
    case Ai = 'ai';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Patient => 'Patient',
            self::Admin => 'Administrator',
            self::Ai => 'Claude AI',
            self::System => 'System',
        };
    }
}
