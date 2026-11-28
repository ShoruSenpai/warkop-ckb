<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    protected $table = "attendances";

    protected $fillable = [
        "employee_id",
        "replacement_for_id",
        "attendance_type",
        "attendance_date",
        "clock_in",
        "clock_out",
        "latitude",
        "longitude",
        "selfie_image_url",
        "status",
        "is_verified_by_admin",
        "notes",
    ];

    protected $hidden = [
        "employee_id",
        "replacement_for_id",
    ];

    protected function casts(): array
    {
        return [
            "attendance_date" => "immutable_date:Y-m-d",
            "clock_in" => "immutable_datetime",
            "clock_out" => "immutable_datetime",
            "latitude" => "decimal:8",
            "longitude" => "decimal:8",
            "is_verified_by_admin" => "boolean",
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function replacementFor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, "replacement_for_id");
    }
}
