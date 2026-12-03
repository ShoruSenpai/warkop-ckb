<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductOptionGroup extends Model
{
    protected $table = 'product_option_groups';

    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'group_name',
        'is_required',
        'max_choices',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'is_required' => 'boolean',
            'max_choices' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(ProductOptionValue::class, 'option_group_id');
    }
}

