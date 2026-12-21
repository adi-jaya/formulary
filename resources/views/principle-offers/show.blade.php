<x-layout :title="'Penawaran — '.$invitation->principal_name" activeTab="principle_offers">
    <div x-data="principleOfferShowPage()" class="space-y-6">
        <form x-ref="applyRecapForm" method="POST" action="{{ route('principle-offers.invitations.apply', $invitation) }}" class="hidden">
            @csrf
            <input type="hidden" name="mode" :value="applyModal.mode">
            <template x-if="applyModal.mode === 'single'">
                <input type="hidden" name="offer_id" :value="applyModal.offerId">
            </template>
        </form>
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

        <!-- Header & Breadcrumb -->
        <section class="bg-white rounded-2xl shadow-xs border border-slate-200 p-4 sm:p-6 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <a href="{{ route('principle-offers.index', ['year' => $invitation->period_year]) }}"
                       class="inline-flex items-center py-1 text-xs font-semibold text-emerald-700 hover:text-emerald-900">
                        &larr; Kembali ke Daftar Penawaran Principle
                    </a>
                    <h2 class="text-xl font-bold text-slate-900 mt-1">{{ $invitation->principal_name }}</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Periode Formularium {{ $invitation->period_year }} &bull;
                        PIC: <span class="font-medium text-slate-700">{{ $invitation->pic_name ?: '-' }}</span>
                        ({{ $invitation->pic_phone ?: '-' }})
                        @if ($invitation->offer_letter_url)
                            &bull; <a href="{{ $invitation->offer_letter_url }}" target="_blank" rel="noopener noreferrer" class="text-sky-700 hover:underline font-semibold">Surat Penawaran Resmi ↗</a>
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-3 py-1 rounded-full text-xs font-semibold border {{ $invitation->isFinalized() ? 'bg-emerald-100 text-emerald-800 border-emerald-200' : 'bg-sky-50 text-sky-800 border-sky-200' }}">
                        {{ $invitation->isFinalized() ? 'Final' : 'Draft' }}
                    </span>
                    <span class="px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                        {{ $access['badge_label'] }}
                    </span>
                </div>
            </div>

            <!-- Action Bar -->
            <div class="flex flex-wrap items-center justify-between gap-2.5 pt-3 border-t border-slate-100">
                <form method="POST" action="{{ route('principle-offers.invitations.access', $invitation) }}" class="inline-flex items-center gap-1.5">
                    @csrf
                    @method('PATCH')
                    <select name="action" onchange="this.form.submit()" class="h-[38px] rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700">
                        <option value="override_default" @selected($invitation->access_override === null)>Akses: Ikuti Jadwal</option>
                        <option value="override_open" @selected($invitation->access_override === 'open')>Akses: Buka Paksa</option>
                        <option value="override_closed" @selected($invitation->access_override === 'closed')>Akses: Tutup Paksa</option>
                    </select>
                </form>

                <div class="flex items-center gap-2 ml-auto">
                    @if ($stats['can_apply_count'] > 0)
                        <button
                            type="button"
                            @click="openApplyAllModal({{ $stats['can_apply_count'] }})"
                            class="h-[38px] px-3.5 sm:px-4 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold shadow-xs transition cursor-pointer"
                        >
                            Terapkan Semua ({{ $stats['can_apply_count'] }})
                        </button>
                    @endif

                    <x-action-menu label="Opsi lainnya" width-class="w-56">
                        <a
                            href="{{ $recapUrl }}"
                            role="menuitem"
                            class="w-full flex items-center gap-2 px-3.5 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <svg class="w-4 h-4 text-slate-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>Lihat di Rekapitulasi ↗</span>
                        </a>
                        <a
                            href="{{ $portalUrl }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            role="menuitem"
                            @click="close()"
                            class="w-full flex items-center gap-2 px-3.5 py-2 text-left text-xs font-semibold text-sky-700 hover:bg-sky-50"
                        >
                            <svg class="w-4 h-4 text-sky-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                            </svg>
                            <span>Buka Portal (Preview) ↗</span>
                        </a>

                        @if ($invitation->isFinalized())
                            <div class="my-1 border-t border-slate-100"></div>
                            <form method="POST" action="{{ route('principle-offers.invitations.access', $invitation) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="action" value="reopen">
                                <button
                                    type="submit"
                                    role="menuitem"
                                    class="w-full flex items-center gap-2 px-3.5 py-2 text-left text-xs font-semibold text-amber-800 hover:bg-amber-50 cursor-pointer"
                                >
                                    <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z" />
                                    </svg>
                                    <span>Buka Kunci (Reopen)</span>
                                </button>
                            </form>
                        @endif
                    </x-action-menu>
                </div>
            </div>
        </section>

        <!-- Tabel Perbandingan Obat -->
        <section class="bg-white rounded-2xl shadow-xs border border-slate-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-700">
                    <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-600 uppercase tracking-wider">
                        <tr>
                            <th class="py-3 px-3 text-center w-10">No</th>
                            <th class="py-3 px-3">Nama Obat &amp; Bahan Aktif</th>
                            <th class="py-3 px-3 text-center">Pengusul</th>
                            <th class="py-3 px-3 text-right">Harga Dasar &amp; APOL</th>
                            <th class="py-3 px-3 text-right">Harga Rekap Saat Ini</th>
                            <th class="py-3 px-3">Penawaran Principle</th>
                            <th class="py-3 px-3">Status Penerapan</th>
                            <th class="sticky right-0 z-20 bg-slate-50 py-3 px-2 w-14 text-center whitespace-nowrap shadow-[-1px_0_0_0_#e2e8f0,-6px_0_12px_-4px_rgba(15,23,42,0.06)]">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($rows as $idx => $row)
                            <tr class="group hover:bg-slate-50/70 transition-colors">
                                <td class="py-3 px-3 text-center text-slate-400">{{ $idx + 1 }}</td>
                                <td class="py-3 px-3">
                                    <div class="font-bold text-slate-900">{{ $row['medicine_name'] }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $row['active_ingredient'] ?: '-' }}</div>
                                </td>
                                <td class="py-3 px-3 text-center font-semibold text-slate-700">
                                    {{ $row['proposer_count'] }} Dokter
                                </td>
                                <td class="py-3 px-3 text-right font-mono text-[11px]">
                                    <div>Dasar: {{ $row['base_price'] !== null ? 'Rp '.number_format((float) $row['base_price'], 0, ',', '.') : '-' }}</div>
                                    <div class="text-sky-700">APOL: {{ $row['apol_price'] !== null ? 'Rp '.number_format((float) $row['apol_price'], 0, ',', '.') : '-' }}</div>
                                </td>
                                <td class="py-3 px-3 text-right font-mono text-[11px]">
                                    <div class="font-semibold text-slate-800">
                                        {{ $row['current_recap_price'] !== null ? 'Rp '.number_format((float) $row['current_recap_price'], 0, ',', '.') : '-' }}
                                    </div>
                                    @if (! empty($row['has_mixed_recap_prices']))
                                        <div class="text-[10px] text-amber-700 font-sans">Harga bervariasi ({{ $row['proposal_item_count'] }} baris)</div>
                                    @else
                                        <div class="text-[10px] text-slate-400 font-sans">{{ $row['proposal_item_count'] }} baris usulan</div>
                                    @endif
                                </td>
                                <td class="py-3 px-3 space-y-1">
                                    <div>
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold border
                                            {{ $row['availability_status'] === 'available' ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : ($row['availability_status'] === 'unavailable' ? 'bg-rose-50 text-rose-800 border-rose-200' : 'bg-slate-100 text-slate-700 border-slate-200') }}">
                                            {{ $row['availability_label'] }}
                                        </span>
                                    </div>
                                    @if ($row['offer_price'] !== null)
                                        <div class="font-mono font-bold text-emerald-800">
                                            Rp {{ number_format((float) $row['offer_price'], 0, ',', '.') }}
                                        </div>
                                    @endif
                                    @if ($row['packaging_unit'] || $row['ppn_status'])
                                        <div class="text-[11px] text-slate-500">
                                            {{ $row['packaging_unit'] ?: '-' }} &bull; {{ $row['ppn_label'] }}
                                        </div>
                                    @endif
                                    @if ($row['principle_notes'])
                                        <div class="text-[11px] text-slate-600 bg-slate-50 px-2 py-1 rounded border border-slate-200">
                                            {{ $row['principle_notes'] }}
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3 px-3 text-[11px]">
                                    @if ($row['needs_apply'])
                                        <span class="inline-flex px-2 py-0.5 rounded-full font-semibold bg-amber-100 text-amber-800 border border-amber-200">
                                            {{ $row['applied_to_recap_at'] ? 'Perlu Diterapkan Ulang' : 'Belum Diterapkan' }}
                                        </span>
                                    @elseif ($row['applied_to_recap_at'])
                                        <div class="text-emerald-700 font-semibold">Sudah Diterapkan</div>
                                        <div class="text-[10px] text-slate-400">{{ $row['applied_to_recap_at'] }} ({{ $row['applied_by'] }})</div>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="sticky right-0 z-10 bg-white group-hover:bg-slate-50 transition-colors py-3 px-2 text-center whitespace-nowrap shadow-[-1px_0_0_0_#e2e8f0,-6px_0_12px_-4px_rgba(15,23,42,0.06)]">
                                    <x-action-menu :label="'Aksi untuk ' . $row['medicine_name']" width-class="w-48">
                                        @if ($row['can_apply'] && $row['offer_id'])
                                            <button
                                                type="button"
                                                role="menuitem"
                                                @click="close(); openApplySingleModal(@js([
                                                    'offer_id' => $row['offer_id'],
                                                    'medicine_name' => $row['medicine_name'],
                                                    'offer_price' => $row['offer_price'],
                                                    'current_recap_price' => $row['current_recap_price'],
                                                    'has_mixed_recap_prices' => (bool) ($row['has_mixed_recap_prices'] ?? false),
                                                    'proposal_item_count' => (int) $row['proposal_item_count'],
                                                ]))"
                                                class="w-full flex items-center gap-2 px-3.5 py-2 text-left text-xs font-bold text-emerald-800 hover:bg-emerald-50 cursor-pointer"
                                            >
                                                <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                </svg>
                                                <span>Terapkan ke Rekap</span>
                                            </button>
                                        @endif
                                        <a
                                            href="{{ route('proposals.index', ['period_year' => $invitation->period_year, 'principal' => $invitation->principal_name, 'search' => $row['medicine_name']]) }}"
                                            role="menuitem"
                                            class="w-full flex items-center gap-2 px-3.5 py-2 text-left text-xs font-semibold text-sky-700 hover:bg-sky-50"
                                        >
                                            <svg class="w-4 h-4 text-sky-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                            </svg>
                                            <span>Lihat di Rekap ↗</span>
                                        </a>
                                    </x-action-menu>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-10 text-center text-slate-400">
                                    Tidak ada obat dalam cakupan status aktif untuk Principle ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Modal Konfirmasi Terapkan ke Rekap -->
        <div x-show="applyModal.open"
             x-transition.opacity
             @keydown.escape.window="closeApplyModal()"
             role="dialog"
             aria-modal="true"
             aria-labelledby="apply-recap-modal-title"
             class="fixed inset-0 m-0! z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
             style="display: none;">
            <div @click.outside="closeApplyModal()"
                 class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-md w-full p-6 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <h3 id="apply-recap-modal-title"
                            class="text-base font-bold text-slate-900"
                            x-text="applyModal.mode === 'all' ? 'Konfirmasi Terapkan Semua ke Rekap' : 'Konfirmasi Terapkan ke Rekap'"></h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            {{ $invitation->principal_name }} &bull; Formularium {{ $invitation->period_year }}
                        </p>
                    </div>
                </div>

                <div class="rounded-xl bg-emerald-50/70 border border-emerald-200/80 p-4 text-xs text-emerald-950 space-y-2 leading-relaxed">
                    <template x-if="applyModal.mode === 'single'">
                        <div class="space-y-1.5">
                            <p>
                                Anda akan menerapkan harga penawaran untuk <strong x-text="applyModal.medicineName"></strong> ke <strong x-text="applyModal.proposalItemCount + ' baris usulan'"></strong> di Rekapitulasi Usulan.
                            </p>
                            <div class="rounded-lg bg-white/80 border border-emerald-200/70 px-3 py-2 space-y-1 text-[11px]">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-500">Harga Penawaran Principle:</span>
                                    <span class="font-mono font-bold text-emerald-800" x-text="formatRp(applyModal.offerPrice)"></span>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-500">Harga Rekap Saat Ini:</span>
                                    <span class="font-mono font-semibold text-slate-700" x-text="applyModal.currentRecapPrice !== null ? formatRp(applyModal.currentRecapPrice) : 'Belum diisi'"></span>
                                </div>
                            </div>
                            <p x-show="applyModal.currentRecapPrice !== null || applyModal.hasMixedRecapPrices" class="text-[11px] text-amber-800 font-medium">
                                Perhatian: Harga Penawaran Principle di tabel Rekapitulasi saat ini akan diperbarui/ditimpa dengan nilai penawaran terbaru.
                            </p>
                        </div>
                    </template>

                    <template x-if="applyModal.mode === 'all'">
                        <div class="space-y-1.5">
                            <p>
                                Anda akan menerapkan <strong x-text="applyModal.canApplyCount + ' penawaran obat tersedia'"></strong> ke baris usulan yang sesuai di Rekapitulasi Usulan.
                            </p>
                            <p class="text-[11px] text-emerald-800">
                                Catatan: Hanya penawaran berstatus <strong>Tersedia</strong> dengan harga &gt; 0 yang akan diterapkan. Obat berstatus <em>Tidak Tersedia</em> atau <em>Discontinue</em> tidak akan mengubah harga di Rekapitulasi.
                            </p>
                        </div>
                    </template>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button type="button"
                            @click="closeApplyModal()"
                            :disabled="applyModal.submitting"
                            class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50">
                        Batal
                    </button>
                    <button type="button"
                            @click="confirmApplyToRecap()"
                            :disabled="applyModal.submitting"
                            class="px-5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer disabled:opacity-50">
                        <span x-show="!applyModal.submitting" x-text="applyModal.mode === 'all' ? 'Ya, Terapkan Semua' : 'Ya, Terapkan ke Rekap'"></span>
                        <span x-show="applyModal.submitting" style="display: none;">Menerapkan...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function principleOfferShowPage() {
            return {
                applyModal: {
                    open: false,
                    mode: 'single',
                    offerId: null,
                    medicineName: '',
                    offerPrice: null,
                    currentRecapPrice: null,
                    hasMixedRecapPrices: false,
                    proposalItemCount: 0,
                    canApplyCount: 0,
                    submitting: false,
                },

                formatRp(val) {
                    if (val === null || val === undefined || val === '') return '-';
                    return 'Rp ' + Number(val).toLocaleString('id-ID');
                },

                openApplySingleModal(payload) {
                    this.applyModal = {
                        open: true,
                        mode: 'single',
                        offerId: payload.offer_id,
                        medicineName: payload.medicine_name || '',
                        offerPrice: payload.offer_price ?? null,
                        currentRecapPrice: payload.current_recap_price ?? null,
                        hasMixedRecapPrices: Boolean(payload.has_mixed_recap_prices),
                        proposalItemCount: Number(payload.proposal_item_count || 0),
                        canApplyCount: 0,
                        submitting: false,
                    };
                },

                openApplyAllModal(count) {
                    this.applyModal = {
                        open: true,
                        mode: 'all',
                        offerId: null,
                        medicineName: '',
                        offerPrice: null,
                        currentRecapPrice: null,
                        hasMixedRecapPrices: false,
                        proposalItemCount: 0,
                        canApplyCount: Number(count || 0),
                        submitting: false,
                    };
                },

                closeApplyModal() {
                    if (this.applyModal.submitting) return;
                    this.applyModal.open = false;
                },

                confirmApplyToRecap() {
                    if (this.applyModal.submitting) return;
                    if (this.applyModal.mode === 'single' && !this.applyModal.offerId) return;
                    this.applyModal.submitting = true;
                    this.$refs.applyRecapForm.submit();
                },
            };
        }
    </script>
</x-layout>
