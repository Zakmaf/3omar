<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ config('app.supported_locales.'.app()->getLocale().'.dir', 'ltr') }}" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Adresse canonique sans paramètre (#378). Une page à état est en noindex : pas de canonique contradictoire. --}}
    @if (! ($url_a_etat ?? false) && $canonique = app(\App\Services\PagesPubliques::class)->canonique(request()->route()?->getName()))
    <link rel="canonical" href="{{ $canonique }}">
    @endif
    <meta name="description" content="@yield('meta_description', __('ui.meta_description'))">
    <meta property="og:title" content="@yield('title', __('ui.meta_title'))">
    <meta property="og:description" content="@yield('meta_description', __('ui.meta_social'))">
    <meta property="og:image" content="{{ asset('img/logo_banner_1200x630.png') }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="{{ config('app.supported_locales.'.app()->getLocale().'.og') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('img/app_icon_32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('img/app_icon_16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('img/app_icon_180.png') }}">
    <title>@yield('title', __('ui.meta_title'))</title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Outfit:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Readex+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap 5.3 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          integrity="sha384-XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+" crossorigin="anonymous">

    <style>
        :root {
            /* Primaires */
            --g-50: #F0F7F3; --g-100: #DCEBE3; --g-200: #B6D5C4; --g-300: #87B89F;
            --g-400: #4D9376; --g-500: #21704F; --g-600: #1A5B40; --g-700: #144632;
            --g-800: #0E3324; --g-900: #082017;
            --r-50: #FBEDED; --r-100: #F4CFD0; --r-300: #E07478; --r-500: #C1272D; --r-700: #8A1B20;

            /* Semantiques */
            --s-info: #1B5FD9; --s-cot: #6F42C1; --s-tax: #C1272D; --s-succ: #1B7A4A;
            --s-warn: #D97706; --s-neutral: #6C757D;
            --s-warn-ink: #B45309; /* --s-warn en texte : AA sur blanc et sur --s-warn-bg */
            --s-succ-bg: #F0F7F3; --s-warn-bg: #FFF7ED; --s-info-bg: #EEF4FE;
            --s-tax-bg: #FBEDED; --s-cot-bg: #F4EFFB;

            /* Surfaces */
            --ink: #1A2E26; --ink-2: #4A5C54; --ink-3: #7A8881;
            --cream: #FAF8F3; --paper: #FFFFFF;
            --hairline: rgba(26,46,38,0.10); --hairline-strong: rgba(26,46,38,0.18);

            /* Layout tokens */
            --radius: 0.75rem; --radius-sm: 0.5rem; --radius-lg: 1rem;
            --shadow-1: 0 1px 2px rgba(8,32,23,0.06), 0 1px 1px rgba(8,32,23,0.04);
            --shadow-2: 0 4px 16px rgba(8,32,23,0.08), 0 2px 4px rgba(8,32,23,0.04);

            /* Type */
            --f-display: "Outfit", system-ui, sans-serif;
            --f-body: "Plus Jakarta Sans", system-ui, sans-serif;
            --f-accent: "Readex Pro", system-ui, sans-serif;
            --f-mono: "JetBrains Mono", ui-monospace, monospace;

            /* Zellige pattern */
            --zellige-bg: url("data:image/svg+xml;utf8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 120 120'%3E%3Cdefs%3E%3Cg id='star'%3E%3Cpath d='M60 10 L66 38 L94 32 L74 52 L94 72 L66 66 L60 94 L54 66 L26 72 L46 52 L26 32 L54 38 Z' fill='none' stroke='%2321704F' stroke-width='1'/%3E%3C/g%3E%3C/defs%3E%3Cuse href='%23star'/%3E%3Cuse href='%23star' x='-60' y='-60'/%3E%3Cuse href='%23star' x='60' y='-60'/%3E%3Cuse href='%23star' x='-60' y='60'/%3E%3Cuse href='%23star' x='60' y='60'/%3E%3C/svg%3E");
        }

        [data-bs-theme="dark"] {
            --ink: #E8E6E1;
            --ink-2: #B8B5AE;
            --ink-3: #8A8780;
            --cream: #1A1D20;
            --paper: #212529;
            --hairline: rgba(255,255,255,0.10);
            --hairline-strong: rgba(255,255,255,0.18);
            --shadow-1: 0 1px 2px rgba(0,0,0,0.20), 0 1px 1px rgba(0,0,0,0.15);
            --shadow-2: 0 4px 16px rgba(0,0,0,0.30), 0 2px 4px rgba(0,0,0,0.15);

            /* Semantic colors: lightened for WCAG AA on dark surfaces */
            --s-info: #5B9BFF;
            --s-cot: #A87FE0;
            --s-tax: #EF6B6B;
            --s-succ: #4DBD8A;
            --s-warn: #E5A335;
            --s-warn-ink: var(--s-warn);
            --s-neutral: #9CA3AB;
            --s-succ-bg: #1A2E26;
            --s-warn-bg: #2E2416;
            --s-info-bg: #1A2540;
            --s-tax-bg: #2E1A1B;
            --s-cot-bg: #251A30;

            /* Red palette */
            --r-50: #3D1E1F;
            --r-300: #EF6B6B;
            --r-500: #EF6B6B;

            /* Green palette */
            --g-50: #1A2E26;
            --g-100: #1E3830;
            --g-200: #4D9376;
            --g-300: #6BB89F;
            --g-400: #7DCDB4;
            --g-500: #4DBD8A;
            --g-600: #6BB89F;
            --g-700: #87D4B5;

            --zellige-bg: url("data:image/svg+xml;utf8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 120 120'%3E%3Cdefs%3E%3Cg id='star'%3E%3Cpath d='M60 10 L66 38 L94 32 L74 52 L94 72 L66 66 L60 94 L54 66 L26 72 L46 52 L26 32 L54 38 Z' fill='none' stroke='%234D9376' stroke-width='1'/%3E%3C/g%3E%3C/defs%3E%3Cuse href='%23star'/%3E%3Cuse href='%23star' x='-60' y='-60'/%3E%3Cuse href='%23star' x='60' y='-60'/%3E%3Cuse href='%23star' x='-60' y='60'/%3E%3Cuse href='%23star' x='60' y='60'/%3E%3C/svg%3E");
        }
        [data-bs-theme="dark"] .navbar {
            background: var(--paper);
            border-bottom-color: var(--hairline);
        }
        /* Le logotype n'a pas de version inversée : icône et nom sur fond foncé (#98). */
        .brand-dark { display: none; align-items: center; gap: .5rem; height: 40px; }
        .brand-dark img { border-radius: .5rem; }
        .brand-dark span { font-family: var(--f-display); font-weight: 700; font-size: 1.6rem; letter-spacing: -.02em; color: #fff; }
        [data-bs-theme="dark"] .brand-light { display: none; }
        [data-bs-theme="dark"] .brand-dark { display: inline-flex; }
        [data-bs-theme="dark"] footer {
            background: #111315;
            color: #E8E6E1;
        }
        [data-bs-theme="dark"] footer .h6 {
            color: #E8E6E1;
        }
        [data-bs-theme="dark"] footer .footer-brand-text {
            color: #E8E6E1;
        }
        [data-bs-theme="dark"] .action-bar {
            background: rgba(33,37,41,0.94);
        }
        [data-bs-theme="dark"] .language-switcher {
            background: var(--paper);
            border-color: var(--hairline);
        }
        [data-bs-theme="dark"] .badge-legal {
            background: rgba(255,255,255,0.08);
            color: var(--g-300);
            border-color: rgba(255,255,255,0.12);
        }
        [data-bs-theme="dark"] h1,
        [data-bs-theme="dark"] h2,
        [data-bs-theme="dark"] h3,
        [data-bs-theme="dark"] h4,
        [data-bs-theme="dark"] h5,
        [data-bs-theme="dark"] h6 {
            color: var(--ink);
        }
        [data-bs-theme="dark"] .form-text {
            color: var(--ink-2);
        }
        /* Bootstrap garde ses lignes teintées claires en thème sombre : l'encre claire
           des tableaux y devient illisible. Fonds et encres suivent ici le thème. */
        [data-bs-theme="dark"] .table-light,
        [data-bs-theme="dark"] .table-danger,
        [data-bs-theme="dark"] .table-warning {
            --bs-table-color: var(--ink);
            --bs-table-border-color: var(--hairline-strong);
        }
        [data-bs-theme="dark"] .table-light { --bs-table-bg: #2B3035; }
        [data-bs-theme="dark"] .table-danger { --bs-table-bg: var(--s-tax-bg); }
        [data-bs-theme="dark"] .table-warning { --bs-table-bg: var(--s-warn-bg); }
        [data-bs-theme="dark"] .btn-check:checked + .btn {
            background: #21704F;
            color: #fff !important;
            border-color: #21704F;
        }
        [data-bs-theme="dark"] .language-switcher-link.active {
            color: #fff;
            background: #21704F;
        }

        body {
            font-family: var(--f-body);
            color: var(--ink);
            background: var(--cream);
            line-height: 1.6;
        }
        .skip-link {
            position: absolute;
            left: 1rem;
            top: -5rem;
            z-index: 2000;
            padding: .75rem 1rem;
            border-radius: var(--radius-sm);
            background: var(--paper);
            color: var(--g-700);
            box-shadow: var(--shadow-2);
        }
        .skip-link:focus { top: 1rem; }
        :focus-visible {
            outline: 3px solid var(--s-info);
            outline-offset: 3px;
        }
        button, .btn, .nav-link, summary {
            min-height: 44px;
        }
        summary {
            cursor: pointer;
        }
        .form-control, .form-select, .input-group-text {
            min-height: 44px;
        }
        .form-text {
            color: var(--ink-2);
        }
        .eyebrow {
            color: var(--g-600);
            font-family: var(--f-mono);
            font-size: .72rem;
            font-weight: 600;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .page-intro {
            max-width: 48rem;
        }
        .action-bar {
            background: rgba(250,248,243,.94);
            border: 1px solid var(--hairline);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-2);
            backdrop-filter: blur(12px);
        }
        [dir="rtl"] body {
            font-family: var(--f-accent);
        }
        [dir="rtl"] .ms-auto { margin-right: auto !important; margin-left: 0 !important; }
        [dir="rtl"] .me-1, [dir="rtl"] .me-2 { margin-left: .5rem !important; margin-right: 0 !important; }
        [dir="rtl"] .ms-1, [dir="rtl"] .ms-2 { margin-right: .5rem !important; margin-left: 0 !important; }
        [dir="rtl"] .text-end { text-align: left !important; }
        [dir="rtl"] .row-brut td:first-child,
        [dir="rtl"] .row-cotis td:first-child,
        [dir="rtl"] .row-impot td:first-child,
        [dir="rtl"] .row-indem td:first-child,
        [dir="rtl"] .row-retenue td:first-child,
        [dir="rtl"] .row-patron td:first-child,
        [dir="rtl"] .row-net td:first-child,
        [dir="rtl"] .row-employer td:first-child {
            border-left: 0;
            border-right: 3px solid var(--g-500);
        }

        h1, h2, h3, h4, h5, h6 {
            font-family: var(--f-display);
            color: var(--ink);
        }

        /* Navbar — fond clair, usage par défaut du logotype (charte §02) */
        .navbar {
            background: var(--paper);
            border-bottom: 1px solid var(--hairline);
            box-shadow: var(--shadow-1);
        }
        .navbar .nav-link {
            font-family: var(--f-body);
            font-weight: 500;
            color: var(--ink-2);
        }
        .navbar .nav-link:hover,
        .navbar .nav-link:focus-visible {
            color: var(--g-600);
        }
        .navbar .nav-link.active {
            color: var(--g-600);
        }
        .language-switcher {
            display: inline-flex;
            align-items: center;
            border: 1px solid var(--hairline);
            border-radius: var(--radius-sm);
            background: var(--paper);
            overflow: hidden;
        }
        .language-switcher-label {
            display: inline-flex;
            align-items: center;
            min-height: 38px;
            padding: 0 .65rem;
            color: var(--ink-3);
            border-inline-end: 1px solid var(--hairline);
        }
        .language-switcher-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2.75rem;
            min-height: 38px;
            padding: 0 .55rem;
            color: var(--ink-2);
            text-decoration: none;
            font-family: var(--f-mono);
            font-size: .76rem;
            font-weight: 500;
        }
        .language-switcher-link:hover,
        .language-switcher-link:focus-visible {
            color: var(--g-600);
            background: var(--g-50);
        }
        .language-switcher-link.active {
            color: var(--paper);
            background: var(--g-500);
            font-weight: 700;
        }

        /* Cards */
        .section-card {
            border: 1px solid var(--hairline);
            border-radius: var(--radius);
            box-shadow: var(--shadow-2);
            background: var(--paper);
        }
        .section-card .card-header {
            border-radius: var(--radius) var(--radius) 0 0 !important;
            background: var(--paper);
            border-bottom: 2px solid var(--hairline);
            font-family: var(--f-display);
            font-weight: 600;
        }

        /* Detail table */
        .detail-table th {
            font-family: var(--f-mono);
            font-size: 0.7rem;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--ink-2);
        }
        .detail-table td { vertical-align: middle; }

        /* Row colors */
        .row-brut   td:first-child { border-left: 3px solid var(--s-info); }
        .row-cotis  td:first-child { border-left: 3px solid var(--s-cot); }
        .row-impot  td:first-child { border-left: 3px solid var(--s-tax); }
        .row-indem  td:first-child { border-left: 3px solid var(--s-succ); }
        .row-retenue td:first-child { border-left: 3px solid var(--s-neutral); }
        .row-patron td:first-child { border-left: 3px solid var(--s-warn); }

        .row-net {
            background: var(--s-succ-bg);
            font-family: var(--f-display);
            font-weight: 700;
        }
        .row-net td:first-child { border-left: 3px solid var(--s-succ); }

        .row-employer {
            background: var(--s-warn-bg);
            font-family: var(--f-display);
            font-weight: 700;
        }
        .row-employer td:first-child { border-left: 3px solid var(--s-warn); }

        /* Legal badge */
        .badge-legal {
            background: var(--g-50);
            color: var(--g-700);
            border: 1px solid var(--g-200);
            font-family: var(--f-mono);
            font-size: 0.65rem;
            border-radius: 999px;
            padding: 2px 8px;
            font-weight: 400;
        }

        /* Alert semantic backgrounds */
        .alert-warning { background: var(--s-warn-bg); }
        .alert-danger  { background: var(--s-tax-bg); }
        .alert-info    { background: var(--s-info-bg); }

        /* Classes communes (#59) : une couleur se choisit par son rôle, jamais en ligne dans une vue.
           Comme les utilitaires de Bootstrap, elles priment sur les règles d'une page. */
        .text-tone-ink { color: var(--ink) !important; }
        .text-tone-muted { color: var(--ink-2) !important; }
        .text-tone-info { color: var(--s-info) !important; }
        .text-tone-succ { color: var(--s-succ) !important; }
        .text-tone-tax { color: var(--s-tax) !important; }
        .text-tone-warn { color: var(--s-warn) !important; }
        .text-tone-warn-ink { color: var(--s-warn-ink) !important; }
        .text-tone-cot { color: var(--s-cot) !important; }
        .text-tone-neutral { color: var(--s-neutral) !important; }
        .text-tone-brand { color: var(--g-500) !important; }
        .text-tone-link { color: var(--g-600) !important; }
        .text-tone-brand-ink { color: var(--g-700) !important; }
        .text-tone-danger { color: var(--r-500) !important; }
        .bg-tone-info { background: var(--s-info) !important; }
        .bg-tone-succ { background: var(--s-succ) !important; }
        .bg-tone-tax { background: var(--s-tax) !important; }
        .bg-tone-warn { background: var(--s-warn) !important; }
        .bg-tone-cot { background: var(--s-cot) !important; }
        .bg-soft-brand { background: var(--g-50) !important; }
        .bg-soft-info { background: var(--s-info-bg) !important; }
        .bg-soft-succ { background: var(--s-succ-bg) !important; }
        .bg-soft-tax { background: var(--s-tax-bg) !important; }
        .bg-soft-warn { background: var(--s-warn-bg) !important; }
        .bg-soft-cot { background: var(--s-cot-bg) !important; }
        .line-soft { border: 1px solid var(--hairline) !important; }
        .line-strong { border: 1px solid var(--hairline-strong) !important; }
        .line-brand { border: 1px solid var(--g-500) !important; }
        .line-brand-soft { border: 1px solid var(--g-200) !important; }
        .line-ink { border: 1px solid var(--ink-3) !important; }
        .font-code { font-family: var(--f-mono) !important; }
        .font-display { font-family: var(--f-display) !important; }

        /* Boutons : action principale, action secondaire de marque, action neutre. */
        .btn-brand { background: var(--g-500) !important; color: #fff !important; }
        .btn-brand-outline { border: 1px solid var(--g-500) !important; color: var(--g-500) !important; }
        .btn-line { border: 1px solid var(--hairline-strong) !important; }
        /* Le vert clair du thème sombre ne porte pas de texte blanc : le vert de marque reste fixe. */
        [data-bs-theme="dark"] .btn-brand { background: #21704F !important; }

        /* Footer */
        footer {
            background: var(--g-800);
            color: var(--cream);
            font-size: .85rem;
        }
        footer .footer-body-text {
            color: rgba(255,255,255,0.78);
        }
        footer a {
            color: rgba(255,255,255,0.78);
            text-decoration: none;
            transition: color .15s;
        }
        footer a:hover {
            color: #fff;
        }
        footer .footer-brand-text {
            color: var(--cream);
        }
        footer .h6 {
            color: var(--cream);
        }
        footer .footer-bottom {
            border-top: 1px solid rgba(255,255,255,0.12);
        }

        @media (max-width: 991.98px) {
            .navbar-brand .brand-light {
                max-width: clamp(100px, 40vw, 160px);
                height: auto;
            }
            .navbar-collapse.collapse.show,
            .navbar-collapse.collapsing {
                max-height: calc(100vh - 60px);
                max-height: calc(100dvh - 60px);
                overflow-y: auto;
            }
            .language-switcher {
                flex-wrap: wrap;
            }
        }
        @media (max-width: 576px) {
            .mobile-sticky {
                position: sticky;
                bottom: .75rem;
                z-index: 1020;
            }
            .mobile-sticky .btn {
                width: 100%;
            }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                scroll-behavior: auto !important;
                transition-duration: .01ms !important;
                animation-duration: .01ms !important;
            }
        }
        @media print {
            .navbar, footer, .skip-link, .no-print { display: none !important; }
            main { padding: 0 !important; }
            body { background: #fff; }
            .section-card, .card { box-shadow: none !important; border: 1px solid var(--hairline-strong) !important; }
        }
    </style>

    <script>
    (function() {
        // Un navigateur peut refuser le stockage : la page garde alors le thème du système.
        var s = null;
        try { s = localStorage.getItem('theme'); } catch (e) {}
        var t = s || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        document.documentElement.setAttribute('data-bs-theme', t);
    })();
    </script>

    @stack('head')
</head>
<body>
<a class="skip-link" href="#main-content">{{ __('ui.skip') }}</a>


<nav class="navbar navbar-expand-lg navbar-light" aria-label="{{ __('ui.nav.main') }}">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center" href="{{ route('home') }}">
            <img class="brand-light" src="{{ asset('img/logo_header_400x100.png') }}" alt="3omar" height="40" width="160">
            <span class="brand-dark" dir="ltr">
                <img src="{{ asset('img/app_icon_192.png') }}" alt="" width="36" height="36">
                <span>3omar</span>
            </span>
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#nav"
                aria-controls="nav" aria-expanded="false" aria-label="{{ __('ui.toggle_nav_aria') }}">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="nav">
            {{-- Cible de retour du changement de langue, propre à cette page (#295) :
                 explicite pour une page obtenue par POST, sinon la page GET courante.
                 Un seul bloc : un bloc précédé d'une directive en ligne serait
                 capturé depuis celle-ci par le compilateur Blade. --}}
            @php
                $currentLocale = app()->getLocale();
                $supportedLocales = config('app.supported_locales');
                $cibleLangue = isset($retour_langue) && is_string($retour_langue)
                    ? $retour_langue
                    : app(\App\Services\RetourNavigation::class)->pageCourante(request());
            @endphp
            <ul class="navbar-nav ms-auto gap-1 align-items-lg-center">
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('home') ? 'active fw-semibold' : '' }}"
                       @if(request()->routeIs('home')) aria-current="page" @endif
                       href="{{ route('home') }}">
                        <i class="bi bi-house me-1" aria-hidden="true"></i>{{ __('ui.nav.home') }}
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('calculator.*') ? 'active fw-semibold' : '' }}"
                       @if(request()->routeIs('calculator.*')) aria-current="page" @endif
                       href="{{ route('calculator.index') }}">
                        <i class="bi bi-calculator me-1" aria-hidden="true"></i>{{ __('ui.nav.calculator') }}
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('documentation') ? 'active fw-semibold' : '' }}"
                       @if(request()->routeIs('documentation')) aria-current="page" @endif
                       href="{{ route('documentation') }}">
                        <i class="bi bi-journal-text me-1" aria-hidden="true"></i>{{ __('ui.nav.documentation') }}
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('api.documentation') ? 'active fw-semibold' : '' }}"
                       @if(request()->routeIs('api.documentation')) aria-current="page" @endif
                       href="{{ route('api.documentation') }}">
                        <i class="bi bi-braces me-1" aria-hidden="true"></i>{{ __('ui.nav.api') }}
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('trust') ? 'active fw-semibold' : '' }}"
                       @if(request()->routeIs('trust')) aria-current="page" @endif
                       href="{{ route('trust') }}">
                        <i class="bi bi-shield-check me-1" aria-hidden="true"></i>{{ __('ui.trust.nav_label') }}
                    </a>
                </li>
                <li class="nav-item mt-2 mt-lg-0">
                    <div class="language-switcher" role="group" aria-label="{{ __('ui.nav.language') }}">
                        <span class="language-switcher-label" aria-hidden="true">
                            <i class="bi bi-translate" aria-hidden="true"></i>
                        </span>
                        @foreach($supportedLocales as $locale => $localeConfig)
                        <a class="language-switcher-link {{ $locale === $currentLocale ? 'active' : '' }}"
                           href="{{ route('locale.update', ['locale' => $locale, \App\Services\RetourNavigation::PARAMETRE => $cibleLangue]) }}"
                           lang="{{ $locale }}"
                           hreflang="{{ $locale }}"
                           title="{{ $localeConfig['label'] }}"
                           @if($locale === $currentLocale) aria-current="true" @endif>
                            {{-- Nom accessible = texte visible + nom complet (WCAG 2.5.3, #248) --}}
                            {{ $localeConfig['short'] }}<span class="visually-hidden"> {{ $localeConfig['label'] }}</span>
                        </a>
                        @endforeach
                    </div>
                </li>
                <li class="nav-item mt-2 mt-lg-0 ms-lg-1">
                    <button type="button" class="btn btn-sm border-0 p-2 text-tone-muted" id="themeToggle"
                            aria-label="{{ __('ui.theme_toggle_aria') }}" style="min-height:38px;min-width:38px">
                        <i class="bi bi-sun-fill" id="themeIcon" aria-hidden="true"></i>
                    </button>
                </li>
            </ul>
        </div>
    </div>
</nav>

<main class="py-4" id="main-content">
    @yield('content')
</main>

<footer class="pt-5 pb-4 mt-5">
    <div class="container">
        <div class="row g-4 mb-4">

            {{-- Colonne 1 : Identité --}}
            <div class="col-md-4">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <img src="{{ asset('img/app_icon_192.png') }}" alt="" width="36" height="36" style="border-radius:.5rem">
                    <span class="footer-brand-text font-display" style="font-weight:700;font-size:1.3rem">3omar</span>
                </div>
                <p class="footer-body-text small mb-2" style="font-family:var(--f-body)">
                    {{ __('ui.footer.tagline') }}
                </p>
                <p class="small mb-1 footer-brand-text">
                    <i class="bi bi-person-circle me-1" aria-hidden="true"></i>
                    <strong>Zakaria Maftah</strong>
                </p>
                <p class="small mb-0">
                    <i class="bi bi-envelope me-1" aria-hidden="true"></i>
                    <a href="mailto:support@3omar.ma">support@3omar.ma</a>
                </p>
            </div>

            {{-- Colonne 2 : Navigation --}}
            <div class="col-md-4">
                <h2 class="h6 fw-semibold mb-3 font-display">
                    <i class="bi bi-signpost-split me-1" aria-hidden="true"></i>{{ __('ui.footer.navigation') }}
                </h2>
                <ul class="list-unstyled small mb-0">
                    <li class="mb-2">
                        <a href="{{ route('calculator.index') }}">
                            <i class="bi bi-calculator me-1" aria-hidden="true"></i>{{ __('ui.footer.simulate') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="{{ route('documentation') }}">
                            <i class="bi bi-journal-text me-1" aria-hidden="true"></i>{{ __('ui.footer.rules') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="{{ route('api.documentation') }}">
                            <i class="bi bi-braces me-1" aria-hidden="true"></i>{{ __('ui.footer.api') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="https://github.com/Zakmaf/3omar" target="_blank" rel="noopener">
                            <i class="bi bi-github me-1" aria-hidden="true"></i>{{ __('ui.footer.source') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="https://github.com/Zakmaf/3omar/issues" target="_blank" rel="noopener">
                            <i class="bi bi-bug me-1" aria-hidden="true"></i>{{ __('ui.footer.report') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="{{ route('trust') }}">
                            <i class="bi bi-shield-check me-1" aria-hidden="true"></i>{{ __('ui.trust.nav_label') }}
                        </a>
                    </li>
                </ul>

                @inject('guideService', 'App\Services\GuideService')
                <h2 class="h6 fw-semibold mb-3 mt-4 font-display">
                    <i class="bi bi-book me-1" aria-hidden="true"></i>{{ __('ui.guides.common.footer_heading') }}
                </h2>
                <ul class="list-unstyled small mb-0">
                    @foreach ($guideService->links() as $link)
                    <li class="mb-2">
                        <a href="{{ route('guides.'.$link['slug']) }}">
                            <i class="bi {{ $link['icon'] }} me-1" aria-hidden="true"></i>{{ __('ui.guides.'.$link['key'].'.nav_label') }}
                        </a>
                    </li>
                    @endforeach
                </ul>
            </div>

            {{-- Colonne 3 : Disclaimer --}}
            <div class="col-md-4">
                <h2 class="h6 fw-semibold mb-3 font-display" style="color:#F59E0B">
                    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ __('ui.footer.warning') }}
                </h2>
                <p class="footer-body-text small mb-2">
                    {{ __('ui.footer.warning_text') }}
                    {{ __('ui.footer.consult') }}
                </p>
                <p class="footer-body-text small mb-0">
                    <i class="bi bi-shield-check me-1" style="color:var(--g-300)" aria-hidden="true"></i>
                    <strong>{{ __('ui.footer.privacy') }}</strong>
                    {{ __('ui.footer.privacy_detail') }}
                </p>
            </div>

        </div>

        <div class="footer-bottom pt-3 mt-3">
            <div class="d-flex flex-column flex-sm-row justify-content-center align-items-center gap-2 small footer-body-text text-center">
                <span>&copy; 3omar · {{ __('ui.footer.license') }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ __('ui.footer.version') }} {{ config('app.version') }}</span>
            </div>
        </div>
    </div>
</footer>

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

<script>
(function() {
    var toggle = document.getElementById('themeToggle');
    var icon = document.getElementById('themeIcon');

    // Choix du visiteur, gardé en mémoire si le navigateur refuse le stockage.
    var themeChoisi = null;
    try { themeChoisi = localStorage.getItem('theme'); } catch (e) {}

    function updateIcon() {
        var isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        icon.className = isDark ? 'bi bi-moon-fill' : 'bi bi-sun-fill';
        toggle.setAttribute('aria-pressed', isDark ? 'true' : 'false');
    }

    if (toggle) {
        toggle.addEventListener('click', function() {
            var current = document.documentElement.getAttribute('data-bs-theme');
            var next = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-bs-theme', next);
            themeChoisi = next;
            try { localStorage.setItem('theme', next); } catch (e) {}
            updateIcon();
        });
    }

    updateIcon();

    // Impression toujours en thème clair : les encres du thème sombre sont pâles et les
    // navigateurs n'impriment pas les fonds. Le thème affiché revient ensuite.
    var themeAvantImpression = null;
    window.addEventListener('beforeprint', function() {
        themeAvantImpression = document.documentElement.getAttribute('data-bs-theme');
        document.documentElement.setAttribute('data-bs-theme', 'light');
    });
    window.addEventListener('afterprint', function() {
        if (themeAvantImpression) document.documentElement.setAttribute('data-bs-theme', themeAvantImpression);
        themeAvantImpression = null;
    });

    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function(e) {
        if (!themeChoisi) {
            document.documentElement.setAttribute('data-bs-theme', e.matches ? 'dark' : 'light');
            updateIcon();
        }
    });
})();
</script>

@stack('scripts')
</body>
</html>
