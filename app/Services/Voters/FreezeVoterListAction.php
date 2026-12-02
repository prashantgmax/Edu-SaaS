<?php

namespace App\Services\Voters;

use App\Models\VoterListVersion;

/**
 * Voting uses only the frozen version (SRS §10). Afterwards only an amendment
 * makes a new one.
 */
final class FreezeVoterListAction extends VoterListStep
{
    public const KEY = 'voter_list_freeze';

    public const FROM = VoterListVersion::STATUS_PUBLISHED;

    public const TO = VoterListVersion::STATUS_FROZEN;

    public const STEP = 'frozen';
}
