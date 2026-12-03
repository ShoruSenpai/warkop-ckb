<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreOperationSetting extends Model
{
    protected $table = 'store_operation_settings';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $fillable = [
        'id',
        'operation_mode',
        'manual_is_open',
        'open_time',
        'close_time',
        'force_closed_until',
        'force_close_reason',
        'force_closed_by_user_id',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'manual_is_open' => 'boolean',
            'open_time' => 'string',
            'close_time' => 'string',
            'force_closed_until' => 'immutable_datetime',
            'force_closed_by_user_id' => 'integer',
            'updated_by_user_id' => 'integer',
        ];
    }

    public function forceClosedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'force_closed_by_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}

