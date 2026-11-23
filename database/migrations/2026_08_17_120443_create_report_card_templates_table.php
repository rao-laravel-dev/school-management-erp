<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('report_card_templates', function (Blueprint $table) {
            $table->id();
 
            $table->string('template_name')->index(); // for DataTable search
            $table->text('body_text')->nullable();     // bracket placeholders like marksheet_templates
            $table->text('footer_text')->nullable();
 
            // School name, logo, address, phone, email are NOT stored here —
            // pulled live from the Site Settings module at print/render time
            // (this table only keeps design elements specific to THIS document)
            // Uploaded via ImageService, folder 'uploads/report_card_template' — filename only stored
            $table->string('header_image')->nullable();
            $table->string('left_sign')->nullable();
            $table->string('middle_sign')->nullable();
            $table->string('right_sign')->nullable();
            $table->string('background_image')->nullable();
            // Background / watermark (T346): full = whole page (old behaviour), table = watermark behind the marks table
            $table->string('background_position', 10)->default('full');
            $table->unsignedTinyInteger('background_size')->default(60);      // watermark width, % of the marks table (20-100); not used for full
            $table->unsignedTinyInteger('background_opacity')->default(100);  // 5-100 % (old Classic rows are set to 15 after re-import)

            // Student-info field toggles (same set as marksheet_templates)
            $table->boolean('show_name')->default(true);
            $table->boolean('show_father_name')->default(true);
            $table->boolean('show_mother_name')->default(false);
            $table->boolean('show_admission_no')->default(true);
            $table->boolean('show_roll_number')->default(true);
            $table->boolean('show_photo')->default(true);
            $table->boolean('show_class')->default(true);
            $table->boolean('show_section')->default(true);
            $table->boolean('show_dob')->default(false);
 
            // Report Card-specific section toggles
            $table->boolean('show_attendance_summary')->default(true);
            $table->boolean('show_co_curricular')->default(true);
            $table->boolean('show_behavioral')->default(true);
            $table->boolean('show_class_teacher_remark')->default(true);

            // Print design (T346 Round 2, same layer as marksheet_templates): design + orientation, own colours (null = school theme colour),
            // school branding from Site Settings. Defaults keep old rows on the Classic layout with everything off
            $table->string('design', 20)->default('classic');
            $table->string('orientation', 10)->default('portrait');
            $table->string('primary_color', 7)->nullable();
            $table->string('accent_color', 7)->nullable();
            $table->boolean('show_school_logo')->default(false);
            $table->boolean('show_head_signature')->default(false);
            $table->boolean('show_stamp')->default(false);

            // Report Card extras (Modern/Formal; off for old rows, the template form ticks them for a new template)
            $table->boolean('show_subject_details')->default(false);  // grade per subject + Pass/Fail column
            $table->boolean('show_summary_boxes')->default(false);    // Percentage, Grade, Result, Position boxes
            $table->boolean('show_grade_scale')->default(false);      // grade scale table (marks_grades of the exam)
            $table->boolean('show_parent_sign')->default(false);      // 4th signature slot "Parent / Guardian"
            $table->boolean('show_principal_remark')->default(false); // principal's remark line
            $table->boolean('show_promotion_status')->default(false); // Promoted / Detained / Passed Out (from the enrollment)
            $table->boolean('show_printing_date')->default(false);    // "Printed on: <today>" line (show/hide only, the date is always today)

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('report_card_templates');
    }
};
