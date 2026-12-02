<?php

/*
| Child process for ConcurrentDecisionTest: submit, approve or reject at a
| given moment. Refuses anything but the testing environment and a *_testing
| schema.
| Usage: php decide_approval.php <submit|approve|reject> <requestOrElectionId> <userId> <startAtMicrotime>
*/

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$database = (string) config('database.connections.'.config('database.default').'.database');
if (! app()->environment('testing') || ! str_ends_with($database, '_testing')) {
    fwrite(STDERR, "refusing: environment/database is not a test database\n");
    exit(99);
}

$action = new Tests\Support\RenameElectionAction;
app(App\Services\Approvals\ApprovalActions::class)->register($action);
$service = app(App\Services\Approvals\ApprovalService::class);
$user = App\Models\User::query()->findOrFail((int) $argv[3]);

while (microtime(true) < (float) $argv[4]) {
    usleep(1000);
}

try {
    if ($argv[1] === 'submit') {
        $service->submit('voter_list_freeze', App\Models\Election::query()->findOrFail((int) $argv[2]), ['name_en' => 'New '.$user->id], 'Parallel', $user);
    } else {
        $service->{$argv[1]}(App\Models\ApprovalRequest::query()->findOrFail((int) $argv[2]), $user, 'Parallel '.$argv[1]);
    }
    echo 'OK '.count($action->executions);
} catch (App\Services\Admin\AdminActionDenied $e) {
    echo 'DENIED '.$e->messageKey;
}
