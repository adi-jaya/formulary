<x-layout :title="'Riwayat & Rekapitulasi Usulan Saya'" :activeTab="'recap'">
    <div class="space-y-6" x-data="doctorRecapPage()">

        <!-- Flash Success Summary Notification -->
        @if (session('submitted_summary'))
            <div class="rounded-2xl bg-emerald-50 border border-emerald-200 p-5 shadow-xs">
                <div class="flex items-start gap-4">
                    <div class="rounded-xl bg-emerald-600 text-white p-2.5 shrink-0 shadow-xs">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                    <div class="flex-1">
                        <h2 class="text-base font-bold text-emerald-950">Usulan Obat Berhasil Dikirimkan!</h2>
                        <p class="mt-1 text-sm text-emerald-800">
                            Terima kasih, <strong>{{ session('submitted_summary')['doctor_name'] }}</strong>. Sebanyak
                            <strong>{{ session('submitted_summary')['item_count'] }} usulan obat</strong> pada tanggal
                            <strong>{{ session('submitted_summary')['proposal_date'] }}</strong> telah tercatat ke dalam Sistem Formularium RS.
                        </p>
                    </div>
                </div>
            </div>
        @endif

        @if (session('info'))
            <div class="rounded-2xl bg-sky-50 border border-sky-200 p-4 text-sky-900 text-xs font-medium shadow-xs">
                {{ session('info') }}
            </div>
        @endif

        @if (session('error'))
            <div class="rounded-2xl bg-rose-50 border border-rose-200 p-4 text-rose-900 text-xs font-medium shadow-xs">
                {{ session('error') }}
            </div>
        @endif

        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold text-slate-900 tracking-tight flex items-center gap-2">
                    <span class="w-2.5 h-6 bg-emerald-600 rounded-full inline-block"></span>
                    Rekapitulasi Usulan Saya
                </h2>
                <p class="text-xs text-slate-500 mt-1">
                    Menampilkan riwayat usulan obat milik <strong>{{ $doctorName }}</strong>.
                    @if ($canEdit)
                        Item berstatus <em>Menunggu Telaah</em> masih dapat diubah atau ditambah selama jadwal pengisian Formularium {{ $sessionPeriodYear }} dibuka.
                    @else
                        Periode pengisian sedang ditutup (mode lihat saja).
                    @endif
                </p>
            </div>

            <div class="flex items-center gap-2.5">
                @if ($canEdit && $currentPeriodProposal)
                    <button type="button"
                            @click="openAddModal()"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold shadow-xs transition-all cursor-pointer">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Tambah Obat ({{ $sessionPeriodYear }})
                    </button>
                @elseif ($canEdit && ! $currentPeriodProposal)
                    <a href="{{ route('proposals.create') }}"
                       class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold shadow-xs transition-all">
                        Isi Formulir Usulan Formularium {{ $sessionPeriodYear }}
                    </a>
                @endif
            </div>
        </div>

        <!-- Year Filter Chips Only -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4 flex items-center flex-wrap gap-1.5 text-xs">
            <span class="font-semibold text-slate-500 mr-1.5">Tahun Formularium:</span>
            <a href="{{ route('proposals.index') }}"
               class="px-3 py-1 rounded-full font-medium transition-colors {{ empty($filters['period_year']) ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                Semua Tahun
            </a>
            @foreach ($availableYears as $year)
                <a href="{{ route('proposals.index', ['period_year' => $year]) }}"
                   class="px-3 py-1 rounded-full font-medium transition-colors {{ ($filters['period_year'] ?? null) == $year ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                    {{ $year }}
                </a>
            @endforeach
            <span class="ml-auto text-slate-500 font-medium">Total: {{ $totalItems }} item</span>
        </div>

        <!-- Doctor Items Table (Zero Price Columns) -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            @if ($items->isEmpty())
                <div class="py-12 px-4 text-center text-slate-400">
                    <p class="font-medium text-slate-600">Belum ada usulan obat yang tercatat.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-slate-700">
                        <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-600 uppercase tracking-wider">
                            <tr>
                                <th scope="col" class="py-3 px-4 w-12 text-center">No</th>
                                <th scope="col" class="py-3 px-4 whitespace-nowrap">Tanggal</th>
                                <th scope="col" class="py-3 px-4 whitespace-nowrap">Periode</th>
                                <th scope="col" class="py-3 px-4 min-w-[200px]">Nama Obat</th>
                                <th scope="col" class="py-3 px-4 min-w-[160px]">Bahan Aktif</th>
                                <th scope="col" class="py-3 px-4 min-w-[140px]">Principle</th>
                                <th scope="col" class="py-3 px-4 min-w-[200px]">Alasan Klinis</th>
                                <th scope="col" class="py-3 px-4 whitespace-nowrap">Status Telaah</th>
                                <th scope="col" class="py-3 px-4 min-w-[200px]">Catatan Farmasi</th>
                                @if ($canEdit)
                                    <th scope="col" class="sticky right-0 z-20 bg-slate-50 py-3 px-4 text-right whitespace-nowrap shadow-[-1px_0_0_0_#e2e8f0,-6px_0_12px_-4px_rgba(15,23,42,0.06)]">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($items as $index => $item)
                            @php
                                $status = $item->review_status ?? \App\Models\ProposalItem::STATUS_PENDING;
                                $isPending = $status === \App\Models\ProposalItem::STATUS_PENDING;
                            @endphp
                            <tr class="group hover:bg-slate-50/70 transition-colors">
                                <td class="py-3 px-4 text-center text-slate-400 font-medium">
                                    {{ $items->firstItem() + $index }}
                                </td>
                                <td class="py-3 px-4 font-semibold text-slate-900 whitespace-nowrap">
                                    {{ \Carbon\Carbon::parse($item->proposal_date)->translatedFormat('d M Y') }}
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/50">
                                        {{ $item->period_year }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 font-semibold text-emerald-950">
                                    {{ $item->medicine_name }}
                                </td>
                                <td class="py-3 px-4 text-slate-600">
                                    {{ $item->active_ingredient ?: '-' }}
                                </td>
                                <td class="py-3 px-4">
                                    @if ($item->principal_name)
                                        <span class="inline-block px-2 py-0.5 rounded-md text-[11px] font-medium bg-slate-100 text-slate-700">
                                            {{ $item->principal_name }}
                                        </span>
                                    @else
                                        <span class="text-slate-400 italic">-</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-slate-600 whitespace-pre-line">
                                    {{ $item->clinical_justification ?: '-' }}
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    @if ($status === 'disetujui')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                            DISETUJUI
                                        </span>
                                    @elseif ($status === 'ditolak')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-rose-100 text-rose-800 border border-rose-200">
                                            DITOLAK
                                        </span>
                                    @elseif ($status === 'dipertimbangkan')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-sky-100 text-sky-800 border border-sky-200">
                                            DIPERTIMBANGKAN
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-800 border border-amber-200">
                                            Menunggu Telaah
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-slate-600 whitespace-pre-line">
                                    {{ $item->review_notes ?: '-' }}
                                </td>
                                @if ($canEdit)
                                    <td class="sticky right-0 z-10 bg-white group-hover:bg-slate-50 transition-colors py-3 px-4 text-right whitespace-nowrap shadow-[-1px_0_0_0_#e2e8f0,-6px_0_12px_-4px_rgba(15,23,42,0.06)]">
                                        @if ($isPending && (int) $item->period_year === (int) $sessionPeriodYear)
                                            <div class="inline-flex items-center gap-1.5">
                                                <button type="button"
                                                        @click="openEditModal(@js([
                                                            'id' => $item->id,
                                                            'medicine_name' => $item->medicine_name,
                                                            'sik2_medicine_code' => $item->sik2_medicine_code,
                                                            'active_ingredient' => $item->active_ingredient,
                                                            'principal_name' => $item->principal_name,
                                                            'clinical_justification' => $item->clinical_justification,
                                                        ]))"
                                                        class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:bg-emerald-50 hover:border-emerald-300 text-slate-700 hover:text-emerald-800 text-[11px] font-semibold transition-colors cursor-pointer">
                                                    Edit
                                                </button>
                                                <button type="button"
                                                        @click="deleteItem({{ $item->id }}, @js($item->medicine_name))"
                                                        class="px-2.5 py-1 rounded-lg border border-rose-200 bg-white hover:bg-rose-50 text-rose-700 text-[11px] font-semibold transition-colors cursor-pointer">
                                                    Hapus
                                                </button>
                                            </div>
                                        @else
                                            <span class="text-[11px] text-slate-400 italic">Terkunci</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($items->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $items->links() }}
                </div>
            @endif
        </div>

        <!-- Modal Add / Edit Item -->
        <div x-show="showItemModal"
             x-transition.opacity
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
             style="display: none;">
            <div @click.outside="showItemModal = false"
                 class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-lg w-full p-6 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-base font-bold text-slate-900" x-text="editingId ? 'Edit Item Usulan' : 'Tambah Obat Usulan'"></h3>
                    <button type="button" @click="showItemModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">&times;</button>
                </div>

                <template x-if="modalError">
                    <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs" x-text="modalError"></div>
                </template>

                <form @submit.prevent="submitItem()" class="space-y-4">
                    <div class="relative" x-data="medicineAutocomplete(formItem)" @click.outside="isOpen = false">
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Obat <span class="text-rose-500">*</span></label>
                        <input type="text"
                               x-model="formItem.medicine_name"
                               @input="handleInput($event)"
                               @keydown.arrow-down.prevent="navigateDown()"
                               @keydown.arrow-up.prevent="navigateUp()"
                               @keydown.enter.prevent="selectHighlighted()"
                               required
                               autocomplete="off"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs text-slate-900 focus:border-emerald-600 focus:outline-hidden">
                        <div x-show="isOpen && suggestions.length > 0"
                             class="absolute z-30 mt-1 max-h-48 w-full overflow-auto rounded-xl bg-white py-1 text-xs shadow-xl border border-slate-200"
                             style="display: none;">
                            <template x-for="(sug, sIndex) in suggestions" :key="sIndex">
                                <div @click="pick(sug)"
                                     class="cursor-pointer px-3 py-2 hover:bg-emerald-50 flex items-center justify-between border-b border-slate-50 last:border-b-0">
                                    <span class="font-medium text-slate-800" x-text="sug.medicine_name"></span>
                                    <span x-show="sug.in_simrs" class="px-1.5 py-0.5 rounded text-[10px] bg-emerald-100 text-emerald-800">Ada di SIMRS</span>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Bahan Aktif</label>
                        <input type="text"
                               x-model="formItem.active_ingredient"
                               maxlength="255"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs text-slate-900 focus:border-emerald-600 focus:outline-hidden">
                    </div>

                    <div class="relative" x-data="principalAutocomplete(formItem)" @click.outside="isOpen = false">
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Principle / Pabrik</label>
                        <input type="text"
                               x-model="formItem.principal_name"
                               @input="handleInput($event)"
                               @keydown.arrow-down.prevent="navigateDown()"
                               @keydown.arrow-up.prevent="navigateUp()"
                               @keydown.enter.prevent="selectHighlighted()"
                               autocomplete="off"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs text-slate-900 focus:border-emerald-600 focus:outline-hidden">
                        <div x-show="isOpen && suggestions.length > 0"
                             class="absolute z-30 mt-1 max-h-44 w-full overflow-auto rounded-xl bg-white py-1 text-xs shadow-xl border border-slate-200"
                             style="display: none;">
                            <template x-for="(pName, pIndex) in suggestions" :key="pIndex">
                                <div @click="pick(pName)" class="cursor-pointer px-3 py-2 hover:bg-emerald-50 border-b border-slate-50 last:border-b-0" x-text="pName"></div>
                            </template>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Alasan Klinis</label>
                        <textarea x-model="formItem.clinical_justification"
                                  rows="3"
                                  maxlength="2000"
                                  class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs text-slate-900 focus:border-emerald-600 focus:outline-hidden"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" @click="showItemModal = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold cursor-pointer">Batal</button>
                        <button type="submit" :disabled="saving" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold disabled:opacity-50 cursor-pointer">
                            <span x-text="saving ? 'Menyimpan...' : 'Simpan'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function doctorRecapPage() {
            return {
                showItemModal: false,
                editingId: null,
                saving: false,
                modalError: '',
                formItem: {
                    medicine_name: '',
                    sik2_medicine_code: '',
                    active_ingredient: '',
                    principal_name: '',
                    clinical_justification: '',
                    autoFilledPrincipal: false,
                    autoFilledIngredient: false,
                },

                openAddModal() {
                    this.editingId = null;
                    this.modalError = '';
                    Object.assign(this.formItem, {
                        medicine_name: '',
                        sik2_medicine_code: '',
                        active_ingredient: '',
                        principal_name: '',
                        clinical_justification: '',
                        autoFilledPrincipal: false,
                        autoFilledIngredient: false,
                    });
                    this.showItemModal = true;
                },

                openEditModal(item) {
                    this.editingId = item.id;
                    this.modalError = '';
                    Object.assign(this.formItem, {
                        medicine_name: item.medicine_name || '',
                        sik2_medicine_code: item.sik2_medicine_code || '',
                        active_ingredient: item.active_ingredient || '',
                        principal_name: item.principal_name || '',
                        clinical_justification: item.clinical_justification || '',
                        autoFilledPrincipal: false,
                        autoFilledIngredient: false,
                    });
                    this.showItemModal = true;
                },

                csrfToken() {
                    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
                },

                submitItem() {
                    this.saving = true;
                    this.modalError = '';

                    const isEdit = this.editingId !== null;
                    const url = isEdit
                        ? '{{ url("/proposals/items") }}/' + this.editingId
                        : '{{ route("proposals.items.store") }}';

                    fetch(url, {
                        method: isEdit ? 'PATCH' : 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken()
                        },
                        body: JSON.stringify({
                            medicine_name: this.formItem.medicine_name,
                            sik2_medicine_code: this.formItem.sik2_medicine_code || null,
                            active_ingredient: this.formItem.active_ingredient || null,
                            principal_name: this.formItem.principal_name || null,
                            clinical_justification: this.formItem.clinical_justification || null,
                        })
                    })
                    .then(async (res) => {
                        const data = await res.json().catch(() => ({}));
                        return { status: res.status, ok: res.ok, data };
                    })
                    .then(({ status, ok, data }) => {
                        this.saving = false;
                        if (status === 401 || status === 419) {
                            this.modalError = 'Sesi Anda telah berakhir. Mengarahkan ke halaman login...';
                            setTimeout(() => { window.location.href = '{{ route("auth.gate") }}'; }, 800);
                            return;
                        }
                        if (ok && data.success) {
                            window.location.reload();
                        } else {
                            this.modalError = data.message || 'Gagal menyimpan item usulan.';
                        }
                    })
                    .catch(() => {
                        this.saving = false;
                        this.modalError = 'Terjadi kesalahan jaringan.';
                    });
                },

                deleteItem(id, name) {
                    if (!confirm(`Hapus obat "${name}" dari usulan Anda?`)) return;

                    fetch('{{ url("/proposals/items") }}/' + id, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken()
                        }
                    })
                    .then(async (res) => {
                        const data = await res.json().catch(() => ({}));
                        return { status: res.status, ok: res.ok, data };
                    })
                    .then(({ status, ok, data }) => {
                        if (status === 401 || status === 419) {
                            alert('Sesi Anda telah berakhir. Mengarahkan ke halaman login...');
                            window.location.href = '{{ route("auth.gate") }}';
                            return;
                        }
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
    @if ((session('submitted_summary') || $currentPeriodProposal !== null) && ! empty($draftKey))
        <script>
            try {
                localStorage.removeItem(@json($draftKey));
            } catch (e) {
                // ignore storage errors
            }
        </script>
    @endif
</x-layout>
