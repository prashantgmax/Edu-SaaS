<?php

namespace App\Services\Voting\Ballot;

use LogicException;

/**
 * BALLOT SIDE. The ballot box is not open for this.
 */
final class BallotBoxLocked extends LogicException {}
