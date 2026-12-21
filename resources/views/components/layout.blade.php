@props([
    'title' => 'Sistem Usulan Obat Formularium RS',
    'activeTab' => 'form',
])

@php
    $sessionService = app(\App\Services\FormularySessionService::class);
    $req = request();
    $isAdmin = $sessionService->isAdmin($req);
    $isDoctor = $sessionService->isDoctor($req);
    $doctorId = $sessionService->doctorId($req);
    $periodYear = $sessionService->periodYear($req);
    $canShowDoctorForm = $isDoctor
        && $sessionService->canDoctorEdit($req)
        && $doctorId !== null
        && $periodYear !== null
        && ! $sessionService->hasDoctorSubmittedInPeriod($doctorId, $periodYear);
    $managementRoute = \Illuminate\Support\Facades\Route::has('management.index')
        ? route('management.index')
        : null;
    $principleOffersRoute = \Illuminate\Support\Facades\Route::has('principle-offers.index')
        ? route('principle-offers.index')
        : null;
    $unappliedPrincipalOffersCount = ($isAdmin && $principleOffersRoute !== null)
        ? app(\App\Services\PrincipalPortalService::class)->countUnappliedOffers()
        : 0;
@endphp

<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — RS Aisyiyah Siti Fatimah Tulangan</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex flex-col min-h-full font-sans text-slate-800 antialiased bg-slate-50 selection:bg-emerald-600 selection:text-white">
    <!-- Hospital Header -->
    <header x-data="{ mobileMenuOpen: false }" class="bg-gradient-to-r from-emerald-800 to-emerald-700 text-white shadow-md">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between py-3 sm:py-4 gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-white/10 backdrop-blur-xs border border-white/25 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5 sm:w-6 sm:h-6 text-emerald-100" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M4 21V9a1 1 0 0 1 1-1h3V5a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v3h3a1 1 0 0 1 1 1v12" />
                            <path d="M2 21h20" />
                            <path d="M10 21v-4a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v4" />
                            <path d="M12 7v4m-2-2h4" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <h1 class="text-base sm:text-xl font-bold tracking-tight text-white leading-tight truncate">
                            Formularium Obat RS
                        </h1>
                        <p class="text-xs text-emerald-100/95 font-medium tracking-wide truncate mt-0.5">
                            RS Aisyiyah Siti Fatimah • Farmasi
                        </p>
                    </div>
                </div>

                <!-- Session Controls -->
                @if ($isAdmin || $isDoctor)
                    <!-- Desktop inline controls -->
                    <div class="hidden sm:flex items-center gap-2 shrink-0">
                        <span class="px-2.5 py-1 rounded-lg bg-white/15 border border-white/20 text-xs font-semibold text-emerald-50 truncate">
                            {{ $isAdmin ? 'Admin Farmasi' : ($sessionService->doctorName($req) ?? 'Dokter') }}
                        </span>
                        <form method="POST" action="{{ route('auth.logout') }}">
                            @csrf
                            <button
                                type="submit"
                                class="px-3 py-1.5 min-h-[36px] rounded-lg bg-rose-500/20 hover:bg-rose-500/30 border border-rose-300/30 text-xs font-semibold text-white transition cursor-pointer"
                            >
                                Keluar
                            </button>
                        </form>
                    </div>

                    <!-- Mobile hamburger button -->
                    <button
                        type="button"
                        @click="mobileMenuOpen = !mobileMenuOpen"
                        :aria-expanded="mobileMenuOpen.toString()"
                        aria-controls="mobile-header-menu"
                        aria-label="Menu akun"
                        class="sm:hidden w-10 h-10 rounded-xl bg-white/10 hover:bg-white/20 border border-white/25 flex items-center justify-center text-white transition cursor-pointer shrink-0"
                    >
                        <svg x-show="!mobileMenuOpen" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                            <path d="M4 7h16M4 12h16M4 17h16" />
                        </svg>
                        <svg x-show="mobileMenuOpen" x-cloak class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                            <path d="M6 6l12 12M18 6L6 18" />
                        </svg>
                    </button>
                @endif
            </div>

            <!-- Mobile dropdown menu -->
            @if ($isAdmin || $isDoctor)
                <div
                    id="mobile-header-menu"
                    x-show="mobileMenuOpen"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 -translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100"
                    x-transition:leave-start="opacity-100 translate-y-0"
                    x-transition:leave-end="opacity-0 -translate-y-1"
                    @click.outside="mobileMenuOpen = false"
                    class="sm:hidden pb-3 pt-2.5 border-t border-white/15 flex items-center justify-between gap-3"
                >
                    <div class="min-w-0">
                        <p class="text-[11px] text-emerald-100/80 font-medium">Masuk sebagai</p>
                        <p class="text-sm font-semibold text-white truncate">
                            {{ $isAdmin ? 'Admin Farmasi' : ($sessionService->doctorName($req) ?? 'Dokter') }}
                        </p>
                    </div>
                    <form method="POST" action="{{ route('auth.logout') }}" class="shrink-0">
                        @csrf
                        <button
                            type="submit"
                            class="px-3.5 py-2 min-h-[38px] rounded-xl bg-rose-500/25 hover:bg-rose-500/35 border border-rose-300/35 text-xs font-semibold text-white transition cursor-pointer"
                        >
                            Keluar
                        </button>
                    </form>
                </div>
            @endif
        </div>
    </header>

    @if ($isAdmin || $isDoctor)
        <!-- Primary Navigation Bar -->
        <nav aria-label="Navigasi Utama" class="bg-white/95 backdrop-blur-xs border-b border-slate-200 sticky top-0 z-30 shadow-2xs">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
                <div x-data="navScrollFade()" class="relative">
                    <div
                        x-show="canScrollLeft"
                        x-cloak
                        class="absolute inset-y-0 left-0 z-10 flex items-center bg-gradient-to-r from-white via-white/95 to-transparent pr-5 pointer-events-none"
                    >
                        <button
                            type="button"
                            @click="scrollByAmount(-160)"
                            aria-label="Geser navigasi ke kiri"
                            class="pointer-events-auto w-7 h-7 flex items-center justify-center text-slate-500 hover:text-emerald-700 cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                            </svg>
                        </button>
                    </div>

                    <div
                        x-ref="scroller"
                        @scroll.passive="update()"
                        class="flex items-center gap-1 sm:gap-2 overflow-x-auto -mb-px [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                    >
                    @if ($isDoctor && $canShowDoctorForm)
                        <a href="{{ route('proposals.create') }}"
                           @if ($activeTab === 'form') aria-current="page" @endif
                           class="inline-flex items-center gap-2 px-3 sm:px-4 py-3 text-sm border-b-2 transition-colors whitespace-nowrap shrink-0 {{ $activeTab === 'form' ? 'border-emerald-700 text-emerald-800 font-semibold' : 'border-transparent text-slate-600 font-medium hover:text-slate-900 hover:border-slate-300' }}">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                            <span>Formulir Usulan</span>
                        </a>
                    @endif

                    @if ($isDoctor || $isAdmin)
                        <a href="{{ route('proposals.index') }}"
                           @if ($activeTab === 'recap') aria-current="page" @endif
                           class="inline-flex items-center gap-2 px-3 sm:px-4 py-3 text-sm border-b-2 transition-colors whitespace-nowrap shrink-0 {{ $activeTab === 'recap' ? 'border-emerald-700 text-emerald-800 font-semibold' : 'border-transparent text-slate-600 font-medium hover:text-slate-900 hover:border-slate-300' }}">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>{{ $isDoctor ? 'Rekapitulasi Saya' : 'Rekapitulasi Usulan' }}</span>
                        </a>
                    @endif

                    @if ($isAdmin && $principleOffersRoute !== null)
                        <a href="{{ $principleOffersRoute }}"
                           @if ($activeTab === 'principle_offers') aria-current="page" @endif
                           class="inline-flex items-center gap-2 px-3 sm:px-4 py-3 text-sm border-b-2 transition-colors whitespace-nowrap shrink-0 {{ $activeTab === 'principle_offers' ? 'border-emerald-700 text-emerald-800 font-semibold' : 'border-transparent text-slate-600 font-medium hover:text-slate-900 hover:border-slate-300' }}">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>Penawaran Principle</span>
                            @if ($unappliedPrincipalOffersCount > 0)
                                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">{{ $unappliedPrincipalOffersCount }}</span>
                            @endif
                        </a>
                    @endif

                    @if ($isAdmin && $managementRoute !== null)
                        <a href="{{ $managementRoute }}"
                           @if ($activeTab === 'management') aria-current="page" @endif
                           class="inline-flex items-center gap-2 px-3 sm:px-4 py-3 text-sm border-b-2 transition-colors whitespace-nowrap shrink-0 {{ $activeTab === 'management' ? 'border-emerald-700 text-emerald-800 font-semibold' : 'border-transparent text-slate-600 font-medium hover:text-slate-900 hover:border-slate-300' }}">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span>Manajemen Formulir</span>
                        </a>
                    @endif
                    </div>

                    <div
                        x-show="canScrollRight"
                        x-cloak
                        class="absolute inset-y-0 right-0 z-10 flex items-center bg-gradient-to-l from-white via-white/95 to-transparent pl-5 pointer-events-none"
                    >
                        <button
                            type="button"
                            @click="scrollByAmount(160)"
                            aria-label="Geser navigasi ke kanan"
                            class="pointer-events-auto w-7 h-7 flex items-center justify-center text-slate-500 hover:text-emerald-700 cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>
        </nav>
    @endif

    <!-- Main Content Area -->
    <main class="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        {{ $slot }}
    </main>

    <!-- Footer -->
    <footer class="mt-auto border-t border-slate-200/80 bg-white py-4 text-center text-xs text-slate-500">
        <p>&copy; {{ date('Y') }} RS Aisyiyah Siti Fatimah Tulangan • Sistem Usulan Formularium Obat Terintegrasi</p>
    </footer>
</body>
</html>
