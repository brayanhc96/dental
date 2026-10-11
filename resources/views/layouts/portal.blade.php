<!DOCTYPE html>
<html lang="es-PE">
    <head>
        @include('partials.head')
    </head>
    <body>
        <div class="min-h-dvh px-4 py-6 xs:py-10">
            <header class="mx-auto mb-6 flex w-full max-w-[640px] items-center gap-2.5 text-ink">
                <x-application-logo class="size-9" />
                <span class="font-display text-lg font-extrabold tracking-tight">Portal del paciente</span>
            </header>

            <main class="mx-auto w-full max-w-[640px] space-y-5">
                {{ $slot }}
            </main>
        </div>

        <x-toast />
    </body>
</html>