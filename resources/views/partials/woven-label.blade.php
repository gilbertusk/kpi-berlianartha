{{--
    A woven garment label: the company's own product, used as the sign-in mark.
    $size: 'lg' (desktop panel) or 'sm' (compact header on small screens).
--}}
@php($large = ($size ?? 'lg') === 'lg')

<div @class([
    'woven-label relative flex items-stretch overflow-hidden rounded-[3px]',
    'w-[22rem] max-w-full -rotate-[1.5deg] shadow-[0_22px_40px_-18px_rgb(0_0_0/0.55)]' => $large,
    'w-full shadow-sm ring-1 ring-brand-900/10' => ! $large,
])>
    {{-- End folds, as on a folded woven label. --}}
    <span class="woven-label-fold w-4 shrink-0 border-e border-brand-900/10" aria-hidden="true"></span>

    <div @class(['relative flex-1', 'px-7 py-8' => $large, 'px-4 py-3' => ! $large])>
        <span class="pointer-events-none absolute inset-1.5 rounded-[2px] border border-dashed border-brand-700/40" aria-hidden="true"></span>

        <p @class([
            'relative font-semibold tracking-tight text-brand-900',
            'text-[1.7rem] leading-tight' => $large,
            'text-base leading-snug' => ! $large,
        ])>Berlian Artha Label</p>
        <p @class(['relative font-medium text-brand-700', 'mt-2 text-sm' => $large, 'text-xs' => ! $large])>{{ __('Sistem KPI') }}</p>
    </div>

    <span class="woven-label-fold w-4 shrink-0 border-s border-brand-900/10" aria-hidden="true"></span>
</div>
