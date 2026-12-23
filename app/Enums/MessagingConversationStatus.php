<?php

namespace App\Enums;

enum MessagingConversationStatus: string
{
    case Open = 'open';
    case Pending = 'pending';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Ouverte'),
            self::Pending => __('En attente'),
            self::Closed => __('Fermée'),
        };
    }
}
