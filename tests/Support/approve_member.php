<?php

/*
| Child process for ConcurrentApprovalTest: approve one application at a given
| moment. Refuses anything but the testing environment and a *_testing schema.
| Usage: php approve_member.php <memberId> <adminUserId> <startAtMicrotime>
*/

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$database = (string) config('database.connections.'.config('database.default').'.database');
if (! app()->environment('testing') || ! str_ends_with($database, '_testing')) {
    fwrite(STDERR, "refusing: environment/database is not a test database\n");
    exit(99);
}

// Notifications have their own tests; rendering mail here would only make the
// processes race to compile the same Blade view (fails on Windows).
Illuminate\Support\Facades\Notification::fake();

$member = App\Models\Member::query()->findOrFail((int) $argv[1]);
$admin = App\Models\User::query()->findOrFail((int) $argv[2]);

while (microtime(true) < (float) $argv[3]) {
    usleep(1000);
}

try {
    app(App\Services\Membership\VerificationService::class)->approve($member, $admin);
    echo 'OK '.App\Models\Member::query()->whereKey($member->id)->value('membership_id');
} catch (App\Services\Admin\AdminActionDenied $e) {
    echo 'DENIED '.$e->messageKey;
}
