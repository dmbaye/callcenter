<?php

namespace App\Mail;

use App\Models\SavedReport;
use App\Models\Team;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ScheduledReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Team $team, public SavedReport $report) {}

    public function build(): self
    {
        $url = url('/'.$this->team->slug.'/reports/'.($this->report->report_type === 'crm' ? 'crm-outcomes' : $this->report->report_type));

        return $this->subject('Scheduled report: '.$this->report->name)
            ->html('<p>Your scheduled report <strong>'.e($this->report->name).'</strong> is ready.</p><p><a href="'.e($url).'">Open report</a></p>');
    }
}
