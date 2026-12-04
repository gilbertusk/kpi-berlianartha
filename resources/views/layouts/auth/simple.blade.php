<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-zinc-900">
        <main class="grid min-h-svh lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
            {{-- Brand panel: wide screens only. --}}
            <div class="hidden flex-col bg-brand-900 px-12 py-12 text-white lg:flex">
                <div class="my-auto flex flex-col gap-10">
                    @include('partials.woven-label', ['size' => 'lg'])
                    <p class="max-w-xs text-lg leading-relaxed text-brand-50">
                        {{ __('Isi aktual, pantau scorecard, dan setujui hasil tim di satu tempat.') }}
                    </p>
                </div>

                <p class="text-sm text-brand-200">{{ __('Hanya untuk karyawan PT Berlian Artha Label.') }}</p>
            </div>

            <div class="flex flex-col px-6 py-8 sm:px-10 lg:justify-center lg:px-16">
                <div class="mx-auto flex w-full max-w-sm flex-col gap-8">
                    <div class="lg:hidden">
                        @include('partials.woven-label', ['size' => 'sm'])
                    </div>

                    {{ $slot }}
                </div>
            </div>
        </main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
