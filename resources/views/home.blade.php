@extends('layouts.app')

@section('title', __('ui.meta_title'))

@push('head')
<style>
    .home { --employer-ink: #985006; }
    [data-bs-theme="dark"] .home { --employer-ink: var(--s-warn); }
    .home a:not(.btn) { color: var(--g-600); text-underline-offset: .2em; }
    .home .home-primary {
        --bs-btn-bg: #21704F;
        --bs-btn-color: white;
        --bs-btn-hover-bg: #1A5B40;
        --bs-btn-hover-color: white;
        --bs-btn-active-bg: #144632;
        --bs-btn-active-color: white;
    }
    .home a:focus-visible { outline: 3px solid var(--s-info); outline-offset: 3px; }
    .home-hero { display: grid; gap: 1rem; color: var(--ink-2); }
    @media (min-width: 992px) {
        .home-hero { grid-template-columns: 1.1fr 1fr; column-gap: 6%; }
        .home-pitch { align-self: end; }
        .preview { grid-column: 2; grid-row: 1 / 3; align-self: center; }
    }
    .home-signature { color: var(--g-600); font-weight: 600; }
    .home-hero h1 { font-size: clamp(2rem, 4.4vw, 3.75rem); line-height: 1.1; text-wrap: balance; }
    [dir="ltr"] .home-hero h1 { letter-spacing: -.035em; }
    [dir="rtl"] .home-hero :is(h1, h2) { font-family: var(--f-accent); line-height: 1.4; }
    .home-intro { max-width: 48ch; font-size: clamp(1rem, 1.4vw, 1.2rem); }
    .home-answer { font-size: 1.125rem; color: var(--ink); }
    .home-story { max-width: 48ch; }
    .home-story summary { min-height: 44px; padding-block: .625rem; color: var(--g-600); font-weight: 600; }
    .home-story summary:focus-visible { outline: 3px solid var(--s-info); outline-offset: 2px; }
    .home-story[open] p { padding-inline-start: 1rem; border-inline-start: 3px solid var(--g-200); }
    .home-privacy { max-width: 60ch; }
    .preview {
        border-top: 4px solid var(--g-500);
        padding: clamp(1rem, 2.3vw, 2rem);
        color: var(--ink);
    }
    .preview-header, .preview dl > div {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: .5rem;
    }
    .preview-header { flex-wrap: wrap; row-gap: .25rem; }
    .preview-meta { text-wrap: pretty; color: var(--ink-2); font-size: .875rem; }
    .preview dl > div { padding-block: .375rem; }
    .preview dt { font-weight: 500; }
    .preview dd { margin: 0; font-weight: 600; }
    .preview bdi { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .preview .preview-gross { color: var(--s-info); }
    .preview .preview-net {
        margin-block: .4rem;
        padding: .625rem .75rem;
        background: var(--g-50);
        color: var(--g-700);
        border-radius: var(--radius-sm);
    }
    .preview-net dd { font: 700 clamp(1.25rem, 2.1vw, 1.65rem) var(--f-display); }
    .preview .preview-employer { color: var(--employer-ink); }
    .preview .preview-employer dt, .preview .preview-net dt { font-weight: 700; }
    .preview-footer { border-top: 1px dashed var(--hairline-strong); }
    .preview-footer a { display: inline-flex; align-items: center; min-height: 44px; }
    .home .persona { border-top: 3px solid var(--accent); }
    .home :is(.persona a, .home-privacy a) { min-height: 44px; }
    .persona .btn {
        --bs-btn-color: var(--accent);
        --bs-btn-border-color: var(--accent);
        --bs-btn-hover-color: var(--ink);
        --bs-btn-hover-border-color: var(--ink);
        --bs-btn-hover-bg: var(--cream);
    }
    @media (max-width: 575.98px) {
        .home-hero, .preview dl { font-size: .9375rem; }
        .home .home-primary { width: 100%; font-size: 1.125rem; }
    }
</style>
@endpush

@section('content')
<div class="container home">
    <section class="home-hero py-lg-4 mb-5" aria-labelledby="hero-title">
        <div class="home-pitch">
            <p class="home-signature mb-2">{{ __('ui.home.title') }}</p>
            <h1 id="hero-title" class="fw-bold mb-3">{{ __('ui.home.question') }}</h1>
            @php
                $dirhams = fn ($value) => __('ui.home.dirhams', [
                    'amount' => number_format($value, floor($value) == $value ? 0 : 2, ',', "\u{00A0}"),
                ]);
            @endphp
            <p class="home-intro mb-2">{{ __('ui.home.intro', [
                'years' => $example['input']['nb_annees_anciennete'],
                'gross' => $dirhams($changes['salaire_brut_total']),
            ]) }}</p>
            <p class="home-answer fw-bold mb-0">{{ __('ui.home.answer', ['net' => $dirhams($changes['salaire_net'])]) }}</p>
            <details class="home-story mb-3">
                <summary>{{ __('ui.home.why') }}</summary>
                <p class="mb-0">{{ __('ui.home.breakdown', [
                    'social' => $dirhams($changes['total_sociales']),
                    'tax' => $dirhams($changes['ir_net']),
                    'before' => $dirhams($previousNet),
                    'after' => $dirhams($example['salaire_net']),
                ]) }}</p>
            </details>
            <div class="d-flex flex-wrap align-items-center gap-2 gap-sm-3">
                <a href="{{ route('calculator.index') }}" class="btn btn-lg px-4 fw-semibold home-primary">
                    <i class="bi bi-calculator me-2" aria-hidden="true"></i>{{ __('ui.home.simulate') }}
                </a>
                <span class="small mx-auto mx-sm-0">{{ __('ui.home.access') }}</span>
            </div>
        </div>
        <article class="section-card preview" aria-labelledby="preview-title">
            <div class="preview-header">
                <h2 class="h4 fw-bold mb-0" id="preview-title">{{ __('ui.home.payslip') }}</h2>
                <span class="small home-signature">{{ __('ui.home.example') }} · {{ __('ui.result.unit_mad_month_label') }}</span>
            </div>
            @php
                $amount = fn ($value) => number_format($value, 2, ',', ' ');
            @endphp
            <p class="preview-meta mt-2 mb-2">
                {{ __('ui.home.base') }} <bdi dir="ltr">{{ $amount($example['input']['salaire_base']) }} MAD</bdi>
                · {{ __('ui.home.seniority') }} <bdi dir="ltr">+{{ $amount($example['prime_anciennete']) }} MAD</bdi>
                <span class="d-inline-block">· {{ __('ui.home.dependants', ['count' => $example['nb_personnes']]) }}</span>
            </p>
            <dl class="mb-2">
                <div class="preview-gross">
                    <dt>{{ __('ui.result.gross_salary') }}</dt>
                    <dd><bdi dir="ltr">{{ $amount($example['salaire_brut_total']) }} MAD</bdi></dd>
                </div>
                <div>
                    <dt>{{ __('ui.result.employee_contributions') }}</dt>
                    <dd><bdi dir="ltr">−{{ $amount($example['total_sociales']) }} MAD</bdi></dd>
                </div>
                <div>
                    <dt>{{ __('ui.result.income_tax') }}</dt>
                    <dd><bdi dir="ltr">−{{ $amount($example['ir_net']) }} MAD</bdi></dd>
                </div>
                <div class="preview-net">
                    <dt>{{ __('ui.result.net_pay') }}</dt>
                    <dd><bdi dir="ltr">{{ $amount($example['salaire_net']) }} MAD</bdi></dd>
                </div>
                <div class="preview-employer">
                    <dt>{{ __('ui.result.total_employer_cost') }}</dt>
                    <dd><bdi dir="ltr">{{ $amount($example['cout_total_employeur']) }} MAD</bdi></dd>
                </div>
            </dl>
            <div class="preview-footer pt-2">
                <p class="preview-meta mb-0">{{ __('ui.trust.matrix_year_status.'.$example['reference_fiscale']['statut'], ['exercice' => $example['exercice']]) }}</p>
                <a href="{{ route('calculator.index', ['profil' => $profile]) }}" class="fw-semibold gap-2">
                    <i class="bi bi-pencil-square" aria-hidden="true"></i>{{ __('ui.home.try_example') }}
                </a>
            </div>
        </article>
        <p class="home-privacy small mb-0">
            {{ __('ui.home.privacy') }} {{ __('ui.footer.privacy_detail') }}
            <a class="d-block mt-1" href="{{ route('trust') }}">{{ __('ui.home.trust_link') }}</a>
        </p>
    </section>

    {{-- Personas --}}
    <section class="mt-4 mb-5" aria-labelledby="personas-title">
        <h2 id="personas-title" class="h3 fw-bold mb-4">{{ __('ui.home.personas_title') }}</h2>
        <div class="row g-4">
            @foreach (__('ui.home.personas') as $persona)
            <div class="col-sm-6 col-lg-3">
                <article class="persona section-card h-100 p-4 d-flex flex-column align-items-start" style="--accent:{{ $persona['color'] }}">
                    <div class="d-inline-flex align-items-center justify-content-center rounded-3 mb-3"
                         style="width:2.5rem;height:2.5rem;background:{{ $persona['bg'] }}">
                        <i class="bi {{ $persona['icon'] }}" style="color:var(--accent);font-size:1.2rem" aria-hidden="true"></i>
                    </div>
                    <div class="eyebrow mb-1" style="color:var(--accent)">{{ $persona['label'] }}</div>
                    <h3 class="h6 fw-bold mb-2">{{ $persona['title'] }}</h3>
                    <p class="small mb-3" style="color:var(--ink-2)">{{ $persona['text'] }}</p>
                    <a href="{{ route($persona['cta_route'], $persona['cta_route'] === 'calculator.index' ? ['public' => 'paie'] : []) }}" class="btn btn-sm fw-semibold mt-auto d-inline-flex align-items-center">
                        {{ $persona['cta'] }}
                    </a>
                </article>
            </div>
            @endforeach
        </div>
    </section>

    {{-- Coverage --}}
    <section class="section-card p-4 p-lg-5 mt-5 position-relative overflow-hidden" aria-labelledby="coverage-title">
        <div style="position:absolute;inset:0;background-image:var(--zellige-bg);background-size:220px;opacity:.04;pointer-events:none" aria-hidden="true"></div>
        <div class="position-relative">
            <h2 id="coverage-title" class="h3 fw-bold">{{ __('ui.home.coverage_title') }}</h2>
            <div class="row row-cols-1 row-cols-md-2 g-3 mt-2">
                @foreach (__('ui.home.coverage') as $item)
                <div class="col d-flex gap-2">
                    <i class="bi bi-check-circle-fill flex-shrink-0" style="color:var(--s-succ)" aria-hidden="true"></i>
                    <span>{{ $item }}</span>
                </div>
                @endforeach
            </div>
            <div class="d-flex flex-wrap gap-3 mt-4 pt-2 border-top" style="border-color:var(--hairline)!important">
                <a href="{{ route('documentation') }}" class="small">{{ __('ui.home.rules') }}</a>
                <a href="{{ route('trust') }}" class="small">
                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ __('ui.home.trust_link') }}
                </a>
            </div>
        </div>
    </section>

    {{-- Final CTA --}}
    <section class="text-center my-5 py-4" aria-labelledby="final-cta-title">
        <h2 id="final-cta-title" class="h3 fw-bold">{{ __('ui.home.ready') }}</h2>
        <p style="color:var(--ink-2)">{{ __('ui.home.free') }}</p>
        <a href="{{ route('calculator.index') }}" class="btn btn-lg px-4 home-primary fw-semibold">
            <i class="bi bi-calculator me-2" aria-hidden="true"></i>{{ __('ui.home.simulate') }}
        </a>
    </section>
</div>
@endsection
