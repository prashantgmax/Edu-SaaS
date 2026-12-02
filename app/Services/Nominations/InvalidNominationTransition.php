<?php

namespace App\Services\Nominations;

use App\Enums\NominationStatus;
use LogicException;

final class InvalidNominationTransition extends LogicException
{
    public function __construct(NominationStatus $from, NominationStatus $to)
    {
        parent::__construct("A nomination cannot move from {$from->value} to {$to->value}.");
    }
}
