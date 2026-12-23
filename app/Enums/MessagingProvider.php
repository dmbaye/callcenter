<?php

namespace App\Enums;

enum MessagingProvider: string
{
    case Meta = 'meta';
    case X = 'x';

    public function label(): string
    {
        return match ($this) {
            self::Meta => 'Meta',
            self::X => 'X',
        };
    }
}
