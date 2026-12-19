<?php

namespace App\Events;

use App\Models\QaEvaluation;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EvaluationDisputed
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public QaEvaluation $evaluation) {}
}
