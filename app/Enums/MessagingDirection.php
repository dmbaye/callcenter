<?php

namespace App\Enums;

enum MessagingDirection: string
{
    case Inbound = 'inbound';
    case Outbound = 'outbound';
}
