<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>Portal Penawaran Principle — {{ $invitation->principal_name }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; }
        }
    </style>
</head>
<body class="min-h-full font-sans text-slate-800 antialiased bg-slate-50 flex flex-col">
    @php
        $portalInitialData = [
            'saveUrl' => route('portal.principle.save', ['token' => $token]),
            'csrfToken' => csrf_token(),
            'canEdit' => $access['can_edit'],
            'picName' => $invitation->pic_name ?? '',
            'picPhone' => $invitation->pic_phone ?? '',
            'offerLetterUrl' => $invitation->offer_letter_url ?? '',
            'items' => collect($rows)->map(fn (array $r): array => [
                'medicine_key' => $r['medicine_key'],
                'medicine_name' => $r['medicine_name'],
                'active_ingredient' => $r['active_ingredient'],
                'proposer_count' => $r['proposer_count'],
                'base_price' => $r['base_price'],
                'apol_price' => $r['apol_price'],
                'vendor_notes' => $r['vendor_notes'],
                'availability_status' => $r['availability_status'] ?? '',
                'offer_price' => $r['offer_price'] ?? '',
                'packaging_unit' => $r['packaging_unit'] ?? '',
                'ppn_status' => $r['ppn_status'] ?? '',
                'principle_notes' => $r['principle_notes'] ?? '',
            ])->values()->all(),
        ];
    @endphp
    <script id="portal-initial-data" type="application/json">@json($portalInitialData)</script>

    <header class="bg-gradient-to-r from-emerald-800 to-emerald-700 text-white shadow-md">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <p class="text-xs text-emerald-100 font-medium">RS Aisyiyah Siti Fatimah Tulangan • Instalasi Farmasi</p>
                <h1 class="text-lg sm:text-xl font-bold text-white">Portal Penawaran Harga Principle</h1>
                <p class="text-xs text-emerald-100 mt-0.5">
                    {{ $invitation->principal_name }} &bull; Periode Formularium {{ $invitation->period_year }}
                </p>
            </div>
            <span class="self-start sm:self-center px-3 py-1 rounded-full text-xs font-semibold bg-white/15 border border-white/25 text-white">
                {{ $access['badge_label'] }}
            </span>
        </div>
    </header>

    <main x-data="portalPrinciplePage()" @keydown.escape.window="closePriceInfo()" @scroll.window="closePriceInfo()" class="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6 pb-28">
        <!-- Banner Status -->
        <div class="rounded-2xl border p-4 text-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2
            {{ $access['can_edit'] ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-amber-50 border-amber-200 text-amber-900' }}">
            <p class="font-medium">{{ $access['banner_message'] }}</p>
            @if ($access['can_view_summary'])
                <p class="text-xs font-bold shrink-0">
                    Progres: <span x-text="respondedCount()"></span> / <span x-text="items.length"></span> obat direspons
                </p>
            @endif
        </div>

        <template x-if="errorMessage">
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800 font-medium" x-text="errorMessage"></div>
        </template>

        <template x-if="successMessage">
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800 font-medium" x-text="successMessage"></div>
        </template>

        @if ($access['can_view_summary'])
            <!-- Identitas PIC & Surat Penawaran -->
            <section class="bg-white rounded-2xl shadow-xs border border-slate-200 p-5 space-y-4">
                <h2 class="text-sm font-bold text-slate-900">Identitas PIC / Sales &amp; Surat Penawaran</h2>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama PIC / Sales <span class="text-rose-500">*</span></label>
                        <input
                            type="text"
                            x-model="picName"
                            :disabled="!canEdit"
                            placeholder="Nama lengkap PIC"
                            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-50 disabled:text-slate-600"
                        >
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">No. HP / WhatsApp PIC <span class="text-rose-500">*</span></label>
                        <input
                            type="text"
                            x-model="picPhone"
                            :disabled="!canEdit"
                            placeholder="081234567890"
                            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-50 disabled:text-slate-600"
                        >
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Tautan Surat Penawaran Resmi (Opsional)</label>
                        @if ($access['can_edit'])
                            <input
                                type="url"
                                x-model="offerLetterUrl"
                                placeholder="https://drive.google.com/..."
                                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                            >
                        @else
                            @if ($invitation->offer_letter_url)
                                <a href="{{ $invitation->offer_letter_url }}" target="_blank" rel="noopener noreferrer" class="inline-block py-2 text-sm text-sky-700 hover:underline font-medium">
                                    Buka Surat Penawaran Resmi ↗
                                </a>
                            @else
                                <p class="py-2 text-sm text-slate-400">-</p>
                            @endif
                        @endif
                    </div>
                </div>
            </section>

            <!-- Daftar Obat -->
            <section class="bg-white rounded-2xl shadow-xs border border-slate-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-slate-700">
                        <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-600 uppercase tracking-wider">
                            <tr>
                                <th class="py-3 px-3 text-center w-10">No</th>
                                <th class="py-3 px-3 min-w-[200px]">Nama Obat &amp; Bahan Aktif</th>
                                <th class="py-3 px-3 text-center">Pengusul</th>
                                @if ($showBasePrice)
                                    <th class="py-3 px-3 text-right">Harga Dasar</th>
                                @endif
                                @if ($showApolPrice)
                                    <th class="py-3 px-3 text-right">Harga APOL</th>
                                @endif
                                <th class="py-3 px-3 min-w-[140px]">Catatan Farmasi</th>
                                <th class="py-3 px-3 min-w-[150px]">Status Ketersediaan</th>
                                <th class="py-3 px-3 min-w-[160px]">
                                    <div class="inline-flex items-center gap-1.5">
                                        <span>Harga Penawaran (Rp)</span>
                                        <button
                                            type="button"
                                            x-ref="priceInfoBtn"
                                            @mouseenter="openPriceInfoHover()"
                                            @mouseleave="closePriceInfoHover()"
                                            @focus="openPriceInfoHover()"
                                            @blur="closePriceInfoHover()"
                                            @click.stop="togglePriceInfoClick()"
                                            :aria-expanded="(priceInfoHover || priceInfoOpen).toString()"
                                            aria-label="Informasi harga penawaran per satuan sesuai kemasan"
                                            class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-amber-100 text-amber-800 border border-amber-300 hover:bg-amber-200 focus:outline-none focus:ring-2 focus:ring-emerald-500 cursor-pointer shrink-0"
                                        >
                                            <svg class="w-3 h-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a1 1 0 0 0 0 2v3a1 1 0 0 0 1 1h1a1 1 0 1 0 0-2v-3a1 1 0 0 0-1-1H9Z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    </div>
                                </th>
                                <th class="py-3 px-3 min-w-[130px]">Satuan Kemasan</th>
                                <th class="py-3 px-3 min-w-[150px]">PPN</th>
                                <th class="py-3 px-3 min-w-[230px]">Catatan Principle</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="(item, index) in items" :key="item.medicine_key">
                                <tr class="hover:bg-slate-50/70">
                                    <td class="py-3 px-3 text-center text-slate-400 align-top" x-text="index + 1"></td>
                                    <td class="py-3 px-3 align-top">
                                        <div class="font-bold text-slate-900" x-text="item.medicine_name"></div>
                                        <div class="text-[11px] text-slate-500" x-text="item.active_ingredient || '-'"></div>
                                    </td>
                                    <td class="py-3 px-3 text-center font-semibold text-slate-700 align-top" x-text="item.proposer_count + ' Dokter'"></td>
                                    @if ($showBasePrice)
                                        <td class="py-3 px-3 text-right font-mono align-top" x-text="formatRp(item.base_price)"></td>
                                    @endif
                                    @if ($showApolPrice)
                                        <td class="py-3 px-3 text-right font-mono text-sky-800 align-top" x-text="formatRp(item.apol_price)"></td>
                                    @endif
                                    <td class="py-3 px-3 text-slate-600 align-top" x-text="item.vendor_notes || '-'"></td>
                                    <td class="py-3 px-3 align-top">
                                        <select
                                            x-model="item.availability_status"
                                            :disabled="!canEdit"
                                            @change="if (item.availability_status !== 'available') { item.offer_price = ''; }"
                                            class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs disabled:bg-slate-50"
                                        >
                                            <option value="">Pilih Status</option>
                                            <option value="available">Tersedia</option>
                                            <option value="unavailable">Tidak Tersedia</option>
                                            <option value="discontinued">Discontinue</option>
                                        </select>
                                    </td>
                                    <td class="py-3 px-3 align-top">
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            x-model="item.offer_price"
                                            :disabled="!canEdit || item.availability_status !== 'available'"
                                            placeholder="0"
                                            class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs text-right font-mono disabled:bg-slate-100 disabled:text-slate-400"
                                        >
                                    </td>
                                    <td class="py-3 px-3 align-top">
                                        <input
                                            type="text"
                                            x-model="item.packaging_unit"
                                            :disabled="!canEdit"
                                            placeholder="Tablet / Box"
                                            class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs disabled:bg-slate-50"
                                        >
                                    </td>
                                    <td class="py-3 px-3 align-top">
                                        <select
                                            x-model="item.ppn_status"
                                            :disabled="!canEdit"
                                            class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs disabled:bg-slate-50"
                                        >
                                            <option value="">Pilih PPN</option>
                                            <option value="include_ppn">Termasuk PPN</option>
                                            <option value="exclude_ppn">Belum Termasuk PPN</option>
                                        </select>
                                    </td>
                                    <td class="py-3 px-3 align-top">
                                        <textarea
                                            x-model="item.principle_notes"
                                            :disabled="!canEdit"
                                            rows="2"
                                            maxlength="2000"
                                            placeholder="Catatan (diskon, MOQ, kemasan, dll)..."
                                            class="w-full min-w-[210px] rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs leading-relaxed resize-y focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 outline-none disabled:bg-slate-50 disabled:text-slate-600"
                                        ></textarea>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Action Bar Sticky -->
            <div class="no-print fixed bottom-0 inset-x-0 bg-white/95 backdrop-blur-xs border-t border-slate-200 py-3 px-4 z-40">
                <div class="max-w-6xl mx-auto flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <a href="{{ route('portal.principle.export.xlsx', ['token' => $token]) }}"
                           class="px-3.5 py-2 rounded-xl border border-emerald-600 text-emerald-800 hover:bg-emerald-50 text-xs font-semibold">
                            Unduh Ringkasan (XLSX)
                        </a>
                        <button type="button" onclick="window.print()" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer">
                            Cetak
                        </button>
                    </div>

                    @if ($access['can_edit'])
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                :disabled="saving"
                                @click="submit('draft')"
                                class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 disabled:opacity-50 text-white text-xs font-semibold cursor-pointer"
                            >
                                Simpan Draft
                            </button>
                            <button
                                type="button"
                                :disabled="saving"
                                @click="showFinalizeModal = true"
                                class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 disabled:opacity-50 text-white text-xs font-semibold cursor-pointer"
                            >
                                Finalisasi &amp; Kirim Penawaran
                            </button>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Popover Informasi Harga Penawaran (Fixed agar tidak terpotong scroll tabel) -->
            <div x-show="priceInfoHover || priceInfoOpen"
                 x-cloak
                 x-transition.opacity.duration.150ms
                 @click.outside="priceInfoOpen = false"
                 role="tooltip"
                 :style="`top: ${priceInfoCoords.top}px; left: ${priceInfoCoords.left}px;`"
                 class="no-print fixed z-50 w-56 rounded-xl bg-slate-900 text-white px-3 py-2 text-[11px] font-normal leading-relaxed shadow-xl border border-slate-700 pointer-events-auto">
                Harga per satuan sesuai kemasan
            </div>

            <!-- Modal Konfirmasi Finalisasi -->
            <div x-show="showFinalizeModal" x-cloak class="no-print fixed inset-0 m-0! z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
                <div @click.outside="showFinalizeModal = false" class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
                    <h3 class="text-base font-bold text-slate-900">Finalisasi &amp; Kunci Penawaran?</h3>
                    <p class="text-xs text-slate-600">
                        Setelah difinalisasi, data penawaran tidak dapat diubah kembali tanpa izin Instalasi Farmasi.
                    </p>
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 text-xs space-y-1">
                        <div class="flex justify-between"><span>Tersedia:</span><strong x-text="countByStatus('available')"></strong></div>
                        <div class="flex justify-between"><span>Tidak Tersedia:</span><strong x-text="countByStatus('unavailable')"></strong></div>
                        <div class="flex justify-between"><span>Discontinue:</span><strong x-text="countByStatus('discontinued')"></strong></div>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showFinalizeModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-semibold cursor-pointer">Batal</button>
                        <button type="button" :disabled="saving" @click="submit('finalize')" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold cursor-pointer">
                            Ya, Finalisasi Sekarang
                        </button>
                    </div>
                </div>
            </div>
        @endif
    </main>

    <script>
        function portalPrinciplePage() {
            const initial = JSON.parse(document.getElementById('portal-initial-data').textContent);

            return {
                saveUrl: initial.saveUrl,
                csrfToken: initial.csrfToken,
                canEdit: initial.canEdit,
                picName: initial.picName,
                picPhone: initial.picPhone,
                offerLetterUrl: initial.offerLetterUrl,
                items: initial.items,
                saving: false,
                errorMessage: '',
                successMessage: '',
                showFinalizeModal: false,
                priceInfoHover: false,
                priceInfoOpen: false,
                priceInfoCoords: { top: 0, left: 0 },

                updatePriceInfoPosition() {
                    const btn = this.$refs.priceInfoBtn;
                    if (!btn) return;
                    const rect = btn.getBoundingClientRect();
                    const tooltipWidth = 224;
                    const left = Math.min(
                        Math.max(12, rect.left + rect.width / 2 - tooltipWidth / 2),
                        window.innerWidth - tooltipWidth - 12
                    );
                    this.priceInfoCoords = {
                        top: Math.round(rect.bottom + 8),
                        left: Math.round(left),
                    };
                },

                openPriceInfoHover() {
                    this.updatePriceInfoPosition();
                    this.priceInfoHover = true;
                },

                closePriceInfoHover() {
                    this.priceInfoHover = false;
                },

                togglePriceInfoClick() {
                    this.updatePriceInfoPosition();
                    this.priceInfoOpen = !this.priceInfoOpen;
                },

                closePriceInfo() {
                    this.priceInfoHover = false;
                    this.priceInfoOpen = false;
                },

                formatRp(val) {
                    if (val === null || val === undefined || val === '') return '-';
                    return 'Rp ' + Number(val).toLocaleString('id-ID');
                },

                respondedCount() {
                    return this.items.filter(i => i.availability_status !== '').length;
                },

                countByStatus(status) {
                    return this.items.filter(i => i.availability_status === status).length;
                },

                async submit(action) {
                    this.saving = true;
                    this.errorMessage = '';
                    this.successMessage = '';
                    this.showFinalizeModal = false;

                    try {
                        const res = await fetch(this.saveUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                            },
                            body: JSON.stringify({
                                action,
                                pic_name: this.picName,
                                pic_phone: this.picPhone,
                                offer_letter_url: this.offerLetterUrl,
                                items: this.items.map(i => ({
                                    medicine_name: i.medicine_name,
                                    availability_status: i.availability_status || null,
                                    offer_price: i.offer_price === '' ? null : i.offer_price,
                                    packaging_unit: i.packaging_unit || null,
                                    ppn_status: i.ppn_status || null,
                                    principle_notes: i.principle_notes || null,
                                })),
                            }),
                        });

                        const data = await res.json().catch(() => ({}));
                        this.saving = false;

                        if (res.ok && data.success) {
                            this.successMessage = data.message || 'Berhasil disimpan.';
                            if (action === 'finalize') {
                                setTimeout(() => window.location.reload(), 600);
                            }
                        } else {
                            this.errorMessage = data.message || 'Gagal menyimpan penawaran.';
                        }
                    } catch {
                        this.saving = false;
                        this.errorMessage = 'Terjadi kesalahan jaringan.';
                    }
                },
            };
        }
    </script>
</body>
</html>
