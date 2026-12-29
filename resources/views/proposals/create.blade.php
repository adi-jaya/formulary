<x-layout :title="'Formulir Usulan Obat Formularium'" :activeTab="'form'">
    @php
        $defaultItem = [['medicine_name' => '', 'sik2_medicine_code' => '', 'active_ingredient' => '', 'principal_name' => '', 'clinical_justification' => '']];
        $initialItems = old('items');
        if (! is_array($initialItems) && is_string(old('items_json'))) {
            $decodedOldItems = json_decode(old('items_json'), true);
            $initialItems = (json_last_error() === JSON_ERROR_NONE && is_array($decodedOldItems) && array_is_list($decodedOldItems))
                ? $decodedOldItems
                : null;
        }
        $initialItems = is_array($initialItems) && count($initialItems) > 0 ? $initialItems : $defaultItem;
    @endphp
    <!-- Safe JSON Data Carrier for Alpine Component -->
    <script id="proposal-form-data" type="application/json">
        {!! json_encode([
            'initialItems' => $initialItems,
            'initialNotes' => old('notes', ''),
            'hasOldInput' => session()->hasOldInput(),
            'hasFlashSuccess' => session()->has('submitted_summary'),
            'draftKey' => "formulary_draft_v2_{$doctorId}_{$periodYear}",
            'keepAliveUrl' => route('auth.keep-alive'),
            'gateUrl' => route('auth.gate'),
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}
    </script>

    <div class="space-y-6" x-data="proposalForm">

        <!-- Validation Errors Alert -->
        @if ($errors->any())
            <div class="rounded-2xl bg-rose-50 border border-rose-200 p-4 text-rose-900 text-sm shadow-xs">
                <div class="flex items-center gap-2 font-semibold">
                    <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                    Mohon periksa kembali formulir Anda:
                </div>
                <ul class="mt-2 list-disc list-inside space-y-1 text-xs text-rose-800 pl-2">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (session('info'))
            <div class="rounded-2xl bg-sky-50 border border-sky-200 p-4 text-sky-900 text-xs font-medium shadow-xs flex items-start gap-2.5">
                <svg class="w-4 h-4 text-sky-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>{{ session('info') }}</span>
            </div>
        @endif

        <!-- Session Expired Banner -->
        <div x-show="sessionExpired"
             x-transition.opacity
             class="rounded-2xl bg-amber-50 border border-amber-300 p-4 text-amber-950 text-xs shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3"
             style="display: none;">
            <div class="flex items-start gap-2.5">
                <svg class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <div class="space-y-0.5">
                    <p class="font-bold text-amber-950">Sesi Login Telah Berakhir</p>
                    <p class="text-amber-900 leading-relaxed">
                        Sesi Anda telah berakhir, namun draf usulan Anda sudah tersimpan otomatis di perangkat ini.
                        Silakan login ulang dengan passcode — isian Anda akan dipulihkan otomatis.
                    </p>
                </div>
            </div>
            <button type="button"
                    @click="goToRelogin()"
                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs shrink-0 shadow-xs transition-colors cursor-pointer">
                Login Ulang &amp; Pulihkan Draf
            </button>
        </div>

        <!-- Network / Submit Error Alert -->
        <div x-show="submitError"
             x-transition.opacity
             class="rounded-2xl bg-rose-50 border border-rose-200 p-4 text-rose-900 text-xs font-medium shadow-xs flex items-start gap-2.5"
             style="display: none;">
            <svg class="w-5 h-5 text-rose-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
            </svg>
            <span x-text="submitError"></span>
        </div>

        <!-- Client-side Duplicate Alert -->
        <div x-show="duplicateError"
             x-transition.opacity
             class="rounded-2xl bg-amber-50 border border-amber-300 p-4 text-amber-900 text-xs font-medium shadow-xs flex items-center gap-2.5"
             style="display: none;">
            <svg class="w-5 h-5 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
            </svg>
            <span x-text="duplicateError"></span>
        </div>

        <!-- Unsaved Draft Restored Notice Banner -->
        <div x-show="isDraftRestored"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 -translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 -translate-y-2"
             class="rounded-xl bg-amber-50 border border-amber-200 p-3.5 flex items-center justify-between text-xs text-amber-900 shadow-xs"
             style="display: none;">
            <div class="flex items-center gap-2">
                <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>Memulihkan draf usulan belum terkirim dari penyimpanan perangkat Anda.</span>
            </div>
            <button type="button" @click="clearDraft()" class="font-semibold text-rose-700 hover:text-rose-900 underline ml-3 shrink-0 cursor-pointer">
                Kosongkan &amp; Mulai Baru
            </button>
        </div>

        <!-- Draft Storage Quota / Unavailable Warning Banner -->
        <div x-show="draftSaveError"
             x-transition.opacity
             class="rounded-xl bg-rose-50 border border-rose-200 p-3.5 flex items-start gap-2.5 text-xs text-rose-900 shadow-xs"
             style="display: none;">
            <svg class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
            </svg>
            <span x-text="draftSaveError"></span>
        </div>

        <form id="proposal-form"
              method="POST"
              action="{{ route('proposals.store') }}"
              @submit.prevent="openCommitModal()"
              @keydown.ctrl.enter.prevent="openCommitModal()"
              @keydown.meta.enter.prevent="openCommitModal()"
              class="space-y-6 pb-16 sm:pb-0">
            @csrf
            <input type="hidden" name="items_json" x-ref="itemsJson">

            <!-- Card Header Form: Identitas Dokter & Tanggal (Readonly dari Sesi) -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5 sm:p-6">
                <div class="border-b border-slate-100 pb-4 mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                            <span class="w-2 h-5 bg-emerald-600 rounded-full inline-block"></span>
                            Identitas Pengusul &amp; Tanggal Usulan
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Data dokter pengusul dan tanggal pengisian ditetapkan otomatis oleh sistem sesuai sesi login Anda.
                        </p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold w-fit">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        Formularium {{ $periodYear }}
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3">
                        <span class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Nama Dokter Pengusul</span>
                        <span class="mt-1 block text-sm font-bold text-slate-900">{{ $doctorName }}</span>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3">
                        <span class="block text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Tanggal Usulan</span>
                        <span class="mt-1 block text-sm font-bold text-slate-900">{{ $todayFormatted }}</span>
                        <span class="block text-[11px] text-slate-400 mt-0.5">{{ $todayIso }}</span>
                    </div>
                </div>
            </div>

            <!-- Dynamic Medicine Repeater Card -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5 sm:p-6">
                <div class="flex items-center justify-between border-b border-slate-100 pb-4 mb-5">
                    <div>
                        <h2 class="text-base font-bold text-slate-900 flex items-center gap-2">
                            <span class="w-2 h-5 bg-emerald-600 rounded-full inline-block"></span>
                            Daftar Obat yang Diusulkan
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Ketik nama obat atau bahan aktif untuk melihat saran dari SIMRS. Usulan hanya dapat dikirim 1 kali per periode tahun.
                        </p>
                    </div>
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 shrink-0">
                        Total: <span x-text="items.length"></span> obat
                    </span>
                </div>

                <div class="space-y-4">
                    <template x-for="(item, index) in items" :key="index">
                        <div class="p-4 rounded-xl border transition-all space-y-3 relative group"
                             :class="isDuplicate(index) ? 'border-amber-400 bg-amber-50/50' : 'border-slate-200 bg-slate-50/40 hover:bg-slate-50/90'">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <span class="inline-flex items-center justify-center w-6 h-6 rounded-lg bg-emerald-100 text-emerald-800 text-xs font-bold" x-text="index + 1"></span>
                                    <span x-show="item.sik2_medicine_code"
                                          class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200"
                                          style="display: none;">
                                        Ada di SIMRS
                                    </span>
                                    <span x-show="isDuplicate(index)"
                                          class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-100 text-amber-900 border border-amber-300"
                                          style="display: none;">
                                        Duplikat dalam formulir
                                    </span>
                                </div>

                                <button type="button"
                                        @click="removeItem(index)"
                                        :disabled="items.length <= 1"
                                        class="text-xs text-slate-400 hover:text-rose-600 disabled:opacity-30 disabled:pointer-events-none transition-colors flex items-center gap-1 font-medium cursor-pointer">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                    Hapus
                                </button>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <!-- Medicine Autocomplete -->
                                <div class="relative"
                                     x-data="medicineAutocomplete(item)"
                                     @click.outside="isOpen = false">
                                    <label class="block text-xs font-medium text-slate-700 mb-1">
                                        Nama Obat &amp; Bentuk Sediaan <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text"
                                           x-model="item.medicine_name"
                                           data-medicine-input
                                           @input="handleInput($event)"
                                           @keydown.arrow-down.prevent="navigateDown()"
                                           @keydown.arrow-up.prevent="navigateUp()"
                                           @keydown.enter.prevent="selectHighlighted()"
                                           @keydown.escape="isOpen = false"
                                           placeholder="Contoh: Diarvit 100 Mg Tab"
                                           required
                                           autocomplete="off"
                                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 focus:outline-hidden transition-all">

                                    <!-- Medicine Dropdown Suggestions -->
                                    <div x-show="isOpen && suggestions.length > 0"
                                         x-transition.opacity.duration.150ms
                                         class="absolute z-20 mt-1 max-h-64 w-full min-w-[260px] overflow-auto rounded-xl bg-white py-1 text-sm shadow-xl border border-slate-200"
                                         style="display: none;">
                                        <template x-for="(sug, sIndex) in suggestions" :key="sIndex">
                                            <div @click="pick(sug)"
                                                 :class="{ 'bg-emerald-50 text-emerald-950 font-medium': highlightedIndex === sIndex }"
                                                 class="cursor-pointer px-3.5 py-2.5 hover:bg-emerald-50 hover:text-emerald-950 text-xs border-b border-slate-50 last:border-b-0 space-y-1">
                                                <div class="flex items-start justify-between gap-2">
                                                    <span class="font-semibold text-slate-800" x-text="sug.medicine_name"></span>
                                                    <div class="flex items-center gap-1 shrink-0">
                                                        <span x-show="sug.in_simrs"
                                                              class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 text-emerald-800">
                                                            Ada di SIMRS
                                                        </span>
                                                        <span x-show="sug.already_proposed"
                                                              class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-100 text-amber-800">
                                                            Sudah Diusulkan
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="flex items-center justify-between gap-2 text-[11px] text-slate-400">
                                                    <span x-text="sug.active_ingredient || ''"></span>
                                                    <span x-show="sug.principal_name" class="italic" x-text="sug.principal_name"></span>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </div>

                                <!-- Active Ingredient (Bahan Aktif) -->
                                <div>
                                    <label class="block text-xs font-medium text-slate-700 mb-1">
                                        Bahan Aktif / Kandungan <span class="text-slate-400 text-[11px] font-normal">(Opsional)</span>
                                    </label>
                                    <input type="text"
                                           x-model="item.active_ingredient"
                                           @input="item.autoFilledIngredient = false"
                                           maxlength="255"
                                           placeholder="Contoh: Attapulgite 600 mg"
                                           autocomplete="off"
                                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 focus:outline-hidden transition-all">
                                </div>

                                <!-- Principal Autocomplete -->
                                <div class="relative"
                                     x-data="principalAutocomplete(item)"
                                     @click.outside="isOpen = false">
                                    <label class="block text-xs font-medium text-slate-700 mb-1">
                                        Nama Principle / Pabrik <span class="text-slate-400 text-[11px] font-normal">(Opsional)</span>
                                    </label>
                                    <input type="text"
                                           x-model="item.principal_name"
                                           @input="handleInput($event)"
                                           @keydown.arrow-down.prevent="navigateDown()"
                                           @keydown.arrow-up.prevent="navigateUp()"
                                           @keydown.enter.prevent="selectHighlighted()"
                                           @keydown.escape="isOpen = false"
                                           placeholder="Contoh: Novell, Sanbe, Kalbe"
                                           autocomplete="off"
                                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 focus:outline-hidden transition-all">

                                    <!-- Principal Dropdown Suggestions -->
                                    <div x-show="isOpen && suggestions.length > 0"
                                         x-transition.opacity.duration.150ms
                                         class="absolute z-20 mt-1 max-h-48 w-full overflow-auto rounded-xl bg-white py-1 text-sm shadow-xl border border-slate-200"
                                         style="display: none;">
                                        <template x-for="(pName, pIndex) in suggestions" :key="pIndex">
                                            <div @click="pick(pName)"
                                                 :class="{ 'bg-emerald-50 text-emerald-950 font-medium': highlightedIndex === pIndex }"
                                                 class="cursor-pointer px-3.5 py-2 hover:bg-emerald-50 hover:text-emerald-950 text-xs border-b border-slate-50 last:border-b-0">
                                                <span x-text="pName"></span>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            <!-- Clinical Justification (Alasan Klinis) -->
                            <div class="pt-1">
                                <label class="block text-xs font-medium text-slate-700 mb-1">
                                    Alasan Klinis / Justifikasi Pengusulan <span class="text-slate-400 text-[11px] font-normal">(Opsional)</span>
                                </label>
                                <textarea x-model="item.clinical_justification"
                                          rows="2"
                                          maxlength="2000"
                                          placeholder="Uraikan efikasi, keunggulan dibanding formularium lama, atau urgensi terapi..."
                                          class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 focus:outline-hidden transition-all resize-y"></textarea>
                                <div class="flex justify-end text-[11px] text-slate-400 mt-1">
                                    <span x-text="(item.clinical_justification || '').length"></span> / 2.000 karakter
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Catatan / Rekomendasi Tambahan Pengusul -->
                <div class="mt-6 pt-5 border-t border-slate-200">
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                        Catatan / Rekomendasi Tambahan Pengusul <span class="text-slate-400 text-xs font-normal normal-case">(Opsional)</span>
                    </label>
                    <textarea name="notes"
                              x-model="notes"
                              rows="3"
                              maxlength="2000"
                              placeholder="Tuliskan catatan khusus terkait ketersediaan di distributor, alternatif substitusi, atau catatan tambahan lainnya..."
                              class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 focus:outline-hidden transition-all resize-y @error('notes') border-rose-500 bg-rose-50/30 @enderror"></textarea>
                    <div class="flex justify-end text-[11px] text-slate-400 mt-1">
                        <span x-text="(notes || '').length"></span> / 2.000 karakter
                    </div>
                    @error('notes')
                        <p class="mt-1 text-xs text-rose-600 font-medium">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mt-4 pt-3 flex flex-col sm:flex-row items-center justify-between gap-3 border-t border-slate-100">
                    <button type="button"
                            @click="addItem()"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl border border-dashed border-emerald-600/60 bg-emerald-50/50 hover:bg-emerald-50 text-emerald-800 text-xs font-semibold transition-all cursor-pointer">
                        <svg class="w-4 h-4 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Tambah Baris Obat Lainnya
                    </button>

                    <button type="button"
                            @click="openCommitModal()"
                            :disabled="submitting"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-6 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-semibold text-sm shadow-sm transition-all disabled:opacity-50 disabled:pointer-events-none cursor-pointer">
                        <svg x-show="!submitting" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        </svg>
                        <svg x-show="submitting" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" style="display: none;">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span x-text="submitting ? 'Mengirim Usulan...' : `Kirim Usulan Obat (${items.length} Obat)`"></span>
                    </button>
                </div>
            </div>

            <!-- Safe-Area Mobile Floating Action Bar -->
            <div x-show="!isKeyboardVisible"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 translate-y-4"
                 x-transition:enter-end="opacity-100 translate-y-0"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100 translate-y-0"
                 x-transition:leave-end="opacity-0 translate-y-4"
                 class="fixed bottom-0 inset-x-0 bg-white/95 backdrop-blur-md border-t border-slate-200/80 p-3 sm:hidden z-30 shadow-xl pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))]">
                <div class="flex items-center justify-between gap-3 max-w-lg mx-auto">
                    <div class="text-xs font-medium text-slate-600">
                        Total: <span class="font-bold text-slate-900" x-text="items.length"></span> obat
                    </div>
                    <button type="button"
                            @click="openCommitModal()"
                            :disabled="submitting"
                            class="inline-flex items-center justify-center gap-1.5 px-5 py-2.5 rounded-xl bg-emerald-700 active:bg-emerald-800 text-white font-semibold text-xs shadow-sm transition-all disabled:opacity-50 cursor-pointer">
                        <svg x-show="!submitting" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        </svg>
                        <span x-text="submitting ? 'Mengirim...' : 'Kirim Usulan'"></span>
                    </button>
                </div>
            </div>
        </form>

        <!-- Modal Konfirmasi & Komitmen -->
        <div x-show="showCommitModal"
             x-transition.opacity
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
             style="display: none;">
            <div @click.outside="showCommitModal = false"
                 class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-md w-full p-6 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Konfirmasi &amp; Komitmen Usulan Obat</h3>
                        <p class="text-xs text-slate-500 mt-0.5">{{ $doctorName }} &bull; Periode {{ $periodYear }}</p>
                    </div>
                </div>

                <div class="rounded-xl bg-emerald-50/70 border border-emerald-200/80 p-4 text-xs text-emerald-950 space-y-2 leading-relaxed">
                    <p>
                        Terima kasih atas kontribusi Anda dalam menyusun Formularium Rumah Sakit Aisyiyah Siti Fatimah Tulangan.
                    </p>
                    <p>
                        Anda akan mengirimkan sebanyak <strong x-text="items.length"></strong> <strong>item usulan obat</strong>.
                        Dengan mengirimkan usulan ini, kami memohon kesediaan dan komitmen Anda untuk turut meresepkan obat yang telah disetujui masuk ke dalam Formularium RS sesuai indikasi klinis demi pelayanan pasien yang optimal dan berkesinambungan.
                    </p>
                    <p class="text-[11px] text-emerald-800">
                        Catatan: Pengiriman formulir hanya dapat dilakukan 1 kali per periode tahun. Selama periode pengisian masih dibuka dan item belum ditelaah Tim Farmasi/KFT, Anda tetap dapat mengubah atau menambah item pada halaman Rekapitulasi.
                    </p>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button type="button"
                            @click="showCommitModal = false"
                            class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors cursor-pointer">
                        Periksa Kembali
                    </button>
                    <button type="button"
                            @click="confirmSubmit()"
                            :disabled="submitting"
                            class="px-5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer disabled:opacity-50">
                        Ya, Kirim Usulan
                    </button>
                </div>
            </div>
        </div>
    </div>
</x-layout>
