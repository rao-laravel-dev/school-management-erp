{{-- Floating WhatsApp chat button (public home page only). Hidden when Site Settings has no WhatsApp number. --}}
@if (isset($schoolBrand) && $schoolBrand->whatsapp_url)
    @php $waName = trim((string) $schoolBrand->school_name) !== '' ? $schoolBrand->school_name : 'the school'; @endphp
    <a href="{{ $schoolBrand->whatsapp_url }}" target="_blank" rel="noopener" class="ss-wa-btn"
        aria-label="Chat with {{ $waName }} on WhatsApp" title="Chat on WhatsApp">
        <span class="icon-whatsapp" aria-hidden="true"></span>
    </a>
    <style>
        .ss-wa-btn {
            position: fixed;
            right: calc(24px + env(safe-area-inset-right, 0px));
            bottom: calc(70px + env(safe-area-inset-bottom, 0px));
            z-index: 1000; /* above page content, below the splash loader (9999) */
            width: 56px;
            height: 56px;
            border-radius: 50%;
            background: #25D366;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            text-decoration: none;
            box-shadow: 0 4px 12px rgba(0, 0, 0, .25);
            transition: transform .2s, background-color .2s;
        }
        .ss-wa-btn:hover { background: #1ebe5d; color: #fff; transform: scale(1.08); }
        .ss-wa-btn:focus-visible { outline: 3px solid {{ $schoolBrand->theme['primary'] }}; outline-offset: 3px; color: #fff; }
        @media (max-width: 575.98px) {
            .ss-wa-btn {
                width: 50px; height: 50px; font-size: 27px;
                right: calc(16px + env(safe-area-inset-right, 0px));
                bottom: calc(80px + env(safe-area-inset-bottom, 0px));
            }
        }
        @media (prefers-reduced-motion: reduce) {
            .ss-wa-btn { transition: none; }
            .ss-wa-btn:hover { transform: none; }
        }
    </style>
@endif
