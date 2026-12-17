<x-layout title="Penawaran Principle" activeTab="principle_offers">
    @php
        $initialStartsAt = old('principle_open_starts_at', $principleStartsAt);
        $initialEndsAt = old('principle_open_ends_at', $principleEndsAt);
        $initialAllowedStatuses = old('principle_allowed_statuses', $allowedStatuses);
        $initialShowBasePrice = old('principle_show_base_price') !== null
            ? (bool) old('principle_show_base_price')
            : $period->showsBasePriceToPrinciple();
        $initialShowApolPrice = old('principle_show_apol_price') !== null
            ? (bool) old('principle_show_apol_price')
            : $period->showsApolPriceToPrinciple();

        $periodData = [
            'periodYear' => $selectedYear,
            'startsAt' => $initialStartsAt,
            'endsAt' => $initialEndsAt,
            'savedStartsAt' => $principleStartsAt,
            'savedEndsAt' => $principleEndsAt,
            'isOpen' => (bool) $period->is_principle_open,
            'allowedStatuses' => array_values((array) $initialAllowedStatuses),
            'savedAllowedStatuses' => array_values((array) $allowedStatuses),
            'showBasePrice' => $initialShowBasePrice,
            'savedShowBasePrice' => $period->showsBasePriceToPrinciple(),
            'showApolPrice' => $initialShowApolPrice,
            'savedShowApolPrice' => $period->showsApolPriceToPrinciple(),
            'updatedBy' => $period->updated_by ?? '-',
            'liveStatusType' => $liveStatus['type'],
            'liveStatusLabel' => $liveStatus['label'],
            'updateUrl' => route('principle-offers.period-settings.update'),
            'csrfToken' => csrf_token(),
        ];
    @endphp
    <script id="po-wa-messages" type="application/json">@json((object) $waMessagesMap)</script>
    <script id="po-wa-status" type="application/json">@json((object) $waStatusMap)</script>
    <script id="po-portal-urls" type="application/json">@json((object) $portalUrlsMap)</script>
    <script id="po-period-data" type="application/json">@json($periodData)</script>

    <div x-data="principleOffersPage()" class="space-y-6">
        <div
            x-show="toastMessage !== ''"
            x-cloak
            x-transition
            :class="toastType === 'error' ? 'bg-rose-800 border-rose-600/40' : 'bg-emerald-800 border-emerald-600/40'"
            class="fixed bottom-5 right-5 z-50 rounded-xl text-white px-4 py-3 text-sm font-semibold shadow-lg border"
            x-text="toastMessage"
        ></div>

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

        <!-- Card 1: Pengaturan Jadwal & Visibilitas Portal Principle -->
        <section class="bg-white rounded-2xl shadow-xs border border-slate-200 p-5 sm:p-6 space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Pengaturan Portal Penawaran Principle</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Atur jadwal pembukaan, cakupan status obat usulan, dan visibilitas harga acuan bagi Principle.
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
                    <label for="po_period_year" class="block text-xs font-semibold text-slate-700 mb-1">Tahun Formularium</label>
                    <select
                        id="po_period_year"
                        onchange="window.location.href = '{{ route('principle-offers.index') }}?year=' + this.value"
                        class="w-full sm:w-56 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                    >
                        @foreach ($availableYears as $yearOption)
                            <option value="{{ $yearOption }}" @selected($selectedYear === $yearOption)>{{ $yearOption }}</option>
                        @endforeach
                    </select>
                </div>

                <form method="POST" action="{{ route('principle-offers.period-settings.update') }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="period_year" value="{{ $selectedYear }}">
                    <input type="hidden" name="is_principle_open" :value="isOpen ? '1' : '0'">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="principle_open_starts_at" class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Mulai Portal Principle</label>
                            <input
                                id="principle_open_starts_at"
                                type="date"
                                name="principle_open_starts_at"
                                x-model="startsAt"
                                min="{{ ($selectedYear - 1) . '-01-01' }}"
                                max="{{ $selectedYear . '-12-31' }}"
                                required
                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                            >
                        </div>

                        <div>
                            <label for="principle_open_ends_at" class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Selesai Portal Principle</label>
                            <input
                                id="principle_open_ends_at"
                                type="date"
                                name="principle_open_ends_at"
                                x-model="endsAt"
                                min="{{ ($selectedYear - 1) . '-01-01' }}"
                                max="{{ $selectedYear . '-12-31' }}"
                                required
                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                            >
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-2.5">
                            <p class="text-xs font-bold text-slate-800">Cakupan Status Obat Usulan</p>
                            <p class="text-[11px] text-slate-500">Pilih status obat yang ditampilkan ke Principle. Jika semua dicentang atau dikosongkan, seluruh status akan ditampilkan.</p>
                            <div class="grid grid-cols-2 gap-2 pt-1">
                                @foreach (\App\Models\ProposalItem::statusLabels() as $statusValue => $statusLabel)
                                    <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            name="principle_allowed_statuses[]"
                                            value="{{ $statusValue }}"
                                            x-model="allowedStatuses"
                                            class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                        >
                                        <span>{{ $statusLabel }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 space-y-2.5">
                            <p class="text-xs font-bold text-slate-800">Visibilitas Harga Acuan</p>
                            <p class="text-[11px] text-slate-500">Tentukan harga acuan yang ditampilkan kepada Principle pada portal penawaran.</p>
                            <div class="space-y-2.5 pt-1">
                                <label class="flex items-center justify-between gap-3 text-xs text-slate-700 cursor-pointer">
                                    <span>Tampilkan Harga Dasar (SIMRS) ke Principle</span>
                                    <input type="hidden" name="principle_show_base_price" value="0">
                                    <input
                                        type="checkbox"
                                        name="principle_show_base_price"
                                        value="1"
                                        x-model="showBasePrice"
                                        class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                    >
                                </label>
                                <label class="flex items-center justify-between gap-3 text-xs text-slate-700 cursor-pointer">
                                    <span>Tampilkan Harga APOL ke Principle</span>
                                    <input type="hidden" name="principle_show_apol_price" value="0">
                                    <input
                                        type="checkbox"
                                        name="principle_show_apol_price"
                                        value="1"
                                        x-model="showApolPrice"
                                        class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                    >
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p x-show="hasUnsavedSettings()" x-cloak class="text-xs font-medium text-amber-700">
                            Ada perubahan pengaturan yang belum disimpan. Klik Simpan Pengaturan untuk memperbarui.
                        </p>
                        <button
                            type="submit"
                            class="ml-auto px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold shadow-xs transition cursor-pointer"
                        >
                            Simpan Pengaturan
                        </button>
                    </div>
                </form>

                <div class="flex items-center justify-between gap-4 rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">Status Portal Principle Dibuka</p>
                        <p class="text-xs text-slate-500">Aktifkan agar Principle dapat mengakses tautan dan mengisi penawaran pada rentang tanggal pembukaan.</p>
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
                            aria-label="Status Portal Principle Dibuka"
                            :aria-checked="isOpen.toString()"
                            :disabled="isSavingPeriod"
                            @click="togglePortalOpen()"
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

        <!-- Card 2: Ringkasan Progres Penawaran -->
        <section class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Total Principle Periode</p>
                <p class="text-2xl font-bold text-slate-900 mt-1">{{ $summary['total_principals'] }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Undangan WA Terkirim</p>
                <p class="text-2xl font-bold text-emerald-700 mt-1">{{ $summary['wa_sent_count'] }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Draft / Final</p>
                <p class="text-2xl font-bold text-sky-700 mt-1">{{ $summary['draft_count'] }} / {{ $summary['finalized_count'] }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Siap Diterapkan ke Rekap</p>
                <p class="text-2xl font-bold text-amber-600 mt-1">{{ $summary['unapplied_offers_count'] }}</p>
            </div>
        </section>

        <!-- Card 3: Daftar Principle & Distribusi Magic Link -->
        <section class="bg-white rounded-2xl shadow-xs border border-slate-200 overflow-hidden">
            <div class="p-5 sm:p-6 border-b border-slate-200 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Daftar Principle &amp; Distribusi Magic Link — {{ $selectedYear }}</h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Buat tautan unik per Principle, kelola kontak PIC, kirim undangan WhatsApp, dan tinjau penawaran masuk.
                        </p>
                    </div>

                    <form method="POST" action="{{ route('principle-offers.invitations.generate-all') }}">
                        @csrf
                        <input type="hidden" name="period_year" value="{{ $selectedYear }}">
                        <button
                            type="submit"
                            class="px-4 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold shadow-xs transition cursor-pointer whitespace-nowrap"
                        >
                            Buat Magic Link untuk Semua Principle
                        </button>
                    </form>
                </div>

                <form method="GET" action="{{ route('principle-offers.index') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <input type="hidden" name="year" value="{{ $selectedYear }}">
                    <input
                        type="text"
                        name="search"
                        value="{{ $filters['search'] }}"
                        placeholder="Cari nama Principle atau PIC..."
                        class="rounded-xl border border-slate-300 px-3 py-2 text-sm text-slate-800 focus:border-emerald-600 outline-none"
                    >
                    <select
                        name="status"
                        class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-600 outline-none"
                    >
                        <option value="all" @selected($filters['status'] === 'all')>Semua Status</option>
                        <option value="no_link" @selected($filters['status'] === 'no_link')>Belum Ada Link</option>
                        <option value="wa_not_sent" @selected($filters['status'] === 'wa_not_sent')>WA Belum Dikirim</option>
                        <option value="wa_sent" @selected($filters['status'] === 'wa_sent')>WA Terkirim</option>
                        <option value="draft" @selected($filters['status'] === 'draft')>Draft</option>
                        <option value="finalized" @selected($filters['status'] === 'finalized')>Final</option>
                        <option value="needs_apply" @selected($filters['status'] === 'needs_apply')>Siap Diterapkan</option>
                    </select>
                    <div class="flex items-center gap-2">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-sm font-semibold cursor-pointer">
                            Filter
                        </button>
                        @if ($filters['search'] !== '' || $filters['status'] !== 'all')
                            <a href="{{ route('principle-offers.index', ['year' => $selectedYear]) }}" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-medium">
                                Reset
                            </a>
                        @endif
                    </div>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-700">
                    <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-600 uppercase tracking-wider">
                        <tr>
                            <th class="py-3 px-4">Principle</th>
                            <th class="py-3 px-4">Kontak PIC / WA</th>
                            <th class="py-3 px-4">Status &amp; Progres</th>
                            <th class="py-3 px-4">Distribusi Magic Link &amp; WA</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($principalRows as $row)
                            @php
                                /** @var \App\Models\PrincipalInvitation|null $inv */
                                $inv = $row['invitation'];
                            @endphp
                            <tr class="hover:bg-slate-50/70">
                                <td class="py-3.5 px-4 align-top">
                                    <div class="font-bold text-slate-900 text-sm">{{ $row['principal_name'] }}</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        {{ $row['medicine_count'] }} obat masuk cakupan
                                        @if ($row['total_period_medicines'] !== $row['medicine_count'])
                                            (total periode: {{ $row['total_period_medicines'] }})
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 align-top">
                                    <div class="font-medium text-slate-800">{{ $row['pic_name'] ?: '-' }}</div>
                                    <div class="text-[11px] text-slate-500 font-mono">{{ $row['pic_phone'] ?: '-' }}</div>
                                    <button
                                        type="button"
                                        @click="openContactModal(@js([
                                            'principal_name' => $row['principal_name'],
                                            'pic_name' => $row['pic_name'] ?? '',
                                            'pic_phone' => $row['pic_phone'] ?? '',
                                        ]))"
                                        class="mt-1.5 inline-flex items-center px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold cursor-pointer"
                                    >
                                        Edit Kontak
                                    </button>
                                </td>
                                <td class="py-3.5 px-4 align-top space-y-1">
                                    @if ($inv === null)
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-600">
                                            Belum Ada Link
                                        </span>
                                    @else
                                        @if ($inv->isFinalized())
                                            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                                Final ({{ $row['responded_count'] }}/{{ $row['medicine_count'] }})
                                            </span>
                                        @else
                                            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold bg-sky-50 text-sky-800 border border-sky-200">
                                                Draft ({{ $row['responded_count'] }}/{{ $row['medicine_count'] }})
                                            </span>
                                        @endif

                                        @if ($row['unapplied_count'] > 0)
                                            <div>
                                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                                    {{ $row['unapplied_count'] }} siap diterapkan
                                                </span>
                                            </div>
                                        @endif

                                        @if ($inv->access_override === 'open')
                                            <div>
                                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Dibuka Khusus</span>
                                            </div>
                                        @elseif ($inv->access_override === 'closed')
                                            <div>
                                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">Ditutup Khusus</span>
                                            </div>
                                        @endif
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 align-top">
                                    @if ($inv === null)
                                        <form method="POST" action="{{ route('principle-offers.invitations.regenerate') }}">
                                            @csrf
                                            <input type="hidden" name="period_year" value="{{ $selectedYear }}">
                                            <input type="hidden" name="principal_name" value="{{ $row['principal_name'] }}">
                                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-semibold cursor-pointer">
                                                Buat Magic Link
                                            </button>
                                        </form>
                                    @else
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <button
                                                type="button"
                                                @click="copyPortalUrl('{{ $inv->id }}')"
                                                class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold cursor-pointer"
                                            >
                                                Salin Link
                                            </button>
                                            <button
                                                type="button"
                                                @click="copyWaMessage('{{ $inv->id }}')"
                                                class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-[11px] font-semibold cursor-pointer"
                                            >
                                                Salin WA
                                            </button>
                                            @if ($row['wa_url'])
                                                <a
                                                    href="{{ $row['wa_url'] }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    @click="markWaSent('{{ $inv->id }}', 'wa_me')"
                                                    class="px-2.5 py-1 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-semibold"
                                                >
                                                    Kirim WA
                                                </a>
                                            @endif
                                            <button
                                                type="button"
                                                @click="openRegenerateModal(@js($row['principal_name']))"
                                                class="px-2.5 py-1 rounded-lg bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 text-[11px] font-semibold cursor-pointer"
                                            >
                                                Regenerasi
                                            </button>
                                        </div>
                                        <div class="mt-1.5 flex items-center gap-2 text-[11px]">
                                            <template x-if="waStatusMap['{{ $inv->id }}']?.sent">
                                                <span class="text-emerald-700 font-medium">
                                                    WA Terkirim (<span x-text="waStatusMap['{{ $inv->id }}'].method_label"></span>)
                                                    <button type="button" @click="toggleManualWa('{{ $inv->id }}', 'reset')" class="ml-1 text-slate-400 hover:text-rose-600 underline cursor-pointer">Reset</button>
                                                </span>
                                            </template>
                                            <template x-if="!waStatusMap['{{ $inv->id }}']?.sent">
                                                <span class="text-slate-400">
                                                    WA Belum Dikirim
                                                    <button type="button" @click="toggleManualWa('{{ $inv->id }}', 'mark')" class="ml-1 text-emerald-700 hover:underline cursor-pointer">Tandai Terkirim</button>
                                                </span>
                                            </template>
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 align-top text-right whitespace-nowrap">
                                    @if ($inv !== null)
                                        <a
                                            href="{{ route('principle-offers.invitations.show', $inv) }}"
                                            class="inline-flex items-center px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-semibold"
                                        >
                                            Lihat &amp; Terapkan
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 px-4 text-center text-slate-400">
                                    Belum ada Principle dengan usulan obat pada periode {{ $selectedYear }}.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Modal Edit Kontak PIC -->
        <div x-show="showContactModal" x-cloak class="fixed inset-0 m-0! z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div @click.outside="showContactModal = false" class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-base font-bold text-slate-900">Edit Kontak PIC Principle</h3>
                    <button type="button" @click="showContactModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">&times;</button>
                </div>
                <form method="POST" action="{{ route('principle-offers.contacts.save') }}" class="space-y-3.5">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="period_year" value="{{ $selectedYear }}">
                    <input type="hidden" name="principal_name" x-model="contactForm.principal_name">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Principle</label>
                        <input type="text" x-model="contactForm.principal_name" disabled class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama PIC / Sales</label>
                        <input type="text" name="pic_name" x-model="contactForm.pic_name" maxlength="120" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">No. HP / WhatsApp</label>
                        <input type="text" name="pic_phone" x-model="contactForm.pic_phone" maxlength="32" placeholder="081234567890" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showContactModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-semibold cursor-pointer">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold cursor-pointer">Simpan Kontak</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Konfirmasi Regenerasi Link -->
        <div x-show="showRegenerateModal" x-cloak class="fixed inset-0 m-0! z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div @click.outside="showRegenerateModal = false" class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
                <h3 class="text-base font-bold text-slate-900">Regenerasi Magic Link?</h3>
                <p class="text-xs text-slate-600">
                    Tautan lama untuk <strong x-text="regeneratePrincipalName"></strong> akan langsung tidak berlaku. Data penawaran yang sudah masuk tetap aman tersimpan.
                </p>
                <form method="POST" action="{{ route('principle-offers.invitations.regenerate') }}" class="flex justify-end gap-2 pt-2">
                    @csrf
                    <input type="hidden" name="period_year" value="{{ $selectedYear }}">
                    <input type="hidden" name="principal_name" x-model="regeneratePrincipalName">
                    <button type="button" @click="showRegenerateModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold cursor-pointer">Ya, Regenerasi Link</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function principleOffersPage() {
            const periodData = JSON.parse(document.getElementById('po-period-data').textContent);
            const waMessagesMap = JSON.parse(document.getElementById('po-wa-messages').textContent);
            const waStatusMap = JSON.parse(document.getElementById('po-wa-status').textContent);
            const portalUrlsMap = JSON.parse(document.getElementById('po-portal-urls').textContent);

            return {
                periodYear: periodData.periodYear,
                startsAt: periodData.startsAt || '',
                endsAt: periodData.endsAt || '',
                savedStartsAt: periodData.savedStartsAt || '',
                savedEndsAt: periodData.savedEndsAt || '',
                isOpen: Boolean(periodData.isOpen),
                allowedStatuses: Array.isArray(periodData.allowedStatuses) ? [...periodData.allowedStatuses] : [],
                savedAllowedStatuses: Array.isArray(periodData.savedAllowedStatuses) ? [...periodData.savedAllowedStatuses] : [],
                showBasePrice: Boolean(periodData.showBasePrice),
                savedShowBasePrice: Boolean(periodData.savedShowBasePrice),
                showApolPrice: Boolean(periodData.showApolPrice),
                savedShowApolPrice: Boolean(periodData.savedShowApolPrice),
                updatedBy: periodData.updatedBy || '-',
                liveStatusType: periodData.liveStatusType,
                liveStatusLabel: periodData.liveStatusLabel,
                updateUrl: periodData.updateUrl,
                csrfToken: periodData.csrfToken,
                isSavingPeriod: false,
                waMessagesMap,
                waStatusMap,
                portalUrlsMap,
                toastMessage: '',
                toastType: 'success',
                toastTimer: null,
                showContactModal: false,
                contactForm: { principal_name: '', pic_name: '', pic_phone: '' },
                showRegenerateModal: false,
                regeneratePrincipalName: '',

                liveStatusBadgeClass() {
                    if (this.liveStatusType === 'active') return 'bg-emerald-100 text-emerald-800 border-emerald-200';
                    if (this.liveStatusType === 'scheduled') return 'bg-amber-100 text-amber-800 border-amber-200';
                    if (this.liveStatusType === 'closed') return 'bg-rose-100 text-rose-800 border-rose-200';
                    return 'bg-slate-100 text-slate-700 border-slate-200';
                },

                hasUnsavedSettings() {
                    const currentStatuses = [...this.allowedStatuses].sort().join(',');
                    const savedStatuses = [...this.savedAllowedStatuses].sort().join(',');

                    return this.startsAt !== this.savedStartsAt
                        || this.endsAt !== this.savedEndsAt
                        || currentStatuses !== savedStatuses
                        || Boolean(this.showBasePrice) !== Boolean(this.savedShowBasePrice)
                        || Boolean(this.showApolPrice) !== Boolean(this.savedShowApolPrice);
                },

                async togglePortalOpen() {
                    if (this.isSavingPeriod) return;
                    const previousOpen = this.isOpen;
                    this.isOpen = !this.isOpen;
                    const saved = await this.savePortalOpenStatus();
                    if (!saved) {
                        this.isOpen = previousOpen;
                    }
                },

                async savePortalOpenStatus() {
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
                                principle_open_starts_at: this.savedStartsAt,
                                principle_open_ends_at: this.savedEndsAt,
                                is_principle_open: this.isOpen ? 1 : 0,
                                principle_allowed_statuses: this.savedAllowedStatuses,
                                principle_show_base_price: this.savedShowBasePrice ? 1 : 0,
                                principle_show_apol_price: this.savedShowApolPrice ? 1 : 0,
                            }),
                        });

                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) {
                            this.showToast(data.message || 'Gagal menyimpan status portal Principle.', 'error');
                            return false;
                        }

                        if (data.period) {
                            this.savedStartsAt = data.period.principle_open_starts_at || this.savedStartsAt;
                            this.savedEndsAt = data.period.principle_open_ends_at || this.savedEndsAt;
                            this.isOpen = Boolean(data.period.is_principle_open);
                            this.updatedBy = data.period.updated_by || '-';
                        }
                        if (data.live_status) {
                            this.liveStatusType = data.live_status.type;
                            this.liveStatusLabel = data.live_status.label;
                        }

                        this.showToast(data.message || 'Status portal Principle berhasil disimpan.', 'success');
                        return true;
                    } catch {
                        this.showToast('Terjadi kesalahan jaringan saat menyimpan status portal.', 'error');
                        return false;
                    } finally {
                        this.isSavingPeriod = false;
                    }
                },

                showToast(msg, type = 'success') {
                    this.toastMessage = msg;
                    this.toastType = type;
                    if (this.toastTimer) clearTimeout(this.toastTimer);
                    this.toastTimer = setTimeout(() => { this.toastMessage = ''; }, 3000);
                },

                openContactModal(data) {
                    this.contactForm = { ...data };
                    this.showContactModal = true;
                },

                openRegenerateModal(name) {
                    this.regeneratePrincipalName = name;
                    this.showRegenerateModal = true;
                },

                async copyPortalUrl(invId) {
                    const url = this.portalUrlsMap[invId];
                    if (!url) return;
                    await navigator.clipboard.writeText(url);
                    this.showToast('Tautan Portal Principle berhasil disalin.');
                },

                async copyWaMessage(invId) {
                    const msg = this.waMessagesMap[invId];
                    if (!msg) return;
                    await navigator.clipboard.writeText(msg);
                    this.showToast('Pesan undangan WA berhasil disalin.');
                    this.markWaSent(invId, 'copy_wa');
                },

                async markWaSent(invId, method) {
                    const statusObj = this.waStatusMap[invId];
                    if (!statusObj?.update_url) return;
                    const res = await fetch(statusObj.update_url, {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                        body: JSON.stringify({ action: 'mark', method }),
                    });
                    if (res.ok) {
                        const data = await res.json();
                        this.waStatusMap[invId] = data.wa_status;
                    }
                },

                async toggleManualWa(invId, action) {
                    const statusObj = this.waStatusMap[invId];
                    if (!statusObj?.update_url) return;
                    const payload = action === 'mark' ? { action: 'mark', method: 'manual' } : { action: 'reset' };
                    const res = await fetch(statusObj.update_url, {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                        body: JSON.stringify(payload),
                    });
                    if (res.ok) {
                        const data = await res.json();
                        this.waStatusMap[invId] = data.wa_status;
                        this.showToast(data.message);
                    }
                },
            };
        }
    </script>
</x-layout>
