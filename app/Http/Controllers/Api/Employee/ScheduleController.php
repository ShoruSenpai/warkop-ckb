<?php

namespace App\Http\Controllers\Api\Employee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employee\ScheduleIndexRequest;
use App\Http\Resources\Employee\ScheduleResource;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ScheduleController extends Controller
{
    public function today(Request $request): AnonymousResourceCollection
    {
        $employee = $this->activeEmployee($request);
        $today = CarbonImmutable::now("Asia/Jakarta")->toDateString();
        $schedules = $employee->schedules()
            ->whereDate("schedule_date", $today)
            ->orderBy("start_time")
            ->get();

        return ScheduleResource::collection($schedules)->additional(["success" => true]);
    }

    public function index(ScheduleIndexRequest $request): AnonymousResourceCollection
    {
        $employee = $this->activeEmployee($request);
        $filters = $request->validated();
        $query = $employee->schedules()->orderByDesc("schedule_date")->orderBy("start_time");

        if (isset($filters["from"])) {
            $query->where("schedule_date", ">=", $filters["from"]);
        }

        if (isset($filters["to"])) {
            $query->where("schedule_date", "<=", $filters["to"]);
        }

        $schedules = $query->paginate($filters["per_page"] ?? 15)->withQueryString();

        return ScheduleResource::collection($schedules)->additional(["success" => true]);
    }

    public function show(Request $request, string $schedule): ScheduleResource
    {
        $record = $this->activeEmployee($request)->schedules()->findOrFail($schedule);

        return (new ScheduleResource($record))->additional(["success" => true]);
    }

    private function activeEmployee(Request $request): Employee
    {
        return Employee::query()
            ->active()
            ->where("user_id", $request->user()->getKey())
            ->firstOrFail();
    }
}
