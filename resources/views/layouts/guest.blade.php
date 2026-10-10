<!DOCTYPE html>
<html lang="es-PE">
    <head>
        @include('partials.head')
    </head>
    <body>
        <div class="min-h-dvh flex flex-col items-center justify-center px-4 py-10">
            <a href="/" wire:navigate class="flex items-center gap-2.5 mb-6 text-ink">
                <x-application-logo class="size-10" />
                <span class="font-display font-extrabold text-xl tracking-tight">{{ config('app.name') }}</span>
            </a>

            <div class="card w-full max-w-[420px] p-6 xs:p-8">
                {{ $slot }}
            </div>
        </div>

        <x-toast />
    </body>
</html>
