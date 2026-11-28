<?php

namespace App\Http\Controllers\Api\Employee;

use App\Http\Controllers\Controller;
use App\Http\Resources\Employee\ProfileResource;
use App\Models\Employee;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request): ProfileResource
    {
        $employee = Employee::query()
            ->with("user")
            ->where("user_id", $request->user()->getKey())
            ->firstOrFail();

        abort_unless($employee->is_active, 403, "Employee account is not active.");

        return (new ProfileResource($employee))->additional(["success" => true]);
    }
}
