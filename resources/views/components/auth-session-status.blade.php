@props([
    'status',
])

@if ($status)
    <div role="status" {{ $attributes->merge(['class' => 'rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm font-medium text-success-900 dark:border-success-800 dark:bg-success-950 dark:text-success-100']) }}>
        {{ $status }}
    </div>
@endif
