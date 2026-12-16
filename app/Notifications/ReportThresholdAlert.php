<?php

namespace App\Notifications;

use App\Models\Team;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ReportThresholdAlert extends Notification
{
    use Queueable;

    /**
     * @param  list<string>  $messages
     */
    public function __construct(public Team $team, public array $messages) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Reporting alert',
            'team' => $this->team->name,
            'team_slug' => $this->team->slug,
            'messages' => $this->messages,
        ];
    }
}
