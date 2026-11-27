<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SchoolClass extends Model
{
    protected $table = 'school_class';
    protected $fillable = [
        'name',
        'has_subjects',
        'class_code',
        'subject_prefix',
        'numeric_name',
        'slug',
        'description',
        'status',
    ];

    protected $casts = [
        'has_subjects' => 'boolean',
        'status' => 'boolean',
    ];

    // T358 R0: 2-digit class roll code derived from numeric_name (no column):
    // numeric_name >= 1 -> 01..99 (Class 1 = 01); numeric_name <= 0 -> 95 + numeric_name (Kg-2 0 = 95, Kg-1 94, Prep 93, Nursery 92, Montessori 91)
    public static function rollCodeFromNumeric($numeric): ?string
    {
        if ($numeric === null || $numeric === '') {
            return null;
        }
        $n = (int) $numeric;
        $code = $n >= 1 ? $n : 95 + $n;

        return ($code >= 1 && $code <= 99) ? str_pad((string) $code, 2, '0', STR_PAD_LEFT) : null;
    }

    // Roll code of this class; throws a clear error when it is outside 01-99 or another class gives the same code
    public function rollCode(): string
    {
        $code = self::rollCodeFromNumeric($this->numeric_name);
        if ($code === null) {
            throw new \Exception("Class '{$this->name}' has no valid roll code: its numeric name must be 1 to 99 (classes) or 0 to -94 (pre-primary).");
        }

        $clash = self::where('id', '!=', $this->id)->pluck('numeric_name')
            ->contains(fn($n) => self::rollCodeFromNumeric($n) === $code);
        if ($clash) {
            throw new \Exception("Class '{$this->name}' roll code {$code} is also used by another class (check the numeric names on the Classes page).");
        }

        return $code;
    }

    // Accessor for Name (ucwords)
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn(string $value) => ucwords($value),
            set: fn(string $value) => strtolower($value), // Database me hamesha lowercase save hoga for consistency
        );
    }

    /**
     * 🔗 NEW Relation: Many-to-Many via the new pivot table
     * Is ke zariye hum UI par classes aur sections ko map karenge.
     */
    public function mappedSections()
    {
        return $this->belongsToMany(Section::class, 'school_class_section', 'school_class_id', 'section_id')
            ->withPivot('id', 'status')
            ->withTimestamps();
    }

    // Ye naya add karein (Alias)
    public function sections()
    {
        return $this->mappedSections();
    }

    public function subjects()
    {
        return $this->belongsToMany(Subject::class, 'class_subject', 'class_id', 'subject_id')
            ->withPivot('group_id', 'full_marks', 'pass_marks', 'subject_code')
            ->withTimestamps();
    }
    // SchoolClass Model mein
    public function attendances()
    {
        return $this->hasMany(Attendance::class, 'class_id');
    }

    // In SchoolClass.php
    public function enrollments()
    {
        return $this->hasMany(Enrollment::class, 'class_id', 'id');
    }

    public function classTimetables()
    {
        return $this->hasMany(ClassTimetable::class, 'school_class_id');
    }


// Roll number banane ke liye clean class-code (numeric_name se independent — negative sign ka masla hi khatam)
public function getRollCodeAttribute(): string
{
    // class_code hamesha "CLS-XXX" format mein hota hai
    return Str::after($this->class_code, 'CLS-'); // "CLS-10" -> "10", "CLS-MONT" -> "MONT"
}
}
