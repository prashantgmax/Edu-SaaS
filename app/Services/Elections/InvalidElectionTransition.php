<?php

namespace App\Services\Elections;

use App\Enums\ElectionStatus;
use LogicException;

final class InvalidElectionTransition extends LogicException
{
    public function __construct(ElectionStatus $from, ElectionStatus $to)
    {
        parent::__construct("An election cannot move from {$from->value} to {$to->value}.");
    }
}
