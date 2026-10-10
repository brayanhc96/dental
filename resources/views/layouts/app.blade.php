<!DOCTYPE html>
<html lang="es-PE">
    <head>
        @include('partials.head')
    </head>
    <body>
        <livewire:layout.navigation />

        <main class="nav:pl-[60px] pb-[calc(64px+env(safe-area-inset-bottom))] nav:pb-0">
            <div class="mx-auto max-w-[1280px] px-4 py-5 xs:px-6 nav:px-7 nav:py-6">
                {{ $header ?? '' }}
                {{ $slot }}
            </div>
        </main>

        <x-toast />
    </body>
</html>
