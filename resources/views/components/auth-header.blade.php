@props([
    'title',
    'description',
])

<div class="flex w-full flex-col gap-2">
    <h1 class="text-3xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ $title }}</h1>
    <p class="text-base text-zinc-600 dark:text-zinc-400">{{ $description }}</p>
</div>
