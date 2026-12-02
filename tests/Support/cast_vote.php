<?php

/*
| Child process for ConcurrentVotingTest: cast votes, open a voting session or
| close voting at a given moment. Refuses anything but the testing environment
| and a *_testing schema.
| Usage: php cast_vote.php <cast|open|advance> <electionId> <memberId> <token|stepUpId> <contest:option,...> <startAtMicrotime> [submissionKey]
*/

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$database = (string) config('database.connections.'.config('database.default').'.database');
if (! app()->environment('testing') || ! str_ends_with($database, '_testing')) {
    fwrite(STDERR, "refusing: environment/database is not a test database\n");
    exit(99);
}

[, $command, $electionId, $memberId, $secret, $choices, $startAt] = $argv;
$election = App\Models\Election::query()->findOrFail((int) $electionId);
$member = (int) $memberId > 0 ? App\Models\Member::query()->with('user')->findOrFail((int) $memberId) : null;
$paper = null;
if ($command === 'cast') {
    $pairs = [];
    foreach (explode(',', $choices) as $pair) {
        [$contest, $option] = explode(':', $pair);
        $pairs[(int) $contest] = (int) $option;
    }
    $paper = new App\Services\Voting\BallotPaper($pairs);
}
Illuminate\Support\Facades\DB::connection()->getPdo();

while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    if ($command === 'cast') {
        $references = app(App\Services\Voting\BallotCastService::class)->cast($election, $member, $member->user, $secret, $paper, $argv[7] ?? bin2hex(random_bytes(32)));
        echo 'OK '.count($references->references).($references->repeated ? ' again' : '');
    } elseif ($command === 'open') {
        app(App\Services\Voting\Voter\VotingSessionService::class)->open($member->user, $member, $election, App\Models\OtpVerification::query()->findOrFail((int) $secret));
        echo 'OK';
    } else {
        // Try to close until it is done, like the scheduler, only faster.
        $until = microtime(true) + 30;
        do {
            app(App\Services\Elections\ElectionLifecycle::class)->advance($election);
            usleep(2000);
        } while ($election->fresh()->status !== App\Enums\ElectionStatus::VotingClosed && microtime(true) < $until);
        echo 'CLOSED '.$election->fresh()->status->value;
    }
} catch (App\Services\Voting\VotingDenied $e) {
    echo 'DENIED '.$e->messageKey;
}
