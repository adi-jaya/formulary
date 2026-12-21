@props([
    'label' => 'Aksi',
    'widthClass' => 'w-52',
    'triggerClass' => '',
])

<div x-data="actionMenu()" class="inline-flex">
    <button
        type="button"
        x-ref="trigger"
        @click.stop="toggle()"
        aria-haspopup="menu"
        :aria-expanded="open.toString()"
        aria-label="{{ $label }}"
        title="{{ $label }}"
        class="inline-flex items-center justify-center w-9 h-9 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 hover:border-slate-300 text-slate-600 hover:text-slate-900 transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-emerald-500/40 {{ $triggerClass }}"
    >
        <svg class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path d="M10 3a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3ZM10 8.5a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3ZM11.5 15.5a1.5 1.5 0 1 0-3 0 1.5 1.5 0 0 0 3 0Z" />
        </svg>
    </button>

    <template x-teleport="body">
        <div
            x-show="open"
            x-cloak
            x-ref="panel"
            role="menu"
            @click.outside="close()"
            @keydown.escape.window="close()"
            :style="`top: ${top}px; left: ${left}px;`"
            :class="positioned ? 'opacity-100' : 'opacity-0'"
            class="fixed z-[60] {{ $widthClass }} max-w-[calc(100vw-24px)] rounded-xl bg-white border border-slate-200 shadow-xl py-1.5 text-left text-xs text-slate-700 transition-opacity duration-100"
        >
            {{ $slot }}
        </div>
    </template>
</div>
