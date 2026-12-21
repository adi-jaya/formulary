@props([
    'title',
    'subtitle' => '',
    'value' => '0',
    'valueExpr' => null,
    'subtitleExpr' => null,
    'variant' => 'full',
    'tone' => 'emerald',
])

@php
    $toneStyles = match ($tone) {
        'sky' => [
            'badge' => 'bg-sky-50 text-sky-700',
            'value' => 'text-sky-800',
        ],
        'amber' => [
            'badge' => 'bg-amber-50 text-amber-700',
            'value' => 'text-amber-700',
        ],
        'slate' => [
            'badge' => 'bg-slate-100 text-slate-600',
            'value' => 'text-slate-900',
        ],
        default => [
            'badge' => 'bg-emerald-50 text-emerald-700',
            'value' => 'text-emerald-700',
        ],
    };
@endphp

<div
    x-data="metricPopover()"
    x-ref="trigger"
    @mouseenter="openHover()"
    @mouseleave="closeHover()"
    @focus="openHover()"
    @blur="closeHover()"
    @click.stop="toggleTap()"
    tabindex="0"
    role="button"
    :aria-expanded="isVisible.toString()"
    aria-label="{{ $title }}"
    :class="isVisible ? 'ring-2 ring-emerald-500/40 border-emerald-300' : 'border-slate-200/80'"
    class="bg-white rounded-2xl border shadow-xs transition-all cursor-pointer select-none focus:outline-none focus:ring-2 focus:ring-emerald-500/40 {{ $variant === 'minimal' ? 'p-2.5 sm:p-3.5' : 'p-2.5 sm:p-5' }}"
>
    <!-- Mobile Compact Layout (< 640px): stacked icon badge + number -->
    <div class="flex sm:hidden flex-col items-center justify-center gap-1.5 text-center">
        <div class="w-8 h-8 rounded-lg {{ $toneStyles['badge'] }} flex items-center justify-center shrink-0">
            {{ $icon ?? '' }}
        </div>
        <p
            class="text-sm font-bold {{ $toneStyles['value'] }} leading-tight whitespace-nowrap tabular-nums"
            @if ($valueExpr) x-text="{{ $valueExpr }}" @endif
        >{{ $value }}</p>
    </div>

    <!-- Desktop Layout (>= 640px) -->
    @if ($variant === 'minimal')
        <div class="hidden sm:flex items-center gap-3 min-w-0">
            <div class="w-9 h-9 rounded-xl {{ $toneStyles['badge'] }} flex items-center justify-center shrink-0">
                {{ $icon ?? '' }}
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-[11px] font-semibold text-slate-500 leading-tight truncate">{{ $title }}</p>
                <p
                    class="text-xl font-bold {{ $toneStyles['value'] }} leading-tight mt-0.5 whitespace-nowrap tabular-nums"
                    @if ($valueExpr) x-text="{{ $valueExpr }}" @endif
                >{{ $value }}</p>
            </div>
        </div>
    @else
        <div class="hidden sm:block">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ $title }}</p>
                    <p
                        class="text-2xl font-bold {{ $toneStyles['value'] }} mt-1"
                        @if ($valueExpr) x-text="{{ $valueExpr }}" @endif
                    >{{ $value }}</p>
                </div>
                <div class="w-10 h-10 rounded-xl {{ $toneStyles['badge'] }} flex items-center justify-center font-bold shrink-0">
                    {{ $icon ?? '' }}
                </div>
            </div>
            @if ($subtitle !== '' || $subtitleExpr !== null)
                <p
                    class="text-[11px] text-slate-400 mt-2"
                    @if ($subtitleExpr) x-text="{{ $subtitleExpr }}" @endif
                >{{ $subtitle }}</p>
            @endif
        </div>
    @endif

    <!-- Floating Popover (Teleported to body to avoid clipping) -->
    <template x-teleport="body">
        <div
            x-show="isVisible"
            x-cloak
            x-ref="panel"
            role="tooltip"
            @click.outside="close()"
            @keydown.escape.window="close()"
            :style="`top: ${top}px; left: ${left}px;`"
            :class="positioned ? 'opacity-100' : 'opacity-0'"
            class="fixed z-[60] w-60 max-w-[calc(100vw-24px)] rounded-xl bg-slate-900 text-white px-3.5 py-2.5 shadow-xl border border-slate-700/80 transition-opacity duration-100 pointer-events-auto"
        >
            <p class="text-xs font-bold text-white leading-snug">{{ $title }}</p>
            @if ($subtitle !== '' || $subtitleExpr !== null)
                <p
                    class="text-[11px] text-slate-300 mt-1 leading-relaxed"
                    @if ($subtitleExpr) x-text="{{ $subtitleExpr }}" @endif
                >{{ $subtitle }}</p>
            @endif
        </div>
    </template>
</div>
