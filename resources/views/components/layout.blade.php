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
    <header class="bg-gradient-to-r from-emerald-800 to-emerald-700 text-white shadow-md">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col sm:flex-row items-center justify-between py-3.5 sm:py-4 gap-3">
                <div class="flex items-center space-x-3 text-center sm:text-left shrink-0">
                    <div class="w-10 h-10 rounded-xl bg-white/10 backdrop-blur-xs border border-white/20 flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6 text-emerald-200" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-lg sm:text-xl font-bold tracking-tight text-white leading-tight">
                            Formularium Obat RS
                        </h1>
                        <p class="text-xs text-emerald-100 font-medium tracking-wide">
                            RS Aisyiyah Siti Fatimah Tulangan • Farmasi
                        </p>
                    </div>
                </div>

                <!-- Session Controls -->
                @if ($isAdmin || $isDoctor)
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="px-2.5 py-1 rounded-lg bg-white/15 border border-white/20 text-xs font-semibold text-emerald-50">
                            {{ $isAdmin ? 'Admin Farmasi' : ($sessionService->doctorName($req) ?? 'Dokter') }}
                        </span>
                        <form method="POST" action="{{ route('auth.logout') }}">
                            @csrf
                            <button
                                type="submit"
                                class="px-3 py-1.5 rounded-lg bg-rose-500/20 hover:bg-rose-500/30 border border-rose-300/30 text-xs font-semibold text-white transition cursor-pointer"
                            >
                                Keluar
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        </div>
    </header>

    @if ($isAdmin || $isDoctor)
        <!-- Primary Navigation Bar -->
        <nav aria-label="Navigasi Utama" class="bg-white/95 backdrop-blur-xs border-b border-slate-200 sticky top-0 z-30 shadow-2xs">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex items-center gap-1 sm:gap-2 overflow-x-auto -mb-px">
                    @if ($isDoctor && $canShowDoctorForm)
                        <a href="{{ route('proposals.create') }}"
                           class="inline-flex items-center gap-2 px-3 sm:px-4 py-3 text-sm border-b-2 transition-colors whitespace-nowrap shrink-0 {{ $activeTab === 'form' ? 'border-emerald-700 text-emerald-800 font-semibold' : 'border-transparent text-slate-600 font-medium hover:text-slate-900 hover:border-slate-300' }}">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                            <span>Formulir Usulan</span>
                        </a>
                    @endif

                    @if ($isDoctor || $isAdmin)
                        <a href="{{ route('proposals.index') }}"
                           class="inline-flex items-center gap-2 px-3 sm:px-4 py-3 text-sm border-b-2 transition-colors whitespace-nowrap shrink-0 {{ $activeTab === 'recap' ? 'border-emerald-700 text-emerald-800 font-semibold' : 'border-transparent text-slate-600 font-medium hover:text-slate-900 hover:border-slate-300' }}">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>{{ $isDoctor ? 'Rekapitulasi Saya' : 'Rekapitulasi Usulan' }}</span>
                        </a>
                    @endif

                    @if ($isAdmin && $principleOffersRoute !== null)
                        <a href="{{ $principleOffersRoute }}"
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
                           class="inline-flex items-center gap-2 px-3 sm:px-4 py-3 text-sm border-b-2 transition-colors whitespace-nowrap shrink-0 {{ $activeTab === 'management' ? 'border-emerald-700 text-emerald-800 font-semibold' : 'border-transparent text-slate-600 font-medium hover:text-slate-900 hover:border-slate-300' }}">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span>Manajemen Formulir</span>
                        </a>
                    @endif
                </div>
            </div>
        </nav>
    @endif

    <!-- Main Content Area -->
    <main class="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">
        {{ $slot }}
    </main>

    <!-- Footer -->
    <footer class="mt-auto border-t border-slate-200/80 bg-white py-4 text-center text-xs text-slate-500">
        <p>&copy; {{ date('Y') }} RS Aisyiyah Siti Fatimah Tulangan • Sistem Usulan Formularium Obat Terintegrasi</p>
    </footer>
</body>
</html>
