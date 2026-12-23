<?php

namespace App\Enums;

enum MessagingChannelType: string
{
    case FacebookPage = 'facebook_page';
    case Instagram = 'instagram';
    case WhatsApp = 'whatsapp';
    case XDirectMessage = 'x_dm';

    public function label(): string
    {
        return match ($this) {
            self::FacebookPage => 'Facebook Page',
            self::Instagram => 'Instagram',
            self::WhatsApp => 'WhatsApp',
            self::XDirectMessage => 'X DM',
        };
    }
}
