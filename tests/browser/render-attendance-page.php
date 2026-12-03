<?php

use App\Models\Employee;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$role = $argv[1] ?? 'owner';
$page = $argv[2] ?? 'overview';
$period = $argv[3] ?? 'month';
$from = $argv[4] ?? '';
$to = $argv[5] ?? '';
$attendanceId = $argv[6] ?? '42';
if (! in_array($role, ['owner', 'admin'], true)) {
    fwrite(STDERR, "Expected owner or admin role.\n");
    exit(2);
}

$user = new User(['username' => 'Attendance Browser Check', 'role' => $role]);
$user->setRelation('employee', new Employee(['full_name' => 'Attendance Browser Check']));
Auth::login($user, false);
request()->query->set('period', $period);
if ($from !== '') request()->query->set('from', $from);
if ($to !== '') request()->query->set('to', $to);

$view = match ($page) {
    'history' => 'reports.attendance.history',
    'detail' => 'reports.attendance.detail',
    default => 'reports.attendance.index',
};
$data = $page === 'detail' ? ['attendanceId' => $attendanceId] : [];
echo view($view, $data)->render();
