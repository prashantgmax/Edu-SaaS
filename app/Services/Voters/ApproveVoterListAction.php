<?php

namespace App\Services\Voters;

use App\Models\VoterListVersion;

final class ApproveVoterListAction extends VoterListStep
{
    public const KEY = 'voter_list_approve';

    public const FROM = VoterListVersion::STATUS_DRAFT;

    public const TO = VoterListVersion::STATUS_APPROVED;

    public const STEP = 'approved';
}
