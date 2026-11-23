<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\ReportCardTemplate;
use App\Models\SiteSetting;
use App\Services\ImageService;
use App\Services\PrintDesignService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReportCardTemplateController extends Controller
{
    protected $imageService;
    protected $folder = 'uploads/report_card_template';

    public function __construct(ImageService $imageService)
    {
        $this->imageService = $imageService;
    }

    public function index()
    {
        $report_card_templates = ReportCardTemplate::orderBy('template_name')->get();

        // T346 R2: design options + school theme colours for the Design & Branding block (same as the marksheet template page)
        $designs = PrintDesignService::DESIGNS;
        $orientations = PrintDesignService::ORIENTATIONS;
        $site = SiteSetting::current();
        $missingBranding = PrintDesignService::missingBranding($site);
        $themePrimary = $site->theme['primary'];
        $themeAccent = $site->theme['accent'];

        // old: return view('admin.report_card_template.index', compact('report_card_templates'));
        return view('admin.report_card_template.index', compact('report_card_templates', 'designs', 'orientations', 'missingBranding', 'themePrimary', 'themeAccent'));
    }

    protected function rules(): array
    {
        return [
            'template_name' => 'required|string|max:255',
            'body_text'     => 'required|string',
            'footer_text'   => 'required|string',

            'header_image'     => 'nullable|image|max:2048',
            'left_sign'        => 'nullable|image|max:2048',
            'middle_sign'      => 'nullable|image|max:2048',
            'right_sign'       => 'nullable|image|max:2048',
            'background_image' => 'nullable|image|max:2048',

            'show_name'                 => 'nullable|boolean',
            'show_father_name'          => 'nullable|boolean',
            'show_mother_name'          => 'nullable|boolean',
            'show_admission_no'         => 'nullable|boolean',
            'show_roll_number'          => 'nullable|boolean',
            'show_photo'                => 'nullable|boolean',
            'show_class'                => 'nullable|boolean',
            'show_section'              => 'nullable|boolean',
            'show_dob'                  => 'nullable|boolean',
            'show_attendance_summary'   => 'nullable|boolean',
            'show_co_curricular'        => 'nullable|boolean',
            'show_behavioral'           => 'nullable|boolean',
            'show_class_teacher_remark' => 'nullable|boolean',

            // T346 R2 print design
            'design'                => ['nullable', Rule::in(array_keys(PrintDesignService::DESIGNS))],
            'orientation'           => ['nullable', Rule::in(array_keys(PrintDesignService::ORIENTATIONS))],
            'primary_color'         => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'accent_color'          => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'show_school_logo'      => 'nullable|boolean',
            'show_head_signature'   => 'nullable|boolean',
            'show_stamp'            => 'nullable|boolean',
            'show_subject_details'  => 'nullable|boolean',
            'show_summary_boxes'    => 'nullable|boolean',
            'show_grade_scale'      => 'nullable|boolean',
            'show_parent_sign'      => 'nullable|boolean',
            'show_principal_remark' => 'nullable|boolean',
            'show_promotion_status' => 'nullable|boolean',
            'show_printing_date'    => 'nullable|boolean',

            // T346 background / watermark
            'background_position'   => ['nullable', Rule::in(['full', 'table'])],
            'background_size'       => 'nullable|integer|min:20|max:100',
            'background_opacity'    => 'nullable|integer|min:5|max:100',
        ];
    }

    protected function messages(): array
    {
        return [
            'background_position.in' => 'Selected Background Position is not available',
            'background_size.min' => 'Background Size must be between 20 and 100',
            'background_size.max' => 'Background Size must be between 20 and 100',
            'background_opacity.min' => 'Background Opacity must be between 5 and 100',
            'background_opacity.max' => 'Background Opacity must be between 5 and 100',
            'design.in' => 'Selected Design is not available',
            'orientation.in' => 'Selected Orientation is not available',
            'primary_color.regex' => 'Main colour must be a valid colour like #0e3b78',
            'accent_color.regex' => 'Accent colour must be a valid colour like #ffb020',
        ];
    }

    // Design / orientation / colours: empty design = classic, empty orientation = portrait, empty colour = school theme colour
    protected function designFields(Request $request): array
    {
        return [
            'design' => $request->input('design') ?: 'classic',
            'orientation' => $request->input('orientation') ?: 'portrait',
            'primary_color' => $request->input('primary_color') ?: null,
            'accent_color' => $request->input('accent_color') ?: null,
        ];
    }

    // Background / watermark (T346): empty = full page, size 60, opacity 100
    protected function backgroundFields(Request $request): array
    {
        return [
            'background_position' => $request->input('background_position') ?: 'full',
            'background_size' => (int) ($request->input('background_size') ?: 60),
            'background_opacity' => (int) ($request->input('background_opacity') ?: 100),
        ];
    }

    // The background picture is a page-size picture (like the marksheet), the other pictures keep 600x400
    protected function imageDimensions(string $field): array
    {
        return $field === 'background_image' ? [1654, 2339, 80] : [600, 400, 80];
    }

    protected $imageFields = ['header_image', 'left_sign', 'middle_sign', 'right_sign', 'background_image'];
    protected $toggleFields = [
        'show_name',
        'show_father_name',
        'show_mother_name',
        'show_admission_no',
        'show_roll_number',
        'show_photo',
        'show_class',
        'show_section',
        'show_dob',
        'show_attendance_summary',
        'show_co_curricular',
        'show_behavioral',
        'show_class_teacher_remark',
        // T346 R2 branding + extras
        'show_school_logo',
        'show_head_signature',
        'show_stamp',
        'show_subject_details',
        'show_summary_boxes',
        'show_grade_scale',
        'show_parent_sign',
        'show_principal_remark',
        'show_promotion_status',
        'show_printing_date', // T346: "Printed on" line (show/hide, the date is always today)
    ];

    // Live preview: unsaved form values -> real print blade with a sample student, nothing is written to the DB
    public function livePreview(Request $request)
    {
        $request->validate([
            'template_id' => ['nullable', 'integer', Rule::exists('report_card_templates', 'id')],
            'design' => ['nullable', Rule::in(array_keys(PrintDesignService::DESIGNS))],
            'orientation' => ['nullable', Rule::in(array_keys(PrintDesignService::ORIENTATIONS))],
            'primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'accent_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'body_text' => 'nullable|string|max:5000',
            'footer_text' => 'nullable|string|max:5000',
            'pending_images' => 'nullable|array',
            'pending_images.*' => ['string', Rule::in($this->imageFields)],
        ], $this->messages());

        $template = new ReportCardTemplate();
        $toggles = [];
        foreach ($this->toggleFields as $field) {
            $toggles[$field] = $request->boolean($field);
        }
        $template->forceFill(array_merge(
            $request->only(['template_name', 'body_text', 'footer_text']),
            $toggles,
            $this->designFields($request),
            $this->backgroundFields($request)
        ));

        // Saved template's images; a picture picked but not saved yet gets a placeholder the browser replaces
        $saved = $request->filled('template_id') ? ReportCardTemplate::find($request->template_id) : null;
        foreach ($this->imageFields as $field) {
            $template->{$field} = $saved ? $saved->{$field} : null;
        }
        foreach ((array) $request->input('pending_images', []) as $field) {
            $template->{$field} = '__pending__';
        }

        $sample = PrintDesignService::sampleReportCard($template);
        $exam = $sample['exam'];
        $sheets = $sample['sheets'];
        $siteSetting = SiteSetting::current();
        $branding = PrintDesignService::branding($siteSetting, $template);
        $isPreview = true;

        return view('admin.print_report_card.print', compact('sheets', 'exam', 'template', 'siteSetting', 'branding', 'isPreview'));
    } // End Method

    public function save(Request $request)
    {
        // old: $validated = $request->validate($this->rules());
        $validated = $request->validate($this->rules(), $this->messages());

        foreach ($this->toggleFields as $field) {
            $validated[$field] = $request->boolean($field);
        }
        // old: $validated = array_merge($validated, $this->designFields($request));
        $validated = array_merge($validated, $this->designFields($request), $this->backgroundFields($request));

        foreach ($this->imageFields as $field) {
            if ($request->hasFile($field)) {
                // old: $this->imageService->upload($request->file($field), $this->folder, 600, 400, 80);
                [$w, $h, $q] = $this->imageDimensions($field);
                $validated[$field] = $this->imageService->upload($request->file($field), $this->folder, $w, $h, $q);
            }
        }

        ReportCardTemplate::create($validated);

        return response()->json(['success' => true, 'message' => 'Report Card Template saved successfully.']);
    }

    public function edit(ReportCardTemplate $report_card_template)
    {
        return response()->json($report_card_template);
    }

    public function update(Request $request, ReportCardTemplate $report_card_template)
    {
        // old: $validated = $request->validate($this->rules());
        $validated = $request->validate($this->rules(), $this->messages());

        foreach ($this->toggleFields as $field) {
            $validated[$field] = $request->boolean($field);
        }
        // old: $validated = array_merge($validated, $this->designFields($request));
        $validated = array_merge($validated, $this->designFields($request), $this->backgroundFields($request));

        $oldFiles = []; // purani files naya save hone ke BAAD delete hongi
        foreach ($this->imageFields as $field) {
            if ($request->hasFile($field)) {
                if ($report_card_template->{$field}) {
                    $oldFiles[] = $report_card_template->{$field};
                }
                // old: $this->imageService->upload($request->file($field), $this->folder, 600, 400, 80);
                [$w, $h, $q] = $this->imageDimensions($field);
                $validated[$field] = $this->imageService->upload($request->file($field), $this->folder, $w, $h, $q);
            }
        }

        $report_card_template->update($validated);

        foreach ($oldFiles as $oldFile) {
            $this->imageService->delete($oldFile, $this->folder);
        }

        return response()->json(['success' => true, 'message' => 'Report Card Template updated successfully.']);
    }

    public function destroy(Request $request, ReportCardTemplate $report_card_template)
    {
        // FK print_report_cards.template_id: printed cards hain to pehle confirm (force=1), phir history + template ek transaction me
        $printedCount = $report_card_template->printReportCards()->count();
        if ($printedCount > 0) {
            if (!$request->boolean('force')) {
                return response()->json([
                    'success'       => false,
                    'needs_confirm' => true,
                    'count'         => $printedCount,
                    'message'       => "This template is used in {$printedCount} printed report cards. Delete the template and its print history?",
                ], 422);
            }

            // Files transaction commit ke baad hi delete hongi
            $files = [];
            foreach ($this->imageFields as $field) {
                if ($report_card_template->{$field}) {
                    $files[] = $report_card_template->{$field};
                }
            }

            DB::transaction(function () use ($report_card_template) {
                $report_card_template->printReportCards()->delete();
                $report_card_template->delete();
            });

            foreach ($files as $file) {
                $this->imageService->delete($file, $this->folder);
            }

            return response()->json(['success' => true, 'message' => 'Report Card Template deleted successfully.']);
        }

        foreach ($this->imageFields as $field) {
            if ($report_card_template->{$field}) {
                $this->imageService->delete($report_card_template->{$field}, $this->folder);
            }
        }

        $report_card_template->delete();

        return response()->json(['success' => true, 'message' => 'Report Card Template deleted successfully.']);
    }
}
