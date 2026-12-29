<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-900">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Gerbang Passcode — Formularium RS Aisyiyah Siti Fatimah Tulangan</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full font-sans text-slate-800 antialiased bg-gradient-to-br from-emerald-950 via-emerald-900 to-slate-900 flex items-center justify-center p-4">
    <div
        x-data="{
            digits: ['', '', '', '', '', ''],
            loading: false,
            errorMessage: '',
            welcomeMessage: '',
            redirectUrl: '',
            init() {
                this.$nextTick(() => this.focusBox(0));
            },
            focusBox(idx) {
                const el = this.$refs['digit' + idx];
                if (el) {
                    el.focus();
                    el.select();
                }
            },
            handleInput(idx, event) {
                const raw = (event.target.value || '').replace(/\D/g, '');
                if (raw.length > 1) {
                    this.fillFromString(raw, idx);
                    return;
                }
                this.digits[idx] = raw;
                event.target.value = raw;
                this.errorMessage = '';

                if (raw !== '' && idx < 5) {
                    this.focusBox(idx + 1);
                }

                if (this.code().length === 6) {
                    this.submitPasscode();
                }
            },
            handleKeydown(idx, event) {
                if (event.key === 'Backspace' && this.digits[idx] === '' && idx > 0) {
                    event.preventDefault();
                    this.digits[idx - 1] = '';
                    this.focusBox(idx - 1);
                } else if (event.key === 'ArrowLeft' && idx > 0) {
                    event.preventDefault();
                    this.focusBox(idx - 1);
                } else if (event.key === 'ArrowRight' && idx < 5) {
                    event.preventDefault();
                    this.focusBox(idx + 1);
                }
            },
            handlePaste(event) {
                event.preventDefault();
                const pasted = (event.clipboardData?.getData('text') || '').replace(/\D/g, '');
                if (pasted !== '') {
                    this.fillFromString(pasted, 0);
                }
            },
            fillFromString(str, startIdx = 0) {
                const chars = str.slice(0, 6 - startIdx).split('');
                chars.forEach((ch, offset) => {
                    this.digits[startIdx + offset] = ch;
                });
                const nextIdx = Math.min(5, startIdx + chars.length);
                this.focusBox(nextIdx);
                this.errorMessage = '';
                if (this.code().length === 6) {
                    this.submitPasscode();
                }
            },
            code() {
                return this.digits.join('');
            },
            async submitPasscode() {
                if (this.loading || this.welcomeMessage !== '') return;
                const passcode = this.code();
                if (!/^\d{6}$/.test(passcode)) {
                    this.errorMessage = 'Masukkan 6 digit angka passcode Anda.';
                    return;
                }

                this.loading = true;
                this.errorMessage = '';

                try {
                    const response = await fetch('{{ route('auth.passcode.verify') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').getAttribute('content'),
                        },
                        body: JSON.stringify({ passcode }),
                    });

                    const data = await response.json().catch(() => ({}));

                    if (response.ok && data.success) {
                        this.welcomeMessage = data.welcome_message || 'Selamat Datang';
                        this.redirectUrl = data.redirect_url || '{{ route('proposals.index') }}';
                        setTimeout(() => {
                            window.location.href = this.redirectUrl;
                        }, 850);
                        return;
                    }

                    if (response.status === 419) {
                        this.errorMessage = 'Halaman login telah kedaluwarsa. Memuat ulang halaman...';
                        setTimeout(() => window.location.reload(), 900);
                        return;
                    } else if (response.status === 429) {
                        this.errorMessage = 'Terlalu banyak percobaan passcode. Silakan tunggu 1 menit.';
                    } else {
                        this.errorMessage = data.message || 'Passcode tidak valid. Silakan coba lagi.';
                    }
                    this.digits = ['', '', '', '', '', ''];
                    this.$nextTick(() => this.focusBox(0));
                } catch (err) {
                    this.errorMessage = 'Terjadi gangguan koneksi. Silakan coba kembali.';
                } finally {
                    this.loading = false;
                }
            }
        }"
        class="w-full max-w-md"
    >
        <!-- Modal Card -->
        <div class="bg-white rounded-2xl shadow-2xl border border-emerald-100/80 overflow-hidden">
            <div class="bg-gradient-to-r from-emerald-800 to-emerald-700 px-6 py-6 text-center text-white">
                <div class="w-12 h-12 rounded-xl bg-white/15 border border-white/25 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-7 h-7 text-emerald-100" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                </div>
                <h1 class="text-xl font-bold tracking-tight">Formularium Obat RS</h1>
                <p class="text-xs text-emerald-100 mt-1">RS Aisyiyah Siti Fatimah Tulangan</p>
            </div>

            <div class="p-6 sm:p-8">
                <!-- Success Welcome Banner -->
                <div x-show="welcomeMessage !== ''" x-cloak class="text-center py-6 space-y-3">
                    <div class="w-14 h-14 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center mx-auto">
                        <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                    <p class="text-lg font-bold text-emerald-900" x-text="welcomeMessage"></p>
                    <p class="text-xs text-slate-500">Mengarahkan ke halaman Anda...</p>
                </div>

                <!-- Passcode Entry Form -->
                <form x-show="welcomeMessage === ''" @submit.prevent="submitPasscode" class="space-y-6">
                    @if (session('info'))
                        <div class="rounded-xl bg-sky-50 border border-sky-200 px-4 py-3 text-xs text-sky-900 font-medium leading-relaxed">
                            {{ session('info') }}
                        </div>
                    @endif

                    @if (session('error'))
                        <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-700 font-medium leading-relaxed">
                            {{ session('error') }}
                        </div>
                    @endif

                    <div class="text-center space-y-1">
                        <h2 class="text-base font-semibold text-slate-800">Masukkan Passcode 6 Digit</h2>
                        <p class="text-xs text-slate-500">
                            Gunakan passcode pribadi Dokter atau passcode Admin Farmasi untuk melanjutkan.
                        </p>
                    </div>

                    <div class="flex items-center justify-center gap-2 sm:gap-3" @paste="handlePaste($event)">
                        @for ($i = 0; $i < 6; $i++)
                            <input
                                type="password"
                                inputmode="numeric"
                                autocomplete="one-time-code"
                                maxlength="1"
                                x-ref="digit{{ $i }}"
                                x-model="digits[{{ $i }}]"
                                @input="handleInput({{ $i }}, $event)"
                                @keydown="handleKeydown({{ $i }}, $event)"
                                aria-label="Digit passcode ke-{{ $i + 1 }}"
                                :disabled="loading"
                                class="w-11 h-13 sm:w-12 sm:h-14 text-center text-xl font-bold font-mono rounded-xl border-2 border-slate-200 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-500/20 outline-none transition bg-slate-50 focus:bg-white text-slate-900 disabled:opacity-60"
                            />
                        @endfor
                    </div>

                    <div x-show="errorMessage !== ''" x-cloak class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-700 font-medium text-center" x-text="errorMessage"></div>

                    <button
                        type="submit"
                        :disabled="loading || code().length < 6"
                        class="w-full py-3 px-4 rounded-xl bg-emerald-700 hover:bg-emerald-800 disabled:bg-slate-300 disabled:cursor-not-allowed text-white font-semibold text-sm shadow-sm transition cursor-pointer flex items-center justify-center gap-2"
                    >
                        <span x-show="!loading">Masuk ke Sistem</span>
                        <span x-show="loading" x-cloak>Memverifikasi...</span>
                    </button>
                </form>
            </div>
        </div>

        <p class="text-center text-xs text-emerald-200/70 mt-4">
            &copy; {{ date('Y') }} Instalasi Farmasi — RS Aisyiyah Siti Fatimah Tulangan
        </p>
    </div>
</body>
</html>
