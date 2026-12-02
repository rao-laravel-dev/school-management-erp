<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentFees extends Model
{
    protected $fillable = [
        'fee_structure_id',
        'fee_assignment_id',
        'student_id',
        'fee_type_id',
        'amount',
        'discount',      // 🔥 add
        'paid_amount',
        'due_date',
        'period',
        'status',
    ];

    protected $casts = [
        'amount'      => 'decimal:2',
        'discount'    => 'decimal:2',   // 🔥 add
        'paid_amount' => 'decimal:2',
        'due_date'    => 'date',
        'status'      => 'string',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function feeType()
    {
        return $this->belongsTo(FeeType::class);
    }

    public function feeStructure()
    {
        return $this->belongsTo(FeeStructure::class);
    }

    public function feeAssignment()
    {
        return $this->belongsTo(FeeAssignment::class, 'fee_assignment_id');
    }

    public function fines()
    {
        return $this->hasMany(StudentFeeFine::class, 'student_fee_id');
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class, 'student_fee_id'); // apne actual FK name se match karo
    }

    // Concession given at collection (SUM of transactions.discount). Uses withSum 'concession_sum' when loaded, else transactions / query
    public function getConcessionTotalAttribute(): float
    {
        if (array_key_exists('concession_sum', $this->attributes)) {
            return (float) $this->attributes['concession_sum'];
        }

        return (float) ($this->relationLoaded('transactions')
            ? $this->transactions->sum('discount')
            : $this->transactions()->sum('discount'));
    }

    // paid_amount = cash + concession (settled). Cash actually collected = paid_amount - concession
    public function getCashPaidAttribute(): float
    {
        return max(0, (float) $this->paid_amount - $this->concession_total);
    }

    // Ungenerate: sirf wo row jis par koi payment / transaction / late fee nahi (paid_amount 0, no transaction, no fine)
    public function scopeDeletable($query)
    {
        return $query->where('paid_amount', 0)->doesntHave('transactions')->doesntHave('fines');
    }

    // Same rule as scopeDeletable() for one loaded row (uses eager loaded transactions / fines when present: no N+1 in the blade)
    public function isDeletable(): bool
    {
        $hasTransactions = $this->relationLoaded('transactions') ? $this->transactions->isNotEmpty() : $this->transactions()->exists();
        $hasFines        = $this->relationLoaded('fines') ? $this->fines->isNotEmpty() : $this->fines()->exists();

        return (float) $this->paid_amount === 0.0 && !$hasTransactions && !$hasFines;
    }
}
