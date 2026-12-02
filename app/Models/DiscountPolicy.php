<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiscountPolicy extends Model
{
    // Created by Collect Fees "Keep as monthly fee" (one per fee type); hidden from the normal policy dropdowns
    public const CUSTOM_CONCESSION = 'Custom Concession';

    public function scopeSelectable($query)
    {
        return $query->where('name', '!=', self::CUSTOM_CONCESSION);
    }

    protected $fillable = [
        'name',
        'category_id',
        'policy_type',
        'trigger_value',
        'discount_type',
        'discount_value',
        'fee_type_id',
        'status',
    ];

    protected $casts = [
        'discount_value' => 'decimal:2',
        'status'         => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(StudentCategory::class, 'category_id');
    }

    public function feeType()
    {
        return $this->belongsTo(FeeType::class);
    }

    public function studentDiscounts()
    {
        return $this->hasMany(StudentDiscount::class);
    }
}