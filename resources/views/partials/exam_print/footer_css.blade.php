{{-- Signature row + footer text CSS (T346 R2), for print pages that do NOT include partials/exam_print/base (Report Card Classic).
     Copy of the "signatures" rules of base.blade.php (keep both in sync); base.blade.php itself is untouched (marksheet CSS).
     Used together with partials/exam_print/footer --}}
<style>
    .ep-sign-row { display: flex; justify-content: space-between; align-items: flex-end; gap: 6mm; }
    .ep-sign-block { width: 31%; text-align: center; font-size: 10pt; }
    .ep-sign-img { display: block; margin: 0 auto 1mm; max-height: 15mm; max-width: 45mm; object-fit: contain; }
    .ep-stamp { display: block; margin: 0 auto 1mm; max-height: 22mm; max-width: 22mm; object-fit: contain; }
    .ep-sign-line { border-top: .3mm solid #333; padding-top: 1mm; margin-top: 1mm; }
    .ep-sign-row.two-line .ep-sign-line { min-height: calc(2.4em + 1.4mm); }
    .ep-sign-row.four .ep-sign-block { width: 23%; }
    .ep-footer-text { text-align: center; font-size: 8.5pt; color: #555; }</style>
