<!DOCTYPE html>
<html lang="es-PE">
    <head>
        @include('partials.head')
        <style>
            [x-cloak] { display: none !important; }
            @keyframes tv-call-pulse {
                0%, 100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(37, 99, 235, 0.45); }
                50% { transform: scale(1.01); box-shadow: 0 0 0 12px rgba(37, 99, 235, 0); }
            }
            .tv-call-pulse { animation: tv-call-pulse 1.2s ease-in-out 4; }
        </style>
    </head>
    <body class="bg-[#EEF1F6] text-ink antialiased overflow-hidden">
        {{ $slot }}
    </body>
</html>
