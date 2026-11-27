{{-- Report Card print shell (T346 Round 2). The old single layout moved unchanged to designs/classic.blade.php (a full page of its own);
     Modern / Formal use the shared exam_print layer like the marksheet (admin/print_report_card/designs/<design>.blade.php).
     $sheets, $exam, $template, $siteSetting, $branding, $isPreview (live preview on the template page: no auto print) --}}
@php
    $design = \App\Services\PrintDesignService::design($template);
    $orientation = \App\Services\PrintDesignService::orientation($template);
    $isPreview = $isPreview ?? false;
    $branding = $branding ?? \App\Services\PrintDesignService::branding($siteSetting, $template);
@endphp
@if($design === 'classic')
@include('admin.print_report_card.designs.classic')
@else
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Report Card - {{ $exam->name }}</title>
    <link rel="icon" href="{{ $schoolBrand->icon_url ?: ($mssIcon ?: asset('backend/assets/images/favicon-32x32.png')) }}" type="{{ $schoolBrand->icon_url ? 'image/webp' : 'image/png' }}" />
    <style>
        @page {
            size: A4 {{ $orientation }};
            margin: 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 13px;
            color: #1a1a1a;
            margin: 0;
        }
    </style>
</head>

<body class="{{ $isPreview ? 'ep-preview' : '' }}">

    @include('admin.print_report_card.designs.' . $design)

    {{-- School name stays on ONE line: font shrinks (min 12pt) until it fits (same script as the marksheet print) --}}
    <script>
        (function() {
            function fit() {
                document.querySelectorAll('.ep-school').forEach(function(el) {
                    el.style.fontSize = '';
                    var size = parseFloat(getComputedStyle(el).fontSize) * 0.75; // px -> pt
                    var range = document.createRange();
                    range.selectNodeContents(el);
                    while (range.getBoundingClientRect().width > el.clientWidth && size > 12) {
                        size -= 0.5;
                        el.style.fontSize = size + 'pt';
                    }
                });
            }
            fit();
            window.addEventListener('load', fit);
            if (document.fonts && document.fonts.ready) { document.fonts.ready.then(fit); }
        })();
    </script>

    {{-- T346: Modern / Formal card fit by the REAL height. The server class (PrintDesignService::cardFit) is only a starting guess; here every card starts at the
         full-size layout (no rcf class) and gets the next level (rcf1 .. rcf4, cumulative, same CSS as before) only while it is taller than one page.
         So a card with few subjects stays full size even with all sections ON, and a long one still fits ONE page --}}
    <script>
        (function() {
            var LEVELS = ['rcf1', 'rcf2', 'rcf3', 'rcf4'];

            function fitCards() {
                document.querySelectorAll('.ep-page.flow').forEach(function(page) {
                    LEVELS.forEach(function(c) { page.classList.remove(c); });
                    var limit = parseFloat(getComputedStyle(page).minHeight); // one page height in px
                    if (!limit) { return; }
                    for (var i = 0; i < LEVELS.length; i++) {
                        if (page.getBoundingClientRect().height <= limit + 0.5) { break; }
                        page.classList.add(LEVELS[i]);
                    }
                });
            }
            fitCards();
            window.addEventListener('load', fitCards);
            if (document.fonts && document.fonts.ready) { document.fonts.ready.then(fitCards); }
        })();
    </script>

    @if(!$isPreview)
    <script>
        window.onload = function() {
            window.print();
        };
    </script>
    @endif

</body>

</html>
@endif
