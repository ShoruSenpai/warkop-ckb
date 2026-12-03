<?php

use App\Models\Employee;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;

require dirname(__DIR__, 2) . "/vendor/autoload.php";

$app = require dirname(__DIR__, 2) . "/bootstrap/app.php";
$app->make(Kernel::class)->bootstrap();

$user = new User([
    "username" => "Browser Owner",
    "email" => "owner@warkop.test",
    "role" => "owner",
]);
$user->setRelation(
    "employee",
    new Employee(["full_name" => "Browser Owner"]),
);
Auth::login($user, false);

echo view("users.index")->render();
