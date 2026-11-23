{{-- Background / watermark settings (T346), shared by the Marksheet and Report Card template forms.
     Inputs only (position, size, opacity); the page script shows the Size row for "Behind marks table" and keeps the % labels (syncBackground) --}}
<div class="border rounded p-2 mb-2" id="backgroundSettings">
    <label class="form-label fw-semi-bold mb-1" for="background_position">Background Position</label>
    <select name="background_position" id="background_position" class="form-select form-select-sm mb-2">
        <option value="full">Full page</option>
        <option value="table">Behind marks table (watermark)</option>
    </select>

    <div id="bgSizeRow" class="mb-2 d-none">
        <label class="form-label mb-0" for="background_size">Size: <span id="background_size_val">60</span>% of the table width</label>
        <input type="range" class="form-range" min="20" max="100" step="5" name="background_size" id="background_size" value="60">
    </div>

    <label class="form-label mb-0" for="background_opacity">Opacity: <span id="background_opacity_val">100</span>%</label>
    <input type="range" class="form-range" min="5" max="100" step="5" name="background_opacity" id="background_opacity" value="100">
    <small class="text-muted">Lower the opacity so a logo or picture does not hide the text. Applies to the Background Image above.</small>
</div>
