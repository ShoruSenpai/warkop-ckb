<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashierShift extends Model
{
    protected $table = 'cashier_shifts';

    protected $fillable = [
        'cashier_id',
        'employee_schedule_id',
        'schedule_name_snapshot',
        'schedule_date',
        'scheduled_start_time',
        'scheduled_end_time',
        'start_time',
        'end_time',
        'starting_cash',
        'ending_cash',
        'total_sales_cash',
        'total_sales_qris',
        'total_sales_transfer',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'cashier_id' => 'integer',
            'employee_schedule_id' => 'integer',
            'schedule_date' => 'immutable_date:Y-m-d',
            'scheduled_start_time' => 'string',
            'scheduled_end_time' => 'string',
            'start_time' => 'immutable_datetime',
            'end_time' => 'immutable_datetime',
            'starting_cash' => 'integer',
            'ending_cash' => 'integer',
            'total_sales_cash' => 'integer',
            'total_sales_qris' => 'integer',
            'total_sales_transfer' => 'integer',
        ];
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'cashier_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(EmployeeSchedule::class, 'employee_schedule_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'cashier_shift_id');
    }
}

