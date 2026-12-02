<?php

namespace App\Services\Voters;

use App\Models\VoterListVersion;

/**
 * From publication on every member sees their own entry — nobody else's and
 * no public list (BD-21, interim).
 */
final class PublishVoterListAction extends VoterListStep
{
    public const KEY = 'voter_list_publish';

    public const FROM = VoterListVersion::STATUS_APPROVED;

    public const TO = VoterListVersion::STATUS_PUBLISHED;

    public const STEP = 'published';
}
