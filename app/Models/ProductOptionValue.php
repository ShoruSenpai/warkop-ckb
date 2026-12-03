<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductOptionValue extends Model
{
    protected $table = 'product_option_values';

    public $timestamps = false;

    protected $fillable = [
        'option_group_id',
        'option_name',
        'extra_price',
    ];

    protected function casts(): array
    {
        return [
            'option_group_id' => 'integer',
            'extra_price' => 'integer',
        ];
    }

    public function optionGroup(): BelongsTo
    {
        return $this->belongsTo(ProductOptionGroup::class, 'option_group_id');
    }
}

