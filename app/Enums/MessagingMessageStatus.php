<?php

namespace App\Enums;

enum MessagingMessageStatus: string
{
    case Received = 'received';
    case Pending = 'pending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';
}
