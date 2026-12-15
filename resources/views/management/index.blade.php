<x-layout title="Manajemen Formulir" activeTab="management">
    @php
        $periodData = [
            'periodYear' => $selectedYear,
            'openStartsAt' => $openStartsAt,
            'openEndsAt' => $openEndsAt,
            'isOpen' => (bool) $period->is_open,
            'updatedBy' => $period->updated_by ?? '-',
            'liveStatusType' => $liveStatus['type'],
            'liveStatusLabel' => $liveStatus['label'],
            'updateUrl' => route('management.period.update'),
            'csrfToken' => csrf_token(),
        ];
    @endphp
    <script id="management-wa-messages" type="application/json">@json((object) $waMessagesMap)</script>
    <script id="management-wa-status" type="application/json">@json((object) $waStatusMap)</script>
    <script id="management-period-data" type="application/json">@json($periodData)</script>

    <div x-data="managementPage()" class="space-y-6">
        <!-- Toast Notification -->
        <div
            x-show="toastMessage !== ''"
            x-cloak
            x-transition
            :class="toastType === 'error' ? 'bg-rose-800 border-rose-600/40' : 'bg-emerald-800 border-emerald-600/40'"
            class="fixed bottom-5 right-5 z-50 rounded-xl text-white px-4 py-3 text-sm font-semibold shadow-lg border"
            x-text="toastMessage"
        ></div>

        <!-- Flash Alerts -->
        @if (session('status'))
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800 font-medium">
                {{ session('status') }}
            </div>
        @endif

        @if (session('error'))
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800 font-medium">
                {{ session('error') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Card 1: Pengaturan Jadwal Pembukaan Formulir (Primary Control) -->
        <section class="bg-white rounded-2xl shadow-xs border border-slate-200 p-5 sm:p-6 space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Jadwal Pembukaan Formulir</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Atur tahun formularium, rentang tanggal pembukaan, dan saklar akses formulir dokter.
                    </p>
                </div>

                <span
                    :class="liveStatusBadgeClass()"
                    class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border transition-colors"
                    x-text="liveStatusLabel"
                ></span>
            </div>

            <div class="space-y-4">
                <div>
                    <label for="period_year" class="block text-xs font-semibold text-slate-700 mb-1">Tahun Formularium</label>
                    <select
                        id="period_year"
                        name="period_year"
                        onchange="window.location.href = '{{ route('management.index') }}?year=' + this.value"
                        class="w-full sm:w-56 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                    >
                        @foreach ($availableYears as $yearOption)
                            <option value="{{ $yearOption }}" @selected($selectedYear === $yearOption)>{{ $yearOption }}</option>
                        @endforeach
                    </select>
                </div>

                <form method="POST" action="{{ route('management.period.update') }}" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="period_year" value="{{ $selectedYear }}">
                    <input type="hidden" name="is_open" :value="isOpen ? '1' : '0'">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="open_starts_at" class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Mulai Pembukaan</label>
                            <input
                                id="open_starts_at"
                                type="date"
                                name="open_starts_at"
                                x-model="openStartsAt"
                                min="{{ ($selectedYear - 1) . '-01-01' }}"
                                max="{{ $selectedYear . '-12-31' }}"
                                required
                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                            >
                        </div>

                        <div>
                            <label for="open_ends_at" class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Selesai Pembukaan</label>
                            <input
                                id="open_ends_at"
                                type="date"
                                name="open_ends_at"
                                x-model="openEndsAt"
                                min="{{ ($selectedYear - 1) . '-01-01' }}"
                                max="{{ $selectedYear . '-12-31' }}"
                                required
                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                            >
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p x-show="hasUnsavedDates()" x-cloak class="text-xs font-medium text-amber-700">
                            Ada perubahan tanggal yang belum disimpan. Klik Simpan Jadwal untuk memperbarui template WA.
                        </p>
                        <button
                            type="submit"
                            class="ml-auto px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold shadow-xs transition cursor-pointer"
                        >
                            Simpan Jadwal
                        </button>
                    </div>
                </form>

                <div class="flex items-center justify-between gap-4 rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">Status Formulir Dibuka</p>
                        <p class="text-xs text-slate-500">Aktifkan agar dokter dapat login &amp; mengisi usulan pada rentang tanggal pembukaan.</p>
                    </div>
                    <div class="flex items-center gap-3 shrink-0">
                        <span
                            class="text-xs font-semibold transition-colors"
                            :class="isOpen ? 'text-emerald-700' : 'text-slate-500'"
                            x-text="isOpen ? 'Dibuka' : 'Ditutup'"
                        ></span>
                        <button
                            type="button"
                            role="switch"
                            aria-label="Status Formulir Dibuka"
                            :aria-checked="isOpen.toString()"
                            :disabled="isSavingPeriod"
                            @click="togglePeriodOpen()"
                            :class="isOpen ? 'bg-emerald-600' : 'bg-slate-300'"
                            class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2 disabled:opacity-60 disabled:cursor-wait"
                        >
                            <span
                                aria-hidden="true"
                                :class="isOpen ? 'translate-x-5' : 'translate-x-0'"
                                class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow-sm ring-0 transition duration-200 ease-in-out"
                            ></span>
                        </button>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-1">
                    <p class="text-xs text-slate-400">
                        Diperbarui oleh: <span class="font-medium text-slate-600" x-text="updatedBy"></span>
                    </p>
                    <span
                        x-show="isSavingPeriod"
                        x-cloak
                        class="text-xs font-medium text-emerald-700"
                    >
                        Menyimpan...
                    </span>
                </div>
            </div>
        </section>

        <!-- Card 2: Status & Sinkronisasi SIMRS (sik2) -->
        <section class="bg-white rounded-2xl shadow-xs border border-slate-200 p-5 sm:p-6 flex flex-col justify-between space-y-5">
            <div>
                <h2 class="text-base font-bold text-slate-900">Sinkronisasi Data SIMRS</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Cache lokal dokter aktif, obat non-alkes, dan principle dari database SIMRS Khanza (read-only).
                </p>

                <div class="grid grid-cols-3 gap-3 mt-4">
                    <div class="rounded-xl bg-emerald-50/70 border border-emerald-100 p-3 text-center">
                        <p class="text-2xl font-bold text-emerald-800">{{ number_format($syncStats['active_doctors_count']) }}</p>
                        <p class="text-xs font-medium text-emerald-700 mt-0.5">Dokter Aktif</p>
                    </div>
                    <div class="rounded-xl bg-sky-50/70 border border-sky-100 p-3 text-center">
                        <p class="text-2xl font-bold text-sky-800">{{ number_format($syncStats['active_medicines_count']) }}</p>
                        <p class="text-xs font-medium text-sky-700 mt-0.5">Obat Aktif</p>
                    </div>
                    <div class="rounded-xl bg-amber-50/70 border border-amber-100 p-3 text-center">
                        <p class="text-2xl font-bold text-amber-800">{{ number_format($syncStats['principals_count']) }}</p>
                        <p class="text-xs font-medium text-amber-700 mt-0.5">Principle</p>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
                <p class="text-xs text-slate-500">
                    Sync terakhir:
                    <span class="font-semibold text-slate-700">
                        {{ $syncStats['last_synced_at'] ? $syncStats['last_synced_at']->format('d/m/Y H:i') . ' WIB' : 'Belum pernah disinkronkan' }}
                    </span>
                </p>

                <form method="POST" action="{{ route('management.sync-sik2') }}">
                    @csrf
                    <input type="hidden" name="period_year" value="{{ $selectedYear }}">
                    <button
                        type="submit"
                        class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-sm font-semibold shadow-xs transition cursor-pointer"
                    >
                        Sync Data SIMRS
                    </button>
                </form>
            </div>
        </section>

        <!-- Card 3: Daftar Dokter & Pengelolaan Passcode -->
        <section class="bg-white rounded-2xl shadow-xs border border-slate-200 overflow-hidden">
            <div class="p-5 sm:p-6 border-b border-slate-200 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Pengelolaan Passcode Dokter — Formularium {{ $selectedYear }}</h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Generate passcode 6 digit unik untuk tiap dokter dan bagikan tautan beserta passcode melalui WhatsApp.
                        </p>
                    </div>

                    <form method="POST" action="{{ route('management.passcodes.generate-all') }}">
                        @csrf
                        <input type="hidden" name="period_year" value="{{ $selectedYear }}">
                        <button
                            type="submit"
                            class="px-4 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold shadow-xs transition cursor-pointer whitespace-nowrap"
                        >
                            Generate Passcode Semua Dokter
                        </button>
                    </form>
                </div>

                <!-- Search & Filter Bar -->
                <form method="GET" action="{{ route('management.index') }}" class="flex flex-col sm:flex-row gap-3">
                    <input type="hidden" name="year" value="{{ $selectedYear }}">
                    <div class="flex-1">
                        <input
                            type="text"
                            name="search"
                            value="{{ $filters['search'] }}"
                            placeholder="Cari nama dokter atau spesialisasi..."
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-800 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                        >
                    </div>
                    <div class="sm:w-56">
                        <select
                            name="status"
                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                        >
                            <option value="all" @selected($filters['status'] === 'all')>Semua Status</option>
                            <option value="has_passcode" @selected($filters['status'] === 'has_passcode')>Sudah Punya Passcode</option>
                            <option value="no_passcode" @selected($filters['status'] === 'no_passcode')>Belum Punya Passcode</option>
                            <option value="wa_not_sent" @selected($filters['status'] === 'wa_not_sent')>Belum Dikirim WA</option>
                            <option value="wa_sent" @selected($filters['status'] === 'wa_sent')>Sudah Dikirim WA</option>
                            <option value="submitted" @selected($filters['status'] === 'submitted')>Sudah Mengisi Usulan</option>
                        </select>
                    </div>
                    <button
                        type="submit"
                        class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-semibold transition cursor-pointer"
                    >
                        Filter
                    </button>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold text-slate-600 uppercase tracking-wider">
                        <tr>
                            <th class="px-5 py-3">Dokter</th>
                            <th class="px-4 py-3">No. Telepon</th>
                            <th class="px-4 py-3">Passcode</th>
                            <th class="px-4 py-3">Status Pengisian</th>
                            <th class="px-5 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($doctorRows as $row)
                            @php
                                /** @var \App\Models\Doctor $doc */
                                $doc = $row['doctor'];
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="px-5 py-3.5">
                                    <p class="font-semibold text-slate-900">{{ $doc->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $doc->specialty ?? 'Dokter Umum / Lainnya' }}</p>
                                </td>
                                <td class="px-4 py-3.5 text-slate-700 font-mono text-xs">
                                    {{ $doc->phone ?? '-' }}
                                </td>
                                <td class="px-4 py-3.5">
                                    @if ($row['plain_code'] !== null)
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 font-mono text-sm font-bold tracking-widest text-emerald-800">
                                            {{ $row['plain_code'] }}
                                        </span>
                                    @else
                                        <span class="text-xs text-slate-400 italic">Belum dibuat</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5">
                                    @if ($row['has_submitted'])
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                                            Sudah Mengisi — {{ $row['submitted_items_count'] }} obat
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-600">
                                            Belum Mengisi
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        @if ($row['plain_code'] !== null)
                                            <button
                                                type="button"
                                                @click="copyWaMessage({{ $doc->id }})"
                                                :title="waTooltipFor({{ $doc->id }}, 'Salin pesan undangan WhatsApp')"
                                                :class="isWaMethodActive({{ $doc->id }}, 'copy_wa')
                                                    ? 'bg-emerald-50 border border-emerald-300 text-emerald-800 hover:bg-emerald-100'
                                                    : 'bg-slate-100 hover:bg-slate-200 text-slate-700 border border-transparent'"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer"
                                            >
                                                <svg
                                                    x-show="isWaMethodActive({{ $doc->id }}, 'copy_wa')"
                                                    x-cloak
                                                    class="w-3.5 h-3.5 text-emerald-700 shrink-0"
                                                    viewBox="0 0 20 20"
                                                    fill="currentColor"
                                                    aria-hidden="true"
                                                >
                                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                                                </svg>
                                                <span>Copy WA</span>
                                            </button>

                                            @if ($row['wa_url'] !== null)
                                                <a
                                                    href="{{ $row['wa_url'] }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    @click="markWaSent({{ $doc->id }}, 'wa_me', true)"
                                                    :title="waTooltipFor({{ $doc->id }}, 'Buka WhatsApp (wa.me)')"
                                                    :class="isWaMethodActive({{ $doc->id }}, 'wa_me')
                                                        ? 'bg-emerald-700 hover:bg-emerald-800 text-white ring-2 ring-emerald-300'
                                                        : 'bg-emerald-600 hover:bg-emerald-700 text-white'"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition"
                                                >
                                                    <svg
                                                        x-show="isWaMethodActive({{ $doc->id }}, 'wa_me')"
                                                        x-cloak
                                                        class="w-3.5 h-3.5 text-emerald-100 shrink-0"
                                                        viewBox="0 0 20 20"
                                                        fill="currentColor"
                                                        aria-hidden="true"
                                                    >
                                                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                                                    </svg>
                                                    <span>wa.me</span>
                                                </a>
                                            @else
                                                <button
                                                    type="button"
                                                    disabled
                                                    title="Nomor telepon dokter belum tersedia / tidak valid"
                                                    class="px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-400 text-xs font-semibold cursor-not-allowed"
                                                >
                                                    wa.me
                                                </button>
                                            @endif

                                            <button
                                                type="button"
                                                @click="toggleWaManual({{ $doc->id }})"
                                                :disabled="isUpdatingWa({{ $doc->id }})"
                                                :title="waManualToggleTooltip({{ $doc->id }})"
                                                :aria-label="waManualToggleTooltip({{ $doc->id }})"
                                                :class="isWaSent({{ $doc->id }})
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-300 hover:bg-rose-50 hover:text-rose-700 hover:border-rose-300'
                                                    : 'bg-white text-slate-400 border-slate-200 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-300'"
                                                class="inline-flex items-center justify-center p-1.5 rounded-lg border transition cursor-pointer disabled:opacity-50 disabled:cursor-wait"
                                            >
                                                <svg
                                                    x-show="isWaSent({{ $doc->id }})"
                                                    x-cloak
                                                    class="w-4 h-4"
                                                    viewBox="0 0 20 20"
                                                    fill="currentColor"
                                                    aria-hidden="true"
                                                >
                                                    <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
                                                </svg>
                                                <svg
                                                    x-show="!isWaSent({{ $doc->id }})"
                                                    x-cloak
                                                    class="w-4 h-4"
                                                    viewBox="0 0 20 20"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    stroke-width="1.5"
                                                    aria-hidden="true"
                                                >
                                                    <circle cx="10" cy="10" r="7.25" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m7.25 10.25 1.85 1.85 3.65-4.1" />
                                                </svg>
                                            </button>
                                        @endif

                                        <form
                                            method="POST"
                                            action="{{ route('management.passcodes.regenerate', $doc) }}"
                                            @submit.prevent="if (confirm('Buat ulang passcode untuk ' + @js($doc->name) + '? Passcode lama tidak akan berlaku lagi.')) $el.submit()"
                                        >
                                            @csrf
                                            <input type="hidden" name="period_year" value="{{ $selectedYear }}">
                                            <button
                                                type="submit"
                                                class="px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-xs font-semibold transition cursor-pointer"
                                            >
                                                {{ $row['plain_code'] !== null ? 'Regenerate' : 'Generate' }}
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-8 text-center text-sm text-slate-500">
                                    Tidak ada dokter aktif yang sesuai dengan filter saat ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <script>
        function managementPage() {
            const waMessages = JSON.parse(document.getElementById('management-wa-messages')?.textContent || '{}');
            const waStatuses = JSON.parse(document.getElementById('management-wa-status')?.textContent || '{}');
            const initial = JSON.parse(document.getElementById('management-period-data')?.textContent || '{}');

            return {
                waMessages,
                waStatuses,
                waUpdatingIds: {},
                waRequestSeq: {},
                periodYear: initial.periodYear,
                openStartsAt: initial.openStartsAt || '',
                openEndsAt: initial.openEndsAt || '',
                savedOpenStartsAt: initial.openStartsAt || '',
                savedOpenEndsAt: initial.openEndsAt || '',
                isOpen: Boolean(initial.isOpen),
                updatedBy: initial.updatedBy || '-',
                liveStatusType: initial.liveStatusType || 'closed',
                liveStatusLabel: initial.liveStatusLabel || '',
                updateUrl: initial.updateUrl,
                csrfToken: initial.csrfToken,
                isSavingPeriod: false,
                toastMessage: '',
                toastType: 'success',
                toastTimeout: null,

                liveStatusBadgeClass() {
                    switch (this.liveStatusType) {
                        case 'active':
                            return 'bg-emerald-100 text-emerald-800 border-emerald-200';
                        case 'scheduled':
                            return 'bg-amber-100 text-amber-800 border-amber-200';
                        case 'closed':
                            return 'bg-rose-100 text-rose-800 border-rose-200';
                        default:
                            return 'bg-slate-100 text-slate-700 border-slate-200';
                    }
                },

                hasUnsavedDates() {
                    return this.openStartsAt !== this.savedOpenStartsAt || this.openEndsAt !== this.savedOpenEndsAt;
                },

                async togglePeriodOpen() {
                    if (this.isSavingPeriod) return;
                    const previousOpen = this.isOpen;
                    this.isOpen = !this.isOpen;
                    const saved = await this.savePeriod();
                    if (!saved) {
                        this.isOpen = previousOpen;
                    }
                },

                async savePeriod() {
                    this.isSavingPeriod = true;
                    try {
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrfToken;
                        const response = await fetch(this.updateUrl, {
                            method: 'PUT',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrf,
                            },
                            body: JSON.stringify({
                                period_year: this.periodYear,
                                open_starts_at: this.savedOpenStartsAt,
                                open_ends_at: this.savedOpenEndsAt,
                                is_open: this.isOpen ? 1 : 0,
                            }),
                        });

                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) {
                            this.showToast(data.message || 'Gagal menyimpan pengaturan periode.', 'error');
                            return false;
                        }

                        if (data.period) {
                            this.savedOpenStartsAt = data.period.open_starts_at || this.savedOpenStartsAt;
                            this.savedOpenEndsAt = data.period.open_ends_at || this.savedOpenEndsAt;
                            this.isOpen = Boolean(data.period.is_open);
                            this.updatedBy = data.period.updated_by || '-';
                        }
                        if (data.live_status) {
                            this.liveStatusType = data.live_status.type;
                            this.liveStatusLabel = data.live_status.label;
                        }

                        this.showToast(data.message || 'Pengaturan periode berhasil disimpan.', 'success');
                        return true;
                    } catch (e) {
                        this.showToast('Terjadi kesalahan jaringan saat menyimpan pengaturan.', 'error');
                        return false;
                    } finally {
                        this.isSavingPeriod = false;
                    }
                },

                async copyWaMessage(doctorId) {
                    const msg = this.waMessages[String(doctorId)];
                    if (!msg) return;
                    try {
                        await navigator.clipboard.writeText(msg);
                        this.showToast('Pesan WhatsApp berhasil disalin');
                        await this.markWaSent(doctorId, 'copy_wa', false, true);
                    } catch (e) {
                        const ta = document.createElement('textarea');
                        ta.value = msg;
                        ta.style.position = 'fixed';
                        ta.style.opacity = '0';
                        document.body.appendChild(ta);
                        ta.select();
                        const copied = document.execCommand('copy');
                        document.body.removeChild(ta);
                        if (!copied) {
                            this.showToast('Gagal menyalin pesan WhatsApp.', 'error');
                            return;
                        }
                        this.showToast('Pesan WhatsApp berhasil disalin');
                        await this.markWaSent(doctorId, 'copy_wa', false, true);
                    }
                },

                waStatusFor(doctorId) {
                    return this.waStatuses[String(doctorId)] || null;
                },

                isWaSent(doctorId) {
                    return Boolean(this.waStatusFor(doctorId)?.sent);
                },

                isWaMethodActive(doctorId, method) {
                    const status = this.waStatusFor(doctorId);
                    return Boolean(status?.sent && status?.method === method);
                },

                isUpdatingWa(doctorId) {
                    return Boolean(this.waUpdatingIds[String(doctorId)]);
                },

                waTooltipFor(doctorId, fallbackLabel) {
                    const status = this.waStatusFor(doctorId);
                    if (status?.sent && status?.method_label && status?.sent_at_label) {
                        return `Terkirim via ${status.method_label} (${status.sent_at_label})`;
                    }
                    return fallbackLabel;
                },

                waManualToggleTooltip(doctorId) {
                    const status = this.waStatusFor(doctorId);
                    if (status?.sent && status?.method_label && status?.sent_at_label) {
                        return `Terkirim via ${status.method_label} (${status.sent_at_label}) — Klik untuk reset ke Belum Dikirim`;
                    }
                    return 'Tandai sudah dikirim secara manual';
                },

                async markWaSent(doctorId, method, keepalive = false, silentToast = false) {
                    await this.updateWaStatus(doctorId, 'mark', method, keepalive, silentToast);
                },

                async toggleWaManual(doctorId) {
                    if (this.isUpdatingWa(doctorId)) return;
                    if (this.isWaSent(doctorId)) {
                        await this.updateWaStatus(doctorId, 'reset');
                    } else {
                        await this.updateWaStatus(doctorId, 'mark', 'manual');
                    }
                },

                async updateWaStatus(doctorId, action, method = null, keepalive = false, silentToast = false) {
                    const key = String(doctorId);
                    const status = this.waStatusFor(doctorId);
                    if (!status?.update_url) return;

                    const seq = (this.waRequestSeq[key] || 0) + 1;
                    this.waRequestSeq[key] = seq;
                    this.waUpdatingIds = { ...this.waUpdatingIds, [key]: true };
                    try {
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrfToken;
                        const response = await fetch(status.update_url, {
                            method: 'PATCH',
                            keepalive,
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrf,
                            },
                            body: JSON.stringify({
                                period_year: this.periodYear,
                                action,
                                method,
                            }),
                        });

                        const data = await response.json().catch(() => ({}));
                        if (this.waRequestSeq[key] !== seq) {
                            return;
                        }

                        if (!response.ok) {
                            this.showToast(data.message || 'Gagal memperbarui status pengiriman WA.', 'error');
                            return;
                        }

                        if (data.wa_status) {
                            this.waStatuses = { ...this.waStatuses, [key]: data.wa_status };
                        }

                        if (!silentToast && data.message) {
                            this.showToast(data.message, 'success');
                        }
                    } catch (e) {
                        if (this.waRequestSeq[key] === seq) {
                            this.showToast('Terjadi kesalahan jaringan saat memperbarui status WA.', 'error');
                        }
                    } finally {
                        if (this.waRequestSeq[key] === seq) {
                            const nextUpdating = { ...this.waUpdatingIds };
                            delete nextUpdating[key];
                            this.waUpdatingIds = nextUpdating;
                        }
                    }
                },

                showToast(message, type = 'success') {
                    this.toastMessage = message;
                    this.toastType = type;
                    if (this.toastTimeout) clearTimeout(this.toastTimeout);
                    this.toastTimeout = setTimeout(() => {
                        this.toastMessage = '';
                    }, 3000);
                },
            };
        }
    </script>
</x-layout>
