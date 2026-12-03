{{-- $separator: text between the password form and the passkey button; $spacing: margin classes. --}}
<div class="relative {{ $spacing }}">
    <div class="absolute inset-0 flex items-center">
        <div class="w-full border-t border-zinc-200 dark:border-zinc-700"></div>
    </div>
    <div class="relative flex justify-center text-xs uppercase">
        {{-- zinc-600, not zinc-500: small uppercase text keeps a clear margin above WCAG AA contrast. --}}
        <span class="px-2 text-zinc-600 dark:text-zinc-400 bg-white dark:bg-zinc-900">
            {{ $separator }}
        </span>
    </div>
</div>
