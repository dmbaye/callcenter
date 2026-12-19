<?php

namespace App\Events;

use App\Models\QaEvaluation;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EvaluationSubmitted
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  list<string>  $failureReasons
     */
    public function __construct(
        public QaEvaluation $evaluation,
        public array $failureReasons = [],
    ) {}
}
