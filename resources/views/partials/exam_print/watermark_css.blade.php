{{-- Background / watermark CSS (T346), shared by Classic and Modern/Formal of both the Marksheet and the Report Card.
     .ep-bg-full = whole-page picture layer (opacity < 100); .ep-wm-box + .ep-wm = watermark behind the marks table.
     z-index -1 inside an isolated box = above the white page, under every text --}}
<style>
    .has-bg-layer { isolation: isolate; }
    .ep-bg-full { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; z-index: -1; pointer-events: none; }
    .ep-wm-box { position: relative; isolation: isolate; }
    /* old: height: 100%; object-fit: contain; (the picture was fitted inside the table box, so a short table = a small logo)
       Now: width = Size % of the table width (inline style), height auto, centred on the table; it may extend above / below the table.
       It is absolutely positioned, so it never pushes the layout or adds a page */
    .ep-wm { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); height: auto; max-width: none; z-index: -1; pointer-events: none; }
</style>
