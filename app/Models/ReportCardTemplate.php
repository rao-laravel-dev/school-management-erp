<?php

namespace App\Models;

use App\Models\PrintReportCard;
use Illuminate\Database\Eloquent\Model;

class ReportCardTemplate extends Model
{
    protected $fillable = [
        'template_name', 'body_text', 'footer_text',
        'header_image',
        'left_sign', 'middle_sign', 'right_sign', 'background_image',
        'show_name', 'show_father_name', 'show_mother_name',
        'show_admission_no', 'show_roll_number', 'show_photo',
        'show_class', 'show_section', 'show_dob',
        'show_attendance_summary', 'show_co_curricular',
        'show_behavioral', 'show_class_teacher_remark',
        // T346 R2 print design
        'design', 'orientation', 'primary_color', 'accent_color',
        'show_school_logo', 'show_head_signature', 'show_stamp',
        'show_subject_details', 'show_summary_boxes', 'show_grade_scale',
        'show_parent_sign', 'show_principal_remark', 'show_promotion_status',
        // T346 background / watermark + Printed on switch
        'background_position', 'background_size', 'background_opacity', 'show_printing_date',
    ];
 
    protected $casts = [
        'show_name' => 'boolean',
        'show_father_name' => 'boolean',
        'show_mother_name' => 'boolean',
        'show_admission_no' => 'boolean',
        'show_roll_number' => 'boolean',
        'show_photo' => 'boolean',
        'show_class' => 'boolean',
        'show_section' => 'boolean',
        'show_dob' => 'boolean',
        'show_attendance_summary' => 'boolean',
        'show_co_curricular' => 'boolean',
        'show_behavioral' => 'boolean',
        'show_class_teacher_remark' => 'boolean',
        'show_school_logo' => 'boolean',
        'show_head_signature' => 'boolean',
        'show_stamp' => 'boolean',
        'show_subject_details' => 'boolean',
        'show_summary_boxes' => 'boolean',
        'show_grade_scale' => 'boolean',
        'show_parent_sign' => 'boolean',
        'show_principal_remark' => 'boolean',
        'show_promotion_status' => 'boolean',
        'show_printing_date' => 'boolean',
        'background_size' => 'integer',
        'background_opacity' => 'integer',
    ];
 
    public function printReportCards()
    {
        return $this->hasMany(PrintReportCard::class, 'template_id');
    }

    // Purani images public/uploads me hain, nayi (ImageService) storage/app/public/uploads me; dono ka URL yahan se
    public function imageUrl(string $field): ?string
    {
        $file = $this->{$field};

        if (!$file) {
            return null;
        }
        // Live preview: a picture picked but not saved yet; the browser swaps this 1px placeholder for the local file
        if ($file === '__pending__') {
            return 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
        }

        if (file_exists(public_path('uploads/report_card_template/' . $file))) {
            return asset('uploads/report_card_template/' . $file);
        }

        return asset('uploads/report_card_template/' . $file);
    }

}
