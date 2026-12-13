<x-layout title="Manajemen Formulir" activeTab="management">
    <script id="management-wa-messages" type="application/json">@json($waMessagesMap)</script>

    <div
        x-data="{
            waMessages: JSON.parse(document.getElementById('management-wa-messages')?.textContent || '{}'),
            toastMessage: '',
            toastTimeout: null,
            async copyWaMessage(doctorId) {
                const msg = this.waMessages[String(doctorId)];
                if (!msg) return;
                try {
                    await navigator.clipboard.writeText(msg);
                    this.showToast('Pesan WhatsApp berhasil disalin');
                } catch (e) {
                    const ta = document.createElement('textarea');
                    ta.value = msg;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                    this.showToast('Pesan WhatsApp berhasil disalin');
                }
            },
            showToast(message) {
                this.toastMessage = message;
                if (this.toastTimeout) clearTimeout(this.toastTimeout);
                this.toastTimeout = setTimeout(() => {
                    this.toastMessage = '';
                }, 3000);
            }
        }"
        class="space-y-6"
    >
        <!-- Toast Notification -->
        <div
            x-show="toastMessage !== ''"
            x-cloak
            x-transition
            class="fixed bottom-5 right-5 z-50 rounded-xl bg-emerald-800 text-white px-4 py-3 text-sm font-semibold shadow-lg border border-emerald-600/40"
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

        <!-- Top Grid: Period Settings & SIMRS Sync -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Card 1: Pengaturan Jadwal Pembukaan Formulir -->
            <section class="bg-white rounded-2xl shadow-xs border border-slate-200 p-5 sm:p-6 space-y-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Jadwal Pembukaan Formulir</h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Atur tahun, bulan pembukaan, dan saklar akses formulir dokter.
                        </p>
                    </div>

                    @php
                        $badgeColors = match ($liveStatus['type']) {
                            'active' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                            'scheduled' => 'bg-amber-100 text-amber-800 border-amber-200',
                            'closed' => 'bg-rose-100 text-rose-800 border-rose-200',
                            default => 'bg-slate-100 text-slate-700 border-slate-200',
                        };
                    @endphp
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border {{ $badgeColors }}">
                        {{ $liveStatus['label'] }}
                    </span>
                </div>

                <form method="POST" action="{{ route('management.period.update') }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="period_year" class="block text-xs font-semibold text-slate-700 mb-1">Tahun Periode</label>
                            <select
                                id="period_year"
                                name="period_year"
                                onchange="window.location.href = '{{ route('management.index') }}?year=' + this.value"
                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                            >
                                @foreach ($availableYears as $yearOption)
                                    <option value="{{ $yearOption }}" @selected($selectedYear === $yearOption)>{{ $yearOption }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="open_month" class="block text-xs font-semibold text-slate-700 mb-1">Bulan Pembukaan</label>
                            <select
                                id="open_month"
                                name="open_month"
                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                            >
                                @foreach ($months as $monthNum => $monthLabel)
                                    <option value="{{ $monthNum }}" @selected((int) $period->open_month === $monthNum)>{{ $monthLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="flex items-center justify-between rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
                        <div>
                            <p class="text-sm font-semibold text-slate-800">Status Formulir Dibuka</p>
                            <p class="text-xs text-slate-500">Aktifkan agar dokter dapat login &amp; mengisi usulan pada bulan target.</p>
                        </div>
                        <label class="inline-flex items-center cursor-pointer gap-2">
                            <input type="hidden" name="is_open" value="0">
                            <input
                                type="checkbox"
                                name="is_open"
                                value="1"
                                @checked($period->is_open)
                                class="h-5 w-5 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600"
                            >
                            <span class="text-xs font-semibold text-slate-700">{{ $period->is_open ? 'Dibuka' : 'Ditutup' }}</span>
                        </label>
                    </div>

                    <div class="flex items-center justify-between pt-1">
                        <p class="text-xs text-slate-400">
                            Diperbarui oleh: <span class="font-medium text-slate-600">{{ $period->updated_by ?? '-' }}</span>
                        </p>
                        <button
                            type="submit"
                            class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold shadow-xs transition cursor-pointer"
                        >
                            Simpan Pengaturan
                        </button>
                    </div>
                </form>
            </section>

            <!-- Card 2: Status & Sinkronisasi SIMRS (sik2) -->
            <section class="bg-white rounded-2xl shadow-xs border border-slate-200 p-5 sm:p-6 flex flex-col justify-between space-y-5">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Sinkronisasi Data SIMRS (sik2)</h2>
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
                            Sync Data SIMRS (sik2)
                        </button>
                    </form>
                </div>
            </section>
        </div>

        <!-- Card 3: Daftar Dokter & Pengelolaan Passcode -->
        <section class="bg-white rounded-2xl shadow-xs border border-slate-200 overflow-hidden">
            <div class="p-5 sm:p-6 border-b border-slate-200 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Pengelolaan Passcode Dokter ({{ $selectedYear }})</h2>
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
                                                class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition cursor-pointer"
                                            >
                                                Copy WA
                                            </button>

                                            @if ($row['wa_url'] !== null)
                                                <a
                                                    href="{{ $row['wa_url'] }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition"
                                                >
                                                    wa.me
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
                                                Regenerate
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
</x-layout>
