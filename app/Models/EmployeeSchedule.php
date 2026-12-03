<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeSchedule extends Model
{
    protected $table = "employee_schedules";

    protected $fillable = [
        "employee_id",
        "shift_name",
        "schedule_date",
        "start_time",
        "end_time",
    ];

    protected function casts(): array
    {
        return [
            "schedule_date" => "immutable_date:Y-m-d",
            // SQL TIME columns represent wall-clock values, not datetimes or instants.
            "start_time" => "string",
            "end_time" => "string",
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function cashierShifts(): HasMany
    {
        return $this->hasMany(CashierShift::class, "employee_schedule_id");
    }

    public function scopeForPeriod(
        Builder $query,
        CarbonInterface|string $from,
        CarbonInterface|string $to,
    ): Builder {
        return $query->whereBetween("schedule_date", [
            $from instanceof CarbonInterface ? $from->toDateString() : $from,
            $to instanceof CarbonInterface ? $to->toDateString() : $to,
        ]);
    }
}
