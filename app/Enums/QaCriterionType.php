<?php

namespace App\Enums;

enum QaCriterionType: string
{
    case Boolean = 'boolean';
    case Scale1To5 = 'scale_1_5';
    case MultipleChoice = 'multiple_choice';

    public function label(): string
    {
        return match ($this) {
            self::Boolean => __('Oui / Non'),
            self::Scale1To5 => __('Échelle 1-5'),
            self::MultipleChoice => __('Choix multiple'),
        };
    }
}
