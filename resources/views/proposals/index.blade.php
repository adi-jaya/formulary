<x-layout :title="'Rekapitulasi Usulan Obat Formularium'" :activeTab="'recap'">
    @php
        $tabMeta = match ($activeTab) {
            'available' => ['label' => 'Sudah Tersedia di SIMRS', 'badge' => $countAvailable],
            'unavailable' => ['label' => 'Belum Tersedia di SIMRS', 'badge' => $countUnavailable],
            'consensus' => ['label' => 'Analitik Konsensus', 'badge' => ($consensusMetrics['consensus_medicines'] ?? 0) > 0 ? ($consensusMetrics['consensus_medicines'] . ' Konsensus') : null],
            default => ['label' => 'Daftar Obat Keseluruhan', 'badge' => $countAll],
        };
        $activeFilterCount = collect([
            $filters['period_year'] ?? null,
            $filters['doctor'] ?? null,
            $filters['principal'] ?? null,
            $filters['review_status'] ?? null,
            $filters['date_from'] ?? null,
            $filters['date_to'] ?? null,
            $filters['search'] ?? null,
        ])->filter(fn ($v) => $v !== null && $v !== '')->count();
    @endphp
    <div class="space-y-4 sm:space-y-6" x-data="recapPage()">

        <!-- Top Header & Export Dropdown -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight flex items-center gap-2">
                    <span class="w-2.5 h-6 bg-emerald-600 rounded-full inline-block shrink-0"></span>
                    Rekapitulasi Usulan Obat Formularium
                </h2>
                <p class="text-xs text-slate-500 mt-1 hidden sm:block">
                    Panel Admin / Tim Farmasi: telaah klinis, pemetaan harga SIMRS &amp; penawaran principle, serta analisis konsensus DPJP.
                </p>
            </div>

            @if (Route::has('exports.batch.xlsx') || Route::has('exports.principle'))
                <div x-data="{ exportOpen: false }" @click.outside="exportOpen = false" @keydown.escape.window="exportOpen = false" class="relative self-start sm:self-auto">
                    <button
                        type="button"
                        @click="exportOpen = !exportOpen"
                        aria-haspopup="menu"
                        :aria-expanded="exportOpen.toString()"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2 min-h-[38px] rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold shadow-xs transition-all cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                        </svg>
                        <span>Export</span>
                        <svg class="w-3.5 h-3.5 transition-transform duration-150" :class="exportOpen ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>

                    <div
                        x-show="exportOpen"
                        x-cloak
                        x-transition.opacity.duration.150ms
                        role="menu"
                        class="absolute left-0 sm:left-auto sm:right-0 mt-2 w-64 max-w-[calc(100vw-24px)] z-30 rounded-xl bg-white border border-slate-200 shadow-xl py-1.5 text-xs"
                    >
                        @if (Route::has('exports.batch.xlsx'))
                            <a
                                href="{{ route('exports.batch.xlsx', array_merge(request()->query(), ['scope' => $activeTab === 'available' ? 'available' : ($activeTab === 'unavailable' ? 'unavailable' : 'all')])) }}"
                                @click="exportOpen = false"
                                role="menuitem"
                                class="flex items-start gap-2.5 px-3.5 py-2.5 hover:bg-emerald-50 text-slate-800 transition-colors"
                            >
                                <svg class="w-4 h-4 text-emerald-700 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                <div>
                                    <span class="font-semibold block">Export Batch Periode (XLSX)</span>
                                    <span class="text-[11px] text-slate-500">Workbook 3 sheet sesuai filter aktif</span>
                                </div>
                            </a>
                        @endif

                        @if (Route::has('exports.principle'))
                            <button
                                type="button"
                                @click="exportOpen = false; showPrincipleExportModal = true"
                                role="menuitem"
                                class="w-full text-left flex items-start gap-2.5 px-3.5 py-2.5 hover:bg-emerald-50 text-slate-800 transition-colors cursor-pointer"
                            >
                                <svg class="w-4 h-4 text-emerald-700 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                </svg>
                                <div>
                                    <span class="font-semibold block">Export per Principle</span>
                                    <span class="text-[11px] text-slate-500">File vendor-safe per principle / ZIP</span>
                                </div>
                            </button>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <!-- 4 Segmented Tab Navigation (Collapsible) -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-2.5 sm:p-3">
            <button
                type="button"
                @click="tabsOpen = !tabsOpen"
                :aria-expanded="tabsOpen.toString()"
                class="w-full flex items-center justify-between gap-2 px-1.5 py-1 text-left cursor-pointer"
            >
                <div class="flex items-center gap-2 min-w-0">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 shrink-0">Tampilan:</span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-800 border border-emerald-200 truncate">
                        <span class="truncate">{{ $tabMeta['label'] }}</span>
                        @if ($tabMeta['badge'] !== null)
                            <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-emerald-700 text-white font-bold shrink-0">{{ $tabMeta['badge'] }}</span>
                        @endif
                    </span>
                </div>
                <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-slate-500 shrink-0">
                    <span class="hidden sm:inline" x-text="tabsOpen ? 'Sembunyikan' : 'Ganti Tab'"></span>
                    <svg class="w-4 h-4 transition-transform duration-200" :class="tabsOpen ? 'rotate-180 text-emerald-700' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </span>
            </button>

            <div x-show="tabsOpen" x-cloak class="pt-2.5 mt-2 border-t border-slate-100">
                <div class="grid grid-cols-1 sm:flex sm:items-center sm:flex-wrap gap-1.5 p-1 bg-slate-100 rounded-xl sm:w-fit border border-slate-200/80">
                    <a href="{{ route('proposals.index', array_merge(request()->except('page'), ['tab' => 'items'])) }}"
                       class="inline-flex items-center justify-between sm:justify-start gap-2 px-3.5 py-2 min-h-[38px] rounded-lg text-xs font-semibold transition-all {{ $activeTab === 'items' ? 'bg-white text-emerald-800 shadow-2xs font-bold' : 'text-slate-600 hover:text-slate-900' }}">
                        <span>Daftar Obat Keseluruhan</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'items' ? 'bg-emerald-50 text-emerald-800 font-bold' : 'bg-slate-200 text-slate-700' }}">{{ $countAll }}</span>
                    </a>

                    <a href="{{ route('proposals.index', array_merge(request()->except('page'), ['tab' => 'available'])) }}"
                       class="inline-flex items-center justify-between sm:justify-start gap-2 px-3.5 py-2 min-h-[38px] rounded-lg text-xs font-semibold transition-all {{ $activeTab === 'available' ? 'bg-white text-emerald-800 shadow-2xs font-bold' : 'text-slate-600 hover:text-slate-900' }}">
                        <span>Sudah Tersedia di SIMRS</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'available' ? 'bg-emerald-50 text-emerald-800 font-bold' : 'bg-slate-200 text-slate-700' }}">{{ $countAvailable }}</span>
                    </a>

                    <a href="{{ route('proposals.index', array_merge(request()->except('page'), ['tab' => 'unavailable'])) }}"
                       class="inline-flex items-center justify-between sm:justify-start gap-2 px-3.5 py-2 min-h-[38px] rounded-lg text-xs font-semibold transition-all {{ $activeTab === 'unavailable' ? 'bg-white text-emerald-800 shadow-2xs font-bold' : 'text-slate-600 hover:text-slate-900' }}">
                        <span>Belum Tersedia di SIMRS</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] {{ $activeTab === 'unavailable' ? 'bg-emerald-50 text-emerald-800 font-bold' : 'bg-slate-200 text-slate-700' }}">{{ $countUnavailable }}</span>
                    </a>

                    <a href="{{ route('proposals.index', array_merge(request()->except('page'), ['tab' => 'consensus'])) }}"
                       class="inline-flex items-center justify-between sm:justify-start gap-2 px-3.5 py-2 min-h-[38px] rounded-lg text-xs font-semibold transition-all {{ $activeTab === 'consensus' ? 'bg-white text-emerald-800 shadow-2xs font-bold' : 'text-slate-600 hover:text-slate-900' }}">
                        <span>Analitik Konsensus</span>
                        @if (($consensusMetrics['consensus_medicines'] ?? 0) > 0)
                            <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-emerald-100 text-emerald-800 font-bold">
                                {{ $consensusMetrics['consensus_medicines'] }} Konsensus
                            </span>
                        @endif
                    </a>
                </div>
            </div>
        </div>

        @if ($activeTab === 'consensus')
            @include('proposals.partials.consensus-tab')
        @else
        <!-- 3 Summary Metrics Cards (1 Baris Semua Ukuran) -->
        <div class="grid grid-cols-3 gap-2 sm:gap-4">
            <x-metric-card
                title="Total Obat Diusulkan"
                subtitle="Sesuai filter periode & pencarian aktif"
                :value="number_format($totalItems, 0, ',', '.')"
                tone="emerald"
            >
                <x-slot:icon>
                    <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                    </svg>
                </x-slot:icon>
            </x-metric-card>

            <x-metric-card
                title="Dokter Berpartisipasi"
                subtitle="Dokter spesialis dan dokter umum aktif"
                :value="number_format($totalDoctors, 0, ',', '.')"
                tone="emerald"
            >
                <x-slot:icon>
                    <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                </x-slot:icon>
            </x-metric-card>

            <x-metric-card
                title="Pengiriman Formulir"
                subtitle="Sesi pengajuan formulir terdaftar"
                :value="number_format($totalProposals, 0, ',', '.')"
                tone="slate"
            >
                <x-slot:icon>
                    <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </x-slot:icon>
            </x-metric-card>
        </div>

        <!-- Filter Bar Card (Collapsible) -->
        <div class="relative z-20 bg-white rounded-2xl border border-slate-200/80 shadow-xs p-3.5 sm:p-5">
            <div class="flex items-center justify-between gap-2">
                <button
                    type="button"
                    @click="filterOpen = !filterOpen"
                    :aria-expanded="filterOpen.toString()"
                    class="flex-1 flex items-center justify-between gap-2 text-left cursor-pointer"
                >
                    <div class="flex items-center gap-2 min-w-0">
                        <svg class="w-4 h-4 text-emerald-700 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                        </svg>
                        <span class="text-xs font-bold text-slate-800">Filter &amp; Pencarian</span>
                        @if ($activeFilterCount > 0)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                {{ $activeFilterCount }} aktif
                            </span>
                        @endif
                    </div>
                    <svg class="w-4 h-4 text-slate-500 transition-transform duration-200 shrink-0" :class="filterOpen ? 'rotate-180 text-emerald-700' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
                @if ($activeFilterCount > 0)
                    <a href="{{ route('proposals.index', ['tab' => $activeTab]) }}"
                       class="px-2.5 py-1 rounded-lg text-[11px] font-semibold text-rose-700 hover:bg-rose-50 shrink-0">
                        Reset
                    </a>
                @endif
            </div>

            <form x-show="filterOpen" x-cloak method="GET" action="{{ route('proposals.index') }}" class="space-y-4 pt-4 mt-3 border-t border-slate-100">
                <input type="hidden" name="tab" value="{{ $activeTab }}">
                @if (!empty($filters['period_year']))
                    <input type="hidden" name="period_year" value="{{ $filters['period_year'] }}">
                @endif
                @if (request('sort_by'))
                    <input type="hidden" name="sort_by" value="{{ request('sort_by') }}">
                    <input type="hidden" name="sort_dir" value="{{ request('sort_dir') }}">
                @endif

                <!-- Quick Year Filter Chips -->
                <div class="flex items-center flex-wrap gap-1.5 pb-2 border-b border-slate-100 text-xs">
                    <span class="font-semibold text-slate-500 mr-1.5">Tahun Periode:</span>
                    <a href="{{ route('proposals.index', array_merge(request()->except('period_year', 'page'), ['period_year' => ''])) }}"
                       class="px-3 py-1.5 rounded-full font-medium transition-colors {{ empty($filters['period_year']) ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                        Semua Tahun
                    </a>
                    @foreach ($availableYears as $year)
                        <a href="{{ route('proposals.index', array_merge(request()->except('period_year', 'page'), ['period_year' => $year])) }}"
                           class="px-3 py-1.5 rounded-full font-medium transition-colors {{ ($filters['period_year'] ?? null) == $year ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                            {{ $year }}
                        </a>
                    @endforeach
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 relative z-20">
                    <x-custom-select
                        name="doctor"
                        label="Dokter"
                        :options="$availableDoctors"
                        :selected="$filters['doctor'] ?? ''"
                        placeholder="Semua Dokter"
                        search-placeholder="Cari nama dokter..." />

                    <x-custom-select
                        name="principal"
                        label="Principle / Pabrik"
                        :options="$availablePrincipals"
                        :selected="$filters['principal'] ?? ''"
                        placeholder="Semua Principle"
                        search-placeholder="Cari principle / pabrik..." />

                    <x-custom-select
                        name="review_status"
                        label="Status Telaah"
                        :options="$availableReviewStatuses"
                        :selected="$filters['review_status'] ?? ''"
                        placeholder="Semua Status"
                        search-placeholder="Cari status telaah..." />

                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Dari Tanggal</label>
                        <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="w-full h-[38px] rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-800 focus:border-emerald-600 focus:ring-1 focus:ring-emerald-500 focus:outline-hidden">
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Sampai Tanggal</label>
                        <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="w-full h-[38px] rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-800 focus:border-emerald-600 focus:ring-1 focus:ring-emerald-500 focus:outline-hidden">
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row items-center justify-between gap-3 pt-2 relative z-10">
                    <div class="w-full sm:flex-1 relative">
                        <input type="text"
                               name="search"
                               value="{{ $filters['search'] ?? '' }}"
                               placeholder="Cari nama obat, bahan aktif, dokter, atau principle..."
                               class="w-full h-[38px] rounded-xl border border-slate-300 bg-white pl-9 pr-3 py-2 text-xs text-slate-800 placeholder-slate-400 focus:border-emerald-600 focus:ring-1 focus:ring-emerald-500 focus:outline-hidden">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
                        <a href="{{ route('proposals.index', ['tab' => $activeTab]) }}"
                           class="inline-flex items-center justify-center h-[38px] px-3.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-100 transition-colors">
                            Reset
                        </a>
                        <button type="submit"
                                class="inline-flex items-center justify-center h-[38px] px-5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer">
                            Terapkan Filter
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Data Table Card -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto @container">
                <table class="w-full text-left text-xs text-slate-700">
                    <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-600 uppercase tracking-wider">
                        <tr>
                            <th scope="col" class="py-3 px-3 w-10 text-center">No</th>
                            <x-table-sort-header column="date" label="Tanggal" :current-sort-by="$sortBy" :current-sort-dir="$sortDir" default-dir="desc" />
                            <x-table-sort-header column="period" label="Periode" :current-sort-by="$sortBy" :current-sort-dir="$sortDir" />
                            <x-table-sort-header column="doctor" label="Dokter" :current-sort-by="$sortBy" :current-sort-dir="$sortDir" />
                            <x-table-sort-header column="medicine" label="Nama Obat" :current-sort-by="$sortBy" :current-sort-dir="$sortDir" />
                            <x-table-sort-header column="active_ingredient" label="Bahan Aktif" :current-sort-by="$sortBy" :current-sort-dir="$sortDir" />
                            <x-table-sort-header column="principal" label="Principle" :current-sort-by="$sortBy" :current-sort-dir="$sortDir" />
                            <x-table-sort-header column="base_price" label="Harga Dasar" :current-sort-by="$sortBy" :current-sort-dir="$sortDir" />
                            <x-table-sort-header column="purchase_price" label="Harga Beli" :current-sort-by="$sortBy" :current-sort-dir="$sortDir" />
                            <x-table-sort-header column="apol_price" label="Harga APOL" :current-sort-by="$sortBy" :current-sort-dir="$sortDir" />
                            <x-table-sort-header column="principle_offer_price" label="Harga Principle" :current-sort-by="$sortBy" :current-sort-dir="$sortDir" />
                            <th scope="col" class="py-3 px-3 min-w-[180px]">Alasan Klinis</th>
                            <x-table-sort-header column="status" label="Status" :current-sort-by="$sortBy" :current-sort-dir="$sortDir" />
                            <th scope="col" class="py-3 px-3 min-w-[180px]">Catatan KFT</th>
                            <th scope="col" class="sticky right-0 z-20 bg-slate-50 py-3 px-2 w-14 text-center whitespace-nowrap shadow-[-1px_0_0_0_#e2e8f0,-6px_0_12px_-4px_rgba(15,23,42,0.06)]">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($items as $index => $item)
                            @php
                                $status = $item->review_status ?? \App\Models\ProposalItem::STATUS_PENDING;
                                $medKey = mb_strtolower(\App\Support\TextNormalizer::collapseWhitespace($item->medicine_name));
                                $principalKey = mb_strtolower(\App\Support\TextNormalizer::collapseWhitespace($item->principal_name ?? ''));
                                $offerKey = $item->period_year.'|'.$principalKey.'|'.$medKey;
                                $principalOfferInfo = $principalOfferLookup['offers'][$offerKey] ?? null;
                                $principalDetailUrl = $principalOfferInfo['detail_url']
                                    ?? ($principalOfferLookup['invitations'][$item->period_year.'|'.$principalKey] ?? null);
                                $doctorCount = $duplicateDoctorCounts[$medKey] ?? 1;
                            @endphp
                            <tr class="group hover:bg-slate-50/70 transition-colors">
                                <td class="py-3 px-3 text-center text-slate-400 font-medium">
                                    {{ $items->firstItem() + $index }}
                                </td>
                                <td class="py-3 px-3 font-semibold text-slate-900 whitespace-nowrap">
                                    {{ \Carbon\Carbon::parse($item->proposal_date)->translatedFormat('d M Y') }}
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/50">
                                        {{ $item->period_year }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 font-medium text-slate-800">
                                    {{ $item->doctor_name }}
                                </td>
                                <td class="py-3 px-3">
                                    <div class="font-semibold text-emerald-950">{{ $item->medicine_name }}</div>
                                    <div class="flex items-center flex-wrap gap-1 mt-1">
                                        @if ($item->sik2_medicine_code)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/60">SIMRS</span>
                                        @else
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600">Non-SIMRS</span>
                                        @endif
                                        @if ($doctorCount >= 2)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">{{ $doctorCount }} Dokter</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3 px-3 text-slate-600">
                                    {{ $item->active_ingredient ?: '-' }}
                                </td>
                                <td class="py-3 px-3">
                                    @if ($item->principal_name)
                                        <span class="inline-block px-2 py-0.5 rounded-md text-[11px] font-medium bg-slate-100 text-slate-700">
                                            {{ $item->principal_name }}
                                        </span>
                                    @else
                                        <span class="text-slate-400 italic text-[11px]">-</span>
                                    @endif
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap text-right font-mono text-[11px] text-slate-700">
                                    {{ $item->base_price !== null ? 'Rp '.number_format((float) $item->base_price, 0, ',', '.') : '-' }}
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap text-right font-mono text-[11px] text-slate-700">
                                    {{ $item->purchase_price !== null ? 'Rp '.number_format((float) $item->purchase_price, 0, ',', '.') : '-' }}
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap text-right font-mono text-[11px] text-sky-800 font-semibold">
                                    {{ $item->apol_price !== null ? 'Rp '.number_format((float) $item->apol_price, 0, ',', '.') : '-' }}
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap text-right font-mono text-[11px] text-emerald-800 font-semibold">
                                    <div>{{ $item->principle_offer_price !== null ? 'Rp '.number_format((float) $item->principle_offer_price, 0, ',', '.') : '-' }}</div>
                                    @if ($principalOfferInfo !== null)
                                        <div class="mt-1 font-sans">
                                            @if ($principalOfferInfo['needs_apply'] && $principalOfferInfo['offer_price'] !== null)
                                                <a href="{{ $principalOfferInfo['detail_url'] }}"
                                                   class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-100 text-amber-800 hover:bg-amber-200 border border-amber-200">
                                                    Ada penawaran baru (Rp {{ number_format((float) $principalOfferInfo['offer_price'], 0, ',', '.') }})
                                                </a>
                                            @elseif ($principalOfferInfo['availability_status'] === 'unavailable')
                                                <a href="{{ $principalOfferInfo['detail_url'] }}"
                                                   class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200">
                                                    Tidak Tersedia
                                                </a>
                                            @elseif ($principalOfferInfo['availability_status'] === 'discontinued')
                                                <a href="{{ $principalOfferInfo['detail_url'] }}"
                                                   class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200">
                                                    Discontinue
                                                </a>
                                            @elseif ($principalOfferInfo['availability_status'] === 'available')
                                                <a href="{{ $principalOfferInfo['detail_url'] }}"
                                                   class="inline-flex items-center text-[10px] font-semibold text-emerald-700 hover:text-emerald-900 underline decoration-emerald-300">
                                                    Detail Penawaran ↗
                                                </a>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3 px-3 text-slate-700 whitespace-pre-line leading-relaxed">
                                    {{ $item->clinical_justification ?: '-' }}
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    @if ($status === 'disetujui')
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            DISETUJUI
                                        </span>
                                    @elseif ($status === 'ditolak')
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-rose-50 text-rose-800 border border-rose-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                            DITOLAK
                                        </span>
                                    @elseif ($status === 'dipertimbangkan')
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-sky-50 text-sky-800 border border-sky-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                                            DIPERTIMBANGKAN
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                            Menunggu Telaah
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3 px-3 text-slate-700 leading-relaxed">
                                    <div class="whitespace-pre-line text-xs">{{ $item->review_notes ?: '-' }}</div>
                                    @if ($item->vendor_notes)
                                        <div class="mt-1 text-[10px] text-sky-700 bg-sky-50 px-2 py-0.5 rounded border border-sky-100">
                                            <strong>Principle:</strong> {{ $item->vendor_notes }}
                                        </div>
                                    @endif
                                    @if ($item->reviewer_name || $item->reviewed_at)
                                        <div class="text-[10px] text-slate-400 mt-1">
                                            {{ $item->reviewer_name ?? 'Tim Farmasi' }}
                                            @if ($item->reviewed_at)
                                                &bull; {{ \Carbon\Carbon::parse($item->reviewed_at)->translatedFormat('d/m/Y H:i') }}
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                <td class="sticky right-0 z-10 bg-white group-hover:bg-slate-50 transition-colors py-2.5 px-2 text-center whitespace-nowrap shadow-[-1px_0_0_0_#e2e8f0,-6px_0_12px_-4px_rgba(15,23,42,0.06)]">
                                    <x-action-menu :label="'Aksi untuk ' . $item->medicine_name" width-class="w-44">
                                        <button
                                            type="button"
                                            role="menuitem"
                                            @click="close(); openReviewModal(@js([
                                                'id' => $item->id,
                                                'medicine_name' => $item->medicine_name,
                                                'active_ingredient' => $item->active_ingredient,
                                                'principal_name' => $item->principal_name,
                                                'doctor_name' => $item->doctor_name,
                                                'review_status' => $status,
                                                'review_notes' => $item->review_notes ?? '',
                                                'vendor_notes' => $item->vendor_notes ?? '',
                                                'apol_price' => $item->apol_price !== null ? (float) $item->apol_price : '',
                                                'principle_offer_price' => $item->principle_offer_price !== null ? (float) $item->principle_offer_price : '',
                                                'principal_offer' => $principalOfferInfo,
                                                'principal_detail_url' => $principalDetailUrl,
                                            ]))"
                                            class="w-full flex items-center gap-2 px-3.5 py-2 text-left text-xs font-semibold text-emerald-800 hover:bg-emerald-50 cursor-pointer"
                                        >
                                            <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                                            </svg>
                                            <span>Telaah</span>
                                        </button>
                                        <button
                                            type="button"
                                            role="menuitem"
                                            @click="close(); openEditModal(@js([
                                                'id' => $item->id,
                                                'medicine_name' => $item->medicine_name,
                                                'sik2_medicine_code' => $item->sik2_medicine_code ?? '',
                                                'active_ingredient' => $item->active_ingredient ?? '',
                                                'principal_name' => $item->principal_name ?? '',
                                                'clinical_justification' => $item->clinical_justification ?? '',
                                            ]))"
                                            class="w-full flex items-center gap-2 px-3.5 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                                        >
                                            <svg class="w-4 h-4 text-slate-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                            <span>Edit</span>
                                        </button>
                                        <div class="my-1 border-t border-slate-100"></div>
                                        <button
                                            type="button"
                                            role="menuitem"
                                            @click="close(); deleteItem({{ $item->id }}, @js($item->medicine_name))"
                                            class="w-full flex items-center gap-2 px-3.5 py-2 text-left text-xs font-semibold text-rose-700 hover:bg-rose-50 cursor-pointer"
                                        >
                                            <svg class="w-4 h-4 text-rose-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                            <span>Hapus</span>
                                        </button>
                                    </x-action-menu>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="15" class="p-0 text-slate-400">
                                    <div class="sticky left-0 w-[100cqw] py-12 px-4 text-center">
                                        <p class="font-medium text-slate-600">Tidak ada usulan obat yang cocok dengan filter saat ini.</p>
                                        <p class="text-xs text-slate-400 mt-1">Coba ubah kata kunci atau hapus beberapa filter pencarian.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($items->hasPages())
                <div class="p-4 border-t border-slate-100 bg-slate-50/50">
                    {{ $items->links() }}
                </div>
            @endif
        </div>
        @endif

        <!-- Modal Telaah & Harga Principle -->
        <div x-show="showReviewModal"
             x-transition.opacity.duration.200ms
             @keydown.escape.window="if (showReviewModal) showReviewModal = false"
             class="fixed inset-0 m-0! z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
             style="display: none;">
            <div class="relative bg-white rounded-2xl max-w-lg w-full max-h-[90vh] flex flex-col shadow-2xl border border-slate-200 overflow-hidden"
                 @click.outside="showReviewModal = false">

                <div class="shrink-0 flex items-center justify-between px-6 py-4 border-b border-slate-100">
                    <h3 class="text-base font-bold text-slate-900">Telaah KFT &amp; Pemetaan Harga</h3>
                    <button type="button" @click="showReviewModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">&times;</button>
                </div>

                <form @submit.prevent="submitReview()" class="flex flex-col flex-1 min-h-0">
                    <div class="flex-1 min-h-0 overflow-y-auto always-visible-scrollbar px-6 py-4 space-y-4">
                        <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="text-slate-500">Nama Obat:</span>
                                <span class="font-bold text-emerald-950 text-right" x-text="reviewMedicineName"></span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-slate-500">Dokter Pengusul:</span>
                                <span class="font-medium text-slate-800 text-right" x-text="reviewDoctorName"></span>
                            </div>
                            <div class="flex items-center justify-between" x-show="reviewPrincipalName">
                                <span class="text-slate-500">Principle:</span>
                                <span class="font-medium text-slate-800 text-right" x-text="reviewPrincipalName"></span>
                            </div>
                        </div>

                        <div x-show="reviewPrincipalOffer || reviewPrincipalDetailUrl"
                             class="p-3 bg-emerald-50/60 rounded-xl border border-emerald-200 text-xs space-y-1.5"
                             style="display: none;">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-emerald-900">Info Portal Penawaran Principle</span>
                                <a x-show="reviewPrincipalDetailUrl"
                                   :href="reviewPrincipalDetailUrl"
                                   class="text-[11px] font-semibold text-emerald-700 hover:text-emerald-900 underline">
                                    Buka Detail Penawaran Principle ↗
                                </a>
                            </div>
                            <template x-if="reviewPrincipalOffer">
                                <div class="space-y-1 text-[11px] text-slate-700">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-slate-500">Ketersediaan:</span>
                                        <span class="font-semibold text-slate-800" x-text="reviewPrincipalOffer.availability_label"></span>
                                    </div>
                                    <div class="flex items-center justify-between gap-2" x-show="reviewPrincipalOffer.offer_price !== null">
                                        <span class="text-slate-500">Penawaran Asli Principle:</span>
                                        <span class="font-mono font-bold text-emerald-800" x-text="'Rp ' + Number(reviewPrincipalOffer.offer_price).toLocaleString('id-ID')"></span>
                                    </div>
                                    <div class="flex items-center justify-between gap-2" x-show="reviewPrincipalOffer.packaging_unit">
                                        <span class="text-slate-500">Kemasan / PPN:</span>
                                        <span class="font-medium text-slate-800" x-text="(reviewPrincipalOffer.packaging_unit || '-') + ' • ' + (reviewPrincipalOffer.ppn_label || '-')"></span>
                                    </div>
                                    <div x-show="reviewPrincipalOffer.principle_notes" class="text-slate-600 bg-white/80 rounded-lg px-2 py-1 border border-emerald-100">
                                        <span class="font-semibold">Catatan Principle:</span> <span x-text="reviewPrincipalOffer.principle_notes"></span>
                                    </div>
                                    <div class="flex items-center justify-between gap-2" x-show="reviewPrincipalOffer.pic_name || reviewPrincipalOffer.pic_phone">
                                        <span class="text-slate-500">PIC:</span>
                                        <span class="font-medium text-slate-800" x-text="[reviewPrincipalOffer.pic_name, reviewPrincipalOffer.pic_phone].filter(Boolean).join(' • ')"></span>
                                    </div>
                                    <div x-show="reviewPrincipalOffer.offer_letter_url">
                                        <a :href="reviewPrincipalOffer.offer_letter_url" target="_blank" rel="noopener noreferrer" class="text-sky-700 hover:underline font-medium">
                                            Lihat Surat Penawaran Resmi ↗
                                        </a>
                                    </div>
                                    <div class="text-[10px] text-slate-500" x-text="reviewPrincipalOffer.applied_to_recap_at ? ('Diterapkan ke rekap: ' + reviewPrincipalOffer.applied_to_recap_at + ' oleh ' + (reviewPrincipalOffer.applied_by || 'Admin')) : 'Belum diterapkan ke harga rekapitulasi'"></div>
                                </div>
                            </template>
                        </div>

                        <template x-if="reviewError">
                            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs" x-text="reviewError"></div>
                        </template>
                        <template x-if="reviewSuccess">
                            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs" x-text="reviewSuccess"></div>
                        </template>

                        <div class="space-y-3.5">
                            <div class="relative" x-data="{ statusOpen: false }">
                                <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Status Telaah</label>
                                <button type="button"
                                        @click="statusOpen = !statusOpen"
                                        class="w-full flex items-center justify-between h-[38px] px-3 rounded-xl border border-slate-300 bg-white text-xs text-slate-800 shadow-2xs hover:border-slate-400 focus:outline-hidden cursor-pointer">
                                    <span x-text="{ pending: 'Menunggu Telaah', disetujui: 'DISETUJUI', ditolak: 'DITOLAK', dipertimbangkan: 'DIPERTIMBANGKAN' }[reviewStatus] || 'Menunggu Telaah'"></span>
                                    <svg class="w-4 h-4 text-slate-400 transition-transform" :class="{ 'rotate-180': statusOpen }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>
                                <div x-show="statusOpen"
                                     @click.outside="statusOpen = false"
                                     class="absolute z-30 mt-1 w-full bg-white rounded-xl border border-slate-200 shadow-lg py-1 text-xs"
                                     style="display: none;">
                                    <div @click="reviewStatus = 'pending'; statusOpen = false" class="px-3 py-2 cursor-pointer hover:bg-amber-50 text-amber-900">Menunggu Telaah</div>
                                    <div @click="reviewStatus = 'disetujui'; statusOpen = false" class="px-3 py-2 cursor-pointer hover:bg-emerald-50 text-emerald-900">DISETUJUI</div>
                                    <div @click="reviewStatus = 'ditolak'; statusOpen = false" class="px-3 py-2 cursor-pointer hover:bg-rose-50 text-rose-900">DITOLAK</div>
                                    <div @click="reviewStatus = 'dipertimbangkan'; statusOpen = false" class="px-3 py-2 cursor-pointer hover:bg-sky-50 text-sky-900">DIPERTIMBANGKAN</div>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Harga APOL (Rp)</label>
                                    <input type="number" step="0.01" min="0" x-model="reviewApolPrice" placeholder="Contoh: 12000"
                                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs text-slate-800 focus:border-emerald-600 focus:outline-hidden">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Harga Penawaran Principle (Rp)</label>
                                    <input type="number" step="0.01" min="0" x-model="reviewPrincipleOfferPrice" placeholder="Contoh: 11500"
                                           class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs text-slate-800 focus:border-emerald-600 focus:outline-hidden">
                                </div>
                            </div>

                            <div class="space-y-1.5 text-[11px] text-slate-700 bg-slate-50 p-3 rounded-xl border border-slate-200">
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" x-model="applyApolToSameIngredient" class="rounded border-slate-300 text-emerald-600">
                                    <span>Terapkan Harga APOL ke seluruh obat dengan bahan aktif yang sama pada periode ini</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" x-model="applyPriceToSameMedicine" class="rounded border-slate-300 text-emerald-600">
                                    <span>Terapkan Harga &amp; Catatan Principle ke obat &amp; principle yang sama pada periode ini</span>
                                </label>
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Catatan Farmasi untuk Principle (Ekspor Vendor)</label>
                                <textarea x-model="reviewVendorNotes" rows="2" maxlength="2000" placeholder="Catatan khusus untuk penawaran principle..."
                                          class="w-full rounded-xl border border-slate-300 p-2.5 text-xs text-slate-800 focus:border-emerald-600 focus:outline-hidden"></textarea>
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Catatan Pertimbangan Internal KFT</label>
                                <textarea x-model="reviewNotes" rows="3" maxlength="2000" placeholder="Catatan telaah KFT..."
                                          class="w-full rounded-xl border border-slate-300 p-2.5 text-xs text-slate-800 focus:border-emerald-600 focus:outline-hidden"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="shrink-0 px-6 py-3.5 border-t border-slate-100 bg-slate-50/70 flex items-center justify-end gap-2">
                        <button type="button" @click="showReviewModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-semibold cursor-pointer">Batal</button>
                        <button type="submit" :disabled="reviewLoading" class="px-4 py-2 bg-emerald-700 hover:bg-emerald-800 disabled:opacity-50 text-white rounded-xl text-xs font-semibold cursor-pointer">
                            <span x-text="reviewLoading ? 'Menyimpan...' : 'Simpan Telaah'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Edit Item (Admin) -->
        <div x-show="showEditModal"
             x-transition.opacity
             class="fixed inset-0 m-0! z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs"
             style="display: none;">
            <div @click.outside="showEditModal = false" class="bg-white rounded-2xl max-w-lg w-full max-h-[90vh] overflow-y-auto always-visible-scrollbar p-6 shadow-2xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-base font-bold text-slate-900">Edit Data Item Usulan</h3>
                    <button type="button" @click="showEditModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">&times;</button>
                </div>

                <template x-if="editError">
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs" x-text="editError"></div>
                </template>

                <form @submit.prevent="submitEdit()" class="space-y-3.5">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Obat <span class="text-rose-500">*</span></label>
                        <input type="text" x-model="editForm.medicine_name" @input="editForm.sik2_medicine_code = ''" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Bahan Aktif</label>
                        <input type="text" x-model="editForm.active_ingredient" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Principle / Pabrik</label>
                        <input type="text" x-model="editForm.principal_name" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan Klinis</label>
                        <textarea x-model="editForm.clinical_justification" rows="3" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showEditModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-semibold cursor-pointer">Batal</button>
                        <button type="submit" :disabled="editLoading" class="px-4 py-2 rounded-xl bg-emerald-700 text-white text-xs font-semibold cursor-pointer disabled:opacity-50">
                            <span x-text="editLoading ? 'Menyimpan...' : 'Simpan Perubahan'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        @if (Route::has('exports.principle'))
        <!-- Modal Export per Principle -->
        <div x-show="showPrincipleExportModal"
             x-transition.opacity
             class="fixed inset-0 m-0! z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs"
             style="display: none;">
            <div @click.outside="showPrincipleExportModal = false" class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-base font-bold text-slate-900">Export Laporan per Principle</h3>
                    <button type="button" @click="showPrincipleExportModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">&times;</button>
                </div>

                <p class="text-xs text-slate-600">
                    File ekspor khusus principle terdeduplikasi otomatis dan menyembunyikan Harga Beli SIMRS, nama dokter pengusul, serta catatan telaah internal KFT.
                </p>

                <form method="GET" action="{{ route('exports.principle') }}" class="space-y-4">
                    <input type="hidden" name="mode" value="single">
                    @if (!empty($filters['period_year']))
                        <input type="hidden" name="period_year" value="{{ $filters['period_year'] }}">
                    @endif
                    @if (!empty($filters['review_status']))
                        <input type="hidden" name="review_status" value="{{ $filters['review_status'] }}">
                    @endif
                    @if (!empty($filters['search']))
                        <input type="hidden" name="search" value="{{ $filters['search'] }}">
                    @endif
                    @php
                        $principleOptions = collect($exportPrincipals)
                            ->map(fn (string $p): array => ['value' => $p, 'label' => $p])
                            ->when($hasItemsWithoutPrincipal, fn ($col) => $col->push(['value' => '__tanpa_principle__', 'label' => 'Tanpa Principle']))
                            ->values()
                            ->all();
                        $defaultPrincipal = $principleOptions[0]['value'] ?? '__tanpa_principle__';
                    @endphp
                    <x-custom-select
                        name="principal"
                        label="Pilih Principle"
                        :options="$principleOptions"
                        :selected="$defaultPrincipal"
                        placeholder="Pilih Principle"
                        search-placeholder="Cari principle..." />
                    <div class="flex flex-col sm:flex-row items-center justify-between gap-2 pt-2 border-t border-slate-100">
                        <a href="{{ route('exports.principle', array_filter(['mode' => 'all_zip', 'period_year' => $filters['period_year'] ?? null, 'review_status' => $filters['review_status'] ?? null, 'search' => $filters['search'] ?? null])) }}"
                           class="w-full sm:w-auto text-center px-3.5 py-2 rounded-xl border border-emerald-600 text-emerald-800 hover:bg-emerald-50 text-xs font-semibold">
                            Unduh Semua Principle (ZIP)
                        </a>
                        <button type="submit" class="w-full sm:w-auto px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold cursor-pointer">
                            Unduh 1 Principle (XLSX)
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif
    </div>

    <script>
        function recapPage() {
            return {
                tabsOpen: window.innerWidth >= 768,
                filterOpen: window.innerWidth >= 768,
                consensusFilterOpen: window.innerWidth >= 768,
                showPrincipleExportModal: false,

                showReviewModal: false,
                reviewItemId: null,
                reviewMedicineName: '',
                reviewPrincipalName: '',
                reviewDoctorName: '',
                reviewStatus: 'pending',
                reviewNotes: '',
                reviewVendorNotes: '',
                reviewApolPrice: '',
                reviewPrincipleOfferPrice: '',
                reviewPrincipalOffer: null,
                reviewPrincipalDetailUrl: null,
                applyApolToSameIngredient: false,
                applyPriceToSameMedicine: true,
                reviewLoading: false,
                reviewError: '',
                reviewSuccess: '',

                showEditModal: false,
                editLoading: false,
                editError: '',
                editForm: {
                    id: null,
                    medicine_name: '',
                    sik2_medicine_code: '',
                    active_ingredient: '',
                    principal_name: '',
                    clinical_justification: '',
                },

                openReviewModal(item) {
                    this.reviewItemId = item.id;
                    this.reviewMedicineName = item.medicine_name;
                    this.reviewPrincipalName = item.principal_name || '';
                    this.reviewDoctorName = item.doctor_name;
                    this.reviewStatus = item.review_status || 'pending';
                    this.reviewNotes = item.review_notes || '';
                    this.reviewVendorNotes = item.vendor_notes || '';
                    this.reviewApolPrice = item.apol_price !== '' && item.apol_price !== null ? item.apol_price : '';
                    this.reviewPrincipleOfferPrice = item.principle_offer_price !== '' && item.principle_offer_price !== null ? item.principle_offer_price : '';
                    this.reviewPrincipalOffer = item.principal_offer || null;
                    this.reviewPrincipalDetailUrl = item.principal_detail_url || null;
                    this.applyApolToSameIngredient = false;
                    this.applyPriceToSameMedicine = true;
                    this.reviewError = '';
                    this.reviewSuccess = '';
                    this.showReviewModal = true;
                },

                submitReview() {
                    if (!this.reviewItemId) return;
                    this.reviewLoading = true;
                    this.reviewError = '';
                    this.reviewSuccess = '';

                    fetch('{{ url("/proposals/items") }}/' + this.reviewItemId + '/review', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            review_status: this.reviewStatus,
                            review_notes: this.reviewNotes,
                            vendor_notes: this.reviewVendorNotes,
                            apol_price: this.reviewApolPrice === '' ? null : this.reviewApolPrice,
                            principle_offer_price: this.reviewPrincipleOfferPrice === '' ? null : this.reviewPrincipleOfferPrice,
                            apply_apol_to_same_ingredient: this.applyApolToSameIngredient,
                            apply_price_to_same_medicine: this.applyPriceToSameMedicine
                        })
                    })
                    .then(async (res) => {
                        const data = await res.json().catch(() => ({}));
                        return { ok: res.ok, data };
                    })
                    .then(({ ok, data }) => {
                        this.reviewLoading = false;
                        if (ok && data.success) {
                            this.reviewSuccess = 'Telaah & harga berhasil disimpan!';
                            setTimeout(() => window.location.reload(), 400);
                        } else {
                            this.reviewError = data.message || 'Gagal menyimpan telaah.';
                        }
                    })
                    .catch(() => {
                        this.reviewLoading = false;
                        this.reviewError = 'Terjadi kesalahan jaringan.';
                    });
                },

                openEditModal(item) {
                    this.editError = '';
                    this.editForm = {
                        id: item.id,
                        medicine_name: item.medicine_name || '',
                        sik2_medicine_code: item.sik2_medicine_code || '',
                        active_ingredient: item.active_ingredient || '',
                        principal_name: item.principal_name || '',
                        clinical_justification: item.clinical_justification || '',
                    };
                    this.showEditModal = true;
                },

                submitEdit() {
                    if (!this.editForm.id) return;
                    this.editLoading = true;
                    this.editError = '';

                    fetch('{{ url("/proposals/items") }}/' + this.editForm.id, {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            medicine_name: this.editForm.medicine_name,
                            sik2_medicine_code: this.editForm.sik2_medicine_code || null,
                            active_ingredient: this.editForm.active_ingredient || null,
                            principal_name: this.editForm.principal_name || null,
                            clinical_justification: this.editForm.clinical_justification || null,
                        })
                    })
                    .then(async (res) => {
                        const data = await res.json().catch(() => ({}));
                        return { ok: res.ok, data };
                    })
                    .then(({ ok, data }) => {
                        this.editLoading = false;
                        if (ok && data.success) {
                            window.location.reload();
                        } else {
                            this.editError = data.message || 'Gagal memperbarui item.';
                        }
                    })
                    .catch(() => {
                        this.editLoading = false;
                        this.editError = 'Terjadi kesalahan jaringan.';
                    });
                },

                deleteItem(id, name) {
                    if (!confirm(`Hapus item usulan "${name}"?`)) return;

                    fetch('{{ url("/proposals/items") }}/' + id, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        }
                    })
                    .then(async (res) => {
                        const data = await res.json().catch(() => ({}));
                        return { ok: res.ok, data };
                    })
                    .then(({ ok, data }) => {
                        if (ok && data.success) {
                            window.location.reload();
                        } else {
                            alert(data.message || 'Gagal menghapus item.');
                        }
                    })
                    .catch(() => alert('Terjadi kesalahan jaringan.'));
                },
            };
        }
    </script>
</x-layout>
