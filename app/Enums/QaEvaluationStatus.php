<?php

namespace App\Enums;

enum QaEvaluationStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Acknowledged = 'acknowledged';
    case Disputed = 'disputed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Brouillon'),
            self::Submitted => __('Soumise'),
            self::Acknowledged => __('Accusée de réception'),
            self::Disputed => __('Contestée'),
        };
    }
}
