<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    use HasFactory;

    protected $table = "employees";

    protected $fillable = [
        "user_id",
        "employee_code",
        "full_name",
        "position",
        "phone_number",
        "is_active",
    ];

    protected $hidden = ["pin_code"];

    protected function casts(): array
    {
        return [
            "is_active" => "boolean",
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, "user_id");
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(EmployeeSchedule::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function replacementAttendances(): HasMany
    {
        return $this->hasMany(Attendance::class, "replacement_for_id");
    }

    public function cashierShifts(): HasMany
    {
        return $this->hasMany(CashierShift::class, "cashier_id");
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where("is_active", true);
    }
}
