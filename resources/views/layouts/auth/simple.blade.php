<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-900">
        <div class="flex min-h-svh flex-col items-center justify-center gap-6 bg-white p-6 md:p-10 dark:bg-zinc-900">
            <div class="flex w-full max-w-sm flex-col gap-6">
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-3 text-center" wire:navigate>
                    <span class="flex size-12 items-center justify-center rounded-xl bg-brand-700 text-white shadow-sm">
                        <x-app-logo-icon class="size-7" />
                    </span>
                    <span class="flex flex-col">
                        <span class="text-base font-semibold text-zinc-900 dark:text-white">{{ __('Sistem KPI') }}</span>
                        <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('PT Berlian Artha Label') }}</span>
                    </span>
                </a>
                <div class="flex flex-col gap-6">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
