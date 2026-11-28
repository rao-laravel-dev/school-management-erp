<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExamSchedule extends Model
{
    protected $fillable = [
        'exam_id',
        'class_id',
        'subject_id',
        'date',
        'time_from',
        'time_to',
        'max_marks',
        'passing_marks',
        'practical_max_marks',
        'practical_passing_marks',
    ];

    // max_marks / passing_marks = THEORY; practical_* = optional practical part (NULL = no practical)
    public function hasPractical(): bool
    {
        return (int) $this->practical_max_marks > 0;
    }

    // One shared calculation for a mark row of this schedule (theory + practical, pass/fail per subject)
    public function evaluate($mark): array
    {
        $hasPractical = $this->hasPractical();

        $theoryMax = (float) $this->max_marks;
        $theoryGot = $mark ? (float) ($mark->marks_obtained ?: 0) : 0;
        $practicalMax = $hasPractical ? (float) $this->practical_max_marks : 0;
        $practicalGot = ($hasPractical && $mark) ? (float) ($mark->practical_marks ?: 0) : 0;

        $failed = $theoryGot < (float) $this->passing_marks
            || ($hasPractical && $practicalGot < (float) $this->practical_passing_marks);

        return [
            'theory_max' => $theoryMax,
            'theory_got' => $theoryGot,
            'has_practical' => $hasPractical,
            'practical_max' => $practicalMax,
            'practical_got' => $practicalGot,
            'max' => $theoryMax + $practicalMax,
            'obtained' => $theoryGot + $practicalGot,
            'failed' => $failed,
        ];
    }

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }
 
    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }
 
    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }
}
