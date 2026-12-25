@extends('layouts.app')

@section('title', __('ui.page_meta.calculator.title').' | 3omar')
@section('meta_description', __('ui.page_meta.calculator.description'))

@push('head')
@if ($url_a_etat ?? false)
{{-- L'URL porte une saisie ou un scénario (s, a ou b, payload non chiffré) : ni indexée ni suivie. --}}
<meta name="robots" content="noindex, nofollow">
@endif
<style>
    .simulator-flow {
        counter-reset: step;
    }
    .step-section {
        overflow: hidden;
        counter-increment: step;
    }
    .step-section > summary .step-label::before {
        content: counter(step) ". ";
    }
    .step-section > summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        padding: 1rem 1.25rem;
        cursor: pointer;
        list-style: none;
        border-bottom: 1px solid var(--hairline);
        font-family: var(--f-display);
        font-weight: 700;
    }
    .step-section > summary::-webkit-details-marker {
        display: none;
    }
    .step-section > summary::after {
        content: "+";
        color: var(--g-600);
        font-family: var(--f-mono);
        font-size: 1.15rem;
    }
    .step-section[open] > summary::after {
        content: "\2212";
    }
    .step-pill {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: .2rem .55rem;
        background: var(--g-50);
        color: var(--g-700);
        font-family: var(--f-mono);
        font-size: .68rem;
        font-weight: 700;
        white-space: nowrap;
    }
    .calculator-help, .quick-submit-panel, #payrollForm .form-text { color: var(--ink-2); }
    .calculator-help summary, .calculator-help a, .quick-submit-panel a {
        color: var(--g-600);
        font-weight: 600;
    }
    .calculator-help summary { padding-block: .625rem; }
    .calculator-help { border-block: 1px solid var(--hairline-strong); }
    .calculator-help .profile-card { border: 1px solid var(--g-200); }
    .calculator-help .profile-card[aria-current] {
        border-color: var(--g-500);
        background: var(--s-succ-bg);
    }
    .calculator-help .profile-card:hover { background: var(--g-50); }
    .calculator-help .profile-card span { overflow-wrap: anywhere; }
    .step-question { display: block; font-weight: 400; font-size: .85rem; color: var(--ink-2); }
    .calculator-public .form-check { padding-block: .5rem; }
    .calculator-public .form-check-input:checked { background-color: #21704F; border-color: #21704F; }
    .calculator-help dd { margin-inline-start: 0; }
    .calculator-modes { display: flex; }
    .calculator-modes .btn {
        display: flex;
        align-items: center;
        justify-content: center;
        flex: 1;
        padding: .625rem .5rem;
        border-color: var(--g-500);
        color: var(--g-600);
        background: var(--paper);
        font-weight: 600;
    }
    .calculator-modes .btn:first-of-type {
        border-start-end-radius: 0;
        border-end-end-radius: 0;
    }
    .calculator-modes .btn:last-of-type {
        border-start-start-radius: 0;
        border-end-start-radius: 0;
        margin-inline-start: -1px;
    }
    .calculator-modes .btn-check:checked + .btn {
        background: #21704F;
        color: white;
        border-color: #21704F;
    }
    .calculator-modes .btn-check:focus-visible + .btn,
    .quick-submit-panel .btn:focus-visible {
        outline: 3px solid var(--s-info);
        outline-offset: 3px;
    }
    .quick-submit-panel .btn {
        background: #21704F;
        color: white;
        padding: .75rem 1.25rem;
        font-weight: 700;
    }
    .quick-submit-panel .btn:hover { background: #1A5B40; }
    @media (max-width: 767.98px) {
        .quick-submit-panel .btn { width: 100%; }
        .calculator-modes .btn { font-size: .9375rem; }
        .step-section > summary { padding: .875rem; gap: .5rem; }
    }

    /* ---- Wizard sidebar (desktop) ---- */
    .wizard-sidebar {
        position: sticky;
        top: 80px;
        max-height: calc(100vh - 100px);
        overflow-y: auto;
        scrollbar-width: thin;
    }
    .wizard-sidebar::-webkit-scrollbar {
        width: 4px;
    }
    .wizard-sidebar::-webkit-scrollbar-thumb {
        background: var(--g-300);
        border-radius: 4px;
    }
    .wizard-mode-badge {
        display: flex;
        align-items: center;
        gap: .5rem;
        padding: .5rem .75rem;
        border-radius: 8px;
        background: var(--g-50);
        border: 1px solid var(--g-200);
        font-size: .8rem;
        font-weight: 600;
        color: var(--g-700);
    }
    .wizard-mode-badge i {
        font-size: 1rem;
        color: var(--g-500);
    }
    .wizard-step-list {
        list-style: none;
        padding: 0;
        margin: 0;
        counter-reset: wizard-step;
    }
    .wizard-step {
        counter-increment: wizard-step;
    }
    .wizard-step-btn {
        display: flex;
        align-items: flex-start;
        gap: .65rem;
        width: 100%;
        padding: .55rem .6rem;
        border: none;
        background: transparent;
        border-radius: 8px;
        cursor: pointer;
        text-align: start;
        transition: background .15s;
        font-family: var(--f-body);
    }
    .wizard-step-btn:hover {
        background: var(--g-50);
    }
    .wizard-step-number {
        flex-shrink: 0;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: .75rem;
        font-weight: 700;
        background: var(--g-100);
        color: var(--g-600);
        transition: background .2s, color .2s;
        font-family: var(--f-mono);
    }
    .wizard-step-number::before {
        content: counter(wizard-step);
    }
    .wizard-step.active .wizard-step-number {
        background: #21704F;
        color: #fff;
    }
    .wizard-step.completed .wizard-step-number {
        background: #1B7A4A;
        color: #fff;
    }
    .wizard-step.completed .wizard-step-number::before {
        content: "\2713";
    }
    .wizard-step-label {
        font-size: .8rem;
        font-weight: 600;
        color: var(--ink);
        line-height: 1.3;
    }
    .wizard-step-summary {
        font-size: .7rem;
        color: var(--g-500);
        line-height: 1.3;
        margin-top: .1rem;
        font-weight: 400;
    }
    .wizard-step.active .wizard-step-label {
        color: var(--g-600);
    }

    /* ---- Mobile progress bar ---- */
    .wizard-progress-mobile {
        display: flex;
        gap: .4rem;
        overflow-x: auto;
        padding: .5rem 0;
        scrollbar-width: thin;
    }
    .wizard-progress-pill {
        flex-shrink: 0;
        width: 44px;
        height: 44px;
        border-radius: 50%;
        border: 2px solid var(--g-200);
        background: transparent;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: .72rem;
        font-weight: 700;
        color: var(--g-500);
        cursor: pointer;
        transition: border-color .2s, background .2s, color .2s;
        font-family: var(--f-mono);
        padding: 0;
    }
    .wizard-progress-pill.active {
        border-color: #21704F;
        background: #21704F;
        color: #fff;
    }
    .wizard-progress-pill.completed {
        border-color: #1B7A4A;
        background: #1B7A4A;
        color: #fff;
    }

    /* ---- Responsive visibility ---- */
    .wizard-sidebar-wrap {
        display: none;
    }
    .wizard-mobile-wrap {
        display: block;
    }
    @media (min-width: 992px) {
        .wizard-sidebar-wrap {
            display: block;
        }
        .wizard-mobile-wrap {
            display: none;
        }
    }

    /* ---- RTL support ---- */
    [dir="rtl"] .wizard-step-btn {
        text-align: end;
    }
</style>
@endpush

@section('content')
<div class="container">
    @php
        $mode = old('mode', 'gross_to_net');
        $niveaux = \App\Services\ParcoursSaisie::NIVEAUX[$public];
        // Formulaire neuf : charges employeur inconnues, jamais nulles (#212). Un lien garde son sens.
        $inconnu = fn (string $champ) => session()->hasOldInput() ? (bool) old($champ.'_inconnu') : true;

        $wizardSteps = [
            ['key' => 'step1_title', 'icon' => 'bi-cash-coin', 'color' => 'var(--s-info)', 'required' => true],
            ['key' => 'step5_title', 'icon' => 'bi-people-fill', 'color' => 'var(--s-succ)'],
            ['key' => 'step2_title', 'icon' => 'bi-cash-stack', 'color' => 'var(--s-warn)'],
            ['key' => 'step3_title', 'icon' => 'bi-clock-history', 'color' => 'var(--s-info)'],
            ['key' => 'step7_title', 'icon' => 'bi-gift', 'color' => 'var(--s-succ)'],
            ['key' => 'step4_title', 'icon' => 'bi-piggy-bank', 'color' => 'var(--s-cot)'],
            ['key' => 'step6_title', 'icon' => 'bi-heart-pulse-fill', 'color' => 'var(--s-tax)'],
            ['key' => 'step10_title', 'icon' => 'bi-building', 'color' => 'var(--s-warn)'],
            ['key' => 'step9_title', 'icon' => 'bi-dash-circle', 'color' => 'var(--s-neutral)'],
        ];
    @endphp

    <header class="mb-3">
        <div class="eyebrow mb-2">{{ __('ui.calculator.eyebrow') }}</div>
        <h1 class="h2 fw-bold mb-2">{{ __('ui.calculator.title') }}</h1>
        <p class="page-intro mb-0" style="color:var(--ink-2)">{{ __('ui.calculator.submit_hint') }}</p>
    </header>

    @php
        // Champs reliés à leur erreur (#324, #442). L'id d'un champ est son nom, sauf exception.
        $idsParticuliers = ['jours_travailles' => 'joursTravailles', 'cimr_taux' => 'cimrTaux', 'cimr_taux_employeur' => 'cimrTauxEmployeur'];
        $champsRelies = [
            'salaire_base', 'net_cible', 'autres_primes', 'avantages_cnss', 'aides_sociales_deja_versees', 'rc_mode', 'retraite_complementaire_mensuel',
            'rc_part_employeur', 'amo_mode', 'amo_taux_salarie', 'amo_exoneration_partielle', 'mutuelle_salarie', 'mutuelle_patronale',
            'prevoyance_salarie', 'prevoyance_deductible', 'assurance_at_taux', 'assurance_rc_pro', ...array_keys(\App\Services\UniteCotisation::CHAMPS), 'retenues_exonerees_ir', 'retenues_imposees_ir', ...array_keys($idsParticuliers),
        ];
        $idChamp = function (string $champ) use ($idsParticuliers, $champsRelies): ?string {
            if (in_array($champ, $champsRelies, true)) {
                return $idsParticuliers[$champ] ?? $champ;
            }

            // Une ligne répétable garde sa clé d'envoi dans son id, si le formulaire l'a restituée.
            return preg_match('/^(heures_sup|indemnites)\.([0-9]+)\.(type|nb_heures|montant)$/D', $champ, $ligne)
                && is_array(old("{$ligne[1]}.{$ligne[2]}")) ? "{$ligne[1]}_{$ligne[2]}_{$ligne[3]}" : null;
        };

        // Attributs ARIA d'un champ : ses aides, puis son message s'il est en erreur.
        $ariaChamp = function (string $champ, string $aides = '') use ($errors, $idChamp): \Illuminate\Support\HtmlString {
            $enErreur = $errors->has($champ);
            $descriptions = trim($aides.($enErreur ? ' '.$idChamp($champ).'_erreur' : ''));

            return new \Illuminate\Support\HtmlString(trim(
                ($enErreur ? 'aria-invalid="true" ' : '').($descriptions !== '' ? 'aria-describedby="'.e($descriptions).'"' : ''),
            ));
        };
    @endphp

    @if ($errors->any())
    <div class="alert alert-danger border-0 shadow-sm mb-4" role="alert" tabindex="-1" id="formErrors">
        <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i><strong>{{ __('ui.calculator.errors') }}</strong>
        <ul class="mb-0 mt-1">
            @foreach ($errors->getMessages() as $champ => $messages)
                @foreach ($messages as $error)
                    <li>
                        @if ($cible = $idChamp($champ))
                            <a class="alert-link" href="#{{ $cible }}" data-champ-erreur="{{ $cible }}">{{ $error }}</a>
                        @else
                            {{ $error }}
                        @endif
                    </li>
                @endforeach
            @endforeach
        </ul>
    </div>
    @endif

    @if (session('calculator_notice'))
    <div class="alert alert-info border-0 shadow-sm mb-4" role="status">
        <i class="bi bi-info-circle-fill me-2" aria-hidden="true"></i>{{ __(session('calculator_notice')) }}
    </div>
    @endif

    @if ($share_payload_invalid)
    <div class="alert alert-warning border-0 shadow-sm mb-4" role="status">
        <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>{{ __('ui.calculator.share_restore_failed') }}
    </div>
    @endif

    @if ($simulation_restored)
    <div class="alert alert-success border-0 shadow-sm mb-4" role="status">
        <i class="bi bi-arrow-counterclockwise me-2" aria-hidden="true"></i>{{ __('ui.calculator.share_restored') }}
    </div>
    @endif

    @if ($simulation_recalculee)
    <div class="alert alert-warning border-0 shadow-sm mb-4" role="status" data-simulation-recalculee>
        <i class="bi bi-arrow-repeat me-2" aria-hidden="true"></i>{{ __('ui.calculator.share_recalculated', ['exercice' => $exercice_formulaire['exercice']]) }}
    </div>
    @endif

    @if ($profile_loaded)
    <div class="alert alert-success border-0 shadow-sm mb-4" role="status">
        <i class="bi bi-magic me-2" aria-hidden="true"></i>
        {{ __('ui.calculator.profile_loaded', ['profile' => __('ui.calculator.profiles.'.$profile_loaded.'.label')]) }}
        @if ($profile_loaded === 'cadre')
            {{ __('ui.calculator.salma_hint') }}
        @endif
    </div>
    @endif

    @if ($comparison_a)
    <div class="alert alert-info border-0 shadow-sm mb-4" role="status">
        <i class="bi bi-columns-gap me-2" aria-hidden="true"></i><strong>{{ __('ui.comparison.armed_title') }}</strong>
        <div class="small mt-1">{{ __('ui.comparison.armed_text') }}</div>
    </div>
    @endif

    <div class="calculator-help d-sm-flex flex-wrap column-gap-4 mb-3 no-print">
        <details>
            <summary>{{ __('ui.calculator.profiles_title') }}</summary>
            <p class="small mb-3" style="color:var(--ink-2)">{{ __('ui.calculator.profiles_intro') }}</p>
            <div class="row g-2">
                @foreach ($profiles as $slug => $profile)
                <div class="col-12 col-sm-6 col-lg-4">
                    <a href="{{ route('calculator.index', ['profil' => $slug]) }}"
                       class="d-flex align-items-start gap-2 p-3 h-100 rounded-3 text-decoration-none profile-card"
                       @if ($profile_loaded === $slug) aria-current="true" @endif>
                        <i class="bi {{ $profile['icon'] }} flex-shrink-0 mt-1" style="color:var(--g-500)" aria-hidden="true"></i>
                        <span>
                            <span class="d-block small fw-semibold" style="color:var(--ink)">{{ __('ui.calculator.profiles.'.$slug.'.label') }}</span>
                            <span class="d-block small" style="color:var(--ink-2)">{{ __('ui.calculator.profiles.'.$slug.'.text') }}</span>
                        </span>
                    </a>
                </div>
                @endforeach
            </div>
            <p class="small mb-3 mt-3">
                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ __('ui.calculator.profiles_note') }}
            </p>
        </details>
        <details id="aideBulletin">
            <summary>{{ __('ui.parcours.payslip_title') }}</summary>
            <p class="small mb-2">{{ __('ui.parcours.payslip_intro') }}</p>
            <dl class="mb-3">
                @foreach (__('ui.parcours.payslip_lines') as $ligne)
                <div class="py-2 border-top">
                    <dt class="small fw-semibold">{{ $ligne['line'] }}</dt>
                    <dd class="small mb-0">{{ $ligne['where'] }} <a class="d-inline-block py-1" href="#{{ $ligne['step'] }}" data-aller-rubrique>{{ __('ui.parcours.payslip_go') }}</a></dd>
                </div>
                @endforeach
            </dl>
        </details>
        <details>
            <summary>{{ __('ui.home.coverage_title') }}</summary>
            <p class="mb-2">{{ __('ui.calculator.coverage_items') }}</p>
            <h2 class="h6 fw-bold">{{ __('ui.calculator.journey_title') }}</h2>
            <p class="mb-2">{{ __('ui.calculator.step_skip') }}</p>
            <a class="d-inline-flex align-items-center py-2 mb-2" href="{{ route('trust') }}">{{ __('ui.home.trust_link') }}</a>
        </details>
    </div>

    <form method="POST" action="{{ route('calculator.calculer') }}" id="payrollForm">
        @csrf
        {{-- Cible de retour d'une erreur de validation, propre à ce formulaire (#295) --}}
        <input type="hidden" name="{{ \App\Services\RetourNavigation::PARAMETRE }}" value="{{ $retour_formulaire ?? route('calculator.index', [], false) }}">
        @if ($comparison_a)
        <input type="hidden" name="comparer_a" value="{{ $comparison_a }}">
        @endif

        <fieldset class="calculator-public d-flex flex-wrap align-items-center column-gap-3 mb-2">
            <legend class="float-none w-auto small fw-semibold mb-0">{{ __('ui.parcours.public_label') }}</legend>
            @foreach (array_keys(\App\Services\ParcoursSaisie::NIVEAUX) as $choix)
            <div class="form-check mb-0">
                <input class="form-check-input" type="radio" name="public" id="public_{{ $choix }}" value="{{ $choix }}" @checked($public === $choix)>
                <label class="form-check-label" for="public_{{ $choix }}">{{ __('ui.parcours.publics.'.$choix) }}</label>
            </div>
            @endforeach
        </fieldset>

        <div class="calculator-modes mb-2 mb-lg-3" role="group" aria-label="{{ __('ui.calculator.mode_label') }}">
            <input type="radio" class="btn-check" name="mode" id="modeGrossToNet" value="gross_to_net" autocomplete="off" {{ $mode === 'gross_to_net' ? 'checked' : '' }}>
            <label class="btn" for="modeGrossToNet">{{ __('ui.calculator.mode_gross_to_net') }}</label>
            <input type="radio" class="btn-check" name="mode" id="modeNetToGross" value="net_to_gross" autocomplete="off" {{ $mode === 'net_to_gross' ? 'checked' : '' }}>
            <label class="btn" for="modeNetToGross">{{ __('ui.calculator.mode_net_to_gross') }}</label>
        </div>

        {{-- Description commune des boutons de l'assistant pour une rubrique fermée et renseignée (#286) --}}
        <span id="wizardStepFilledDesc" hidden>{{ __('ui.calculator.wizard_step_filled') }}</span>

        {{-- Mobile progress bar --}}
        <div class="wizard-mobile-wrap mb-3">
            <nav aria-label="{{ __('ui.calculator.wizard_nav_aria') }}">
                <div class="wizard-progress-mobile" id="wizardMobileBar">
                    @foreach($wizardSteps as $i => $ws)
                    <button type="button"
                            class="wizard-progress-pill{{ $i === 0 ? ' active' : '' }}"
                            data-wizard-mobile="{{ $i }}"
                            data-rang="{{ $i + 1 }}"
                            data-titre="{{ __('ui.calculator.'.$ws['key']) }}"
                            aria-label="{{ $i + 1 }}. {{ __('ui.calculator.'.$ws['key']) }}">{{ $i + 1 }}</button>
                    @endforeach
                </div>
            </nav>
        </div>

        {{-- Two-column wizard layout --}}
        <div class="row g-4">
            {{-- Sidebar (desktop only) --}}
            <div class="col-lg-3 wizard-sidebar-wrap">
                <nav class="wizard-sidebar section-card p-3" aria-label="{{ __('ui.calculator.wizard_nav_aria') }}">
                    {{-- Mode badge --}}
                    <div class="wizard-mode-badge mb-3" id="wizardModeBadge">
                        <i class="bi bi-arrow-down-circle" aria-hidden="true"></i>
                        <span id="wizardModeLabel">{{ $mode === 'net_to_gross' ? __('ui.calculator.wizard_mode_net') : __('ui.calculator.wizard_mode_gross') }}</span>
                    </div>

                    {{-- Step list --}}
                    <ul class="wizard-step-list">
                        @foreach($wizardSteps as $i => $ws)
                        <li class="wizard-step{{ $i === 0 ? ' active' : '' }}" data-wizard-step="{{ $i }}">
                            <button type="button" class="wizard-step-btn" data-wizard-nav="{{ $i }}">
                                <span class="wizard-step-number" aria-hidden="true"></span>
                                <span>
                                    <span class="wizard-step-label">{{ __('ui.calculator.'.$ws['key']) }}</span>
                                    <div class="wizard-step-summary" data-wizard-summary="{{ $i }}"></div>
                                </span>
                            </button>
                        </li>
                        @endforeach
                    </ul>
                </nav>
            </div>

            {{-- Form column --}}
            <div class="col-lg-9">
                <div class="simulator-flow">

                {{-- 1. Remuneration de base --}}
                <details class="step-section section-card mb-3" id="step-remuneration" open data-step-section>
                    <summary>
                        <span class="step-label"><i class="bi bi-cash-coin me-2" style="color:var(--s-info)" aria-hidden="true"></i>{{ __('ui.calculator.step1_title') }}</span>
                        <span class="step-pill">{{ __('ui.calculator.step_required') }}</span>
                    </summary>
                    <div class="card-body px-4 py-3">

                        <div class="mb-3" id="netCibleGroup">
                            <label class="form-label fw-semibold" for="net_cible">{{ __('ui.calculator.net_target_label') }} <span style="color:var(--s-tax)">*</span></label>
                            <div class="input-group">
                                <input type="number" name="net_cible" id="net_cible"
                                       class="form-control @error('net_cible') is-invalid @enderror"
                                       value="{{ old('net_cible', 8000) }}"
                                       min="0.01" step="0.01" placeholder="Ex : 8 000" inputmode="decimal"
                                       {{ $ariaChamp('net_cible', 'netCibleHelp') }}>
                                <span class="input-group-text">{{ __('ui.result.unit_mad_month_label') }}</span>
                                <x-erreur-champ champ="net_cible" id="net_cible" />
                            </div>
                            <div class="form-text" id="netCibleHelp">{{ __('ui.calculator.net_target_help') }}</div>
                        </div>

                        <div class="mb-3" id="salaireBaseGroup">
                            <label class="form-label fw-semibold" for="salaire_base">{{ __('ui.calculator.base_salary_label') }} <span style="color:var(--s-tax)">*</span></label>
                            <div class="input-group">
                                <input type="number" name="salaire_base" id="salaire_base"
                                       class="form-control @error('salaire_base') is-invalid @enderror"
                                       value="{{ old('salaire_base', 5000) }}"
                                       min="0" step="0.01" placeholder="Ex : 8 500" inputmode="decimal"
                                       {{ $ariaChamp('salaire_base', 'salaireBaseHelp') }}>
                                <span class="input-group-text">{{ __('ui.result.unit_mad_month_label') }}</span>
                                <x-erreur-champ champ="salaire_base" id="salaire_base" />
                            </div>
                            <div class="form-text" id="salaireBaseHelp">{{ __('ui.calculator.base_salary_help', ['smig' => number_format(config('payroll.smig.mensuel'), 2, ',', "\u{00A0}")]) }}</div>
                        </div>

                        {{-- Exercice fiscal (#281, #349) : une seule année, fixe et visible,
                             jamais une liste. Exercice renvoyé non calculable ou retiré :
                             refus affiché, et l'exercice de la prochaine soumission annoncé
                             explicitement. Les barèmes 2028 à 2031 sont une trajectoire,
                             pas des choix de simulation. --}}
                        @php $ef = $exercice_formulaire; @endphp
                        <div class="mb-3" id="exerciceGroup" data-exercice-formulaire="{{ $ef['exercice'] }}" data-exercice-statut="{{ $ef['statut'] }}">
                            <input type="hidden" name="exercice" id="exercice" value="{{ $ef['exercice'] }}">
                            <p class="form-label fw-semibold mb-1" id="exerciceLabel">{{ __('ui.fiscal_year.label') }}</p>
                            <p class="mb-1" id="exerciceResume" aria-labelledby="exerciceLabel exerciceResume" aria-describedby="exerciceHelp{{ $ef['refuse'] !== null ? ' exerciceUnsupported' : '' }}">
                                <span class="fw-bold" style="direction:ltr;unicode-bidi:isolate;font-variant-numeric:tabular-nums">{{ $ef['exercice'] }}</span>
                                <span class="badge rounded-pill ms-1" style="border:1px solid var(--hairline-strong);color:var(--ink);background:transparent">{{ __('ui.fiscal_year.status_'.$ef['statut']) }}</span>
                            </p>
                            <div class="form-text" id="exerciceHelp">
                                {{ __('ui.fiscal_year.form_help', ['date' => \Illuminate\Support\Carbon::parse($ef['reference']['periode']['debut'])->format('d/m/Y')]) }}
                                <a href="{{ route('trust') }}#trajectoire-ir" data-trajectoire-lien style="color:var(--s-info)">{{ __('ui.trajectory.jump_link') }}</a>
                            </div>
                            @if ($ef['refuse'] !== null)
                            <div class="invalid-feedback d-block" id="exerciceUnsupported">
                                @error('exercice'){{ $message }}@else{{ __('ui.fiscal_year.unsupported', ['exercice' => $ef['refuse']]) }}@enderror
                                {{ __('ui.fiscal_year.unsupported_next', ['exercice' => $ef['exercice']]) }}
                            </div>
                            @endif
                        </div>

                        <details class="mb-2" id="categorieFraisPro" @if (old('type_frais_pro', 'commun') !== 'commun') open @endif>
                            <summary class="small fw-semibold py-2" style="color:var(--g-600)">{{ __('ui.parcours.category_summary') }}</summary>
                        <div class="mb-2">
                            <label class="form-label fw-semibold" for="type_frais_pro">{{ __('ui.calculator.category_label') }}</label>
                            <select name="type_frais_pro" id="type_frais_pro" class="form-select">
                                <option value="commun"      {{ old('type_frais_pro','commun') === 'commun'      ? 'selected' : '' }}>{{ __('ui.calculator.category_common') }}</option>
                                <option value="journaliste" {{ old('type_frais_pro','commun') === 'journaliste' ? 'selected' : '' }}>{{ __('ui.calculator.category_journalist') }}</option>
                                <option value="artiste"     {{ old('type_frais_pro','commun') === 'artiste'     ? 'selected' : '' }}>{{ __('ui.calculator.category_artist') }}</option>
                            </select>
                            {{-- Plafond mensuel lu dans le profil de l'exercice porté par le formulaire (#349). --}}
                            <div class="form-text">{{ __('ui.calculator.category_help', ['cap' => number_format($ef['plafond_fp'], 2, ',', "\u{00A0}")]) }} ({{ __('ui.fiscal_year.parameters_of', ['exercice' => $ef['exercice']]) }})</div>
                        </div>
                        </details>

                    </div>
                </details>

                {{-- 2. Charges de famille --}}
                <details class="step-section section-card mb-3" id="step-charges-famille" data-step-section {{ (old('nb_enfants') || old('conjoint_charge')) || $niveaux['step-charges-famille'] === 'direct' ? 'open' : '' }} @if (old('nb_enfants') || old('conjoint_charge')) data-remplie @endif>
                    <summary>
                        <span class="step-label"><i class="bi bi-people-fill me-2" style="color:var(--s-succ)" aria-hidden="true"></i>{{ __('ui.calculator.step5_title') }}<span class="step-question">{{ __('ui.parcours.questions.step-charges-famille') }}</span></span>
                        <span class="step-pill">{{ __('ui.calculator.step_optional') }}</span>
                    </summary>
                    <div class="card-body px-4 py-3">
                        @php
                            // Paramètres de l'exercice porté par le formulaire (#349), montants annuels du profil.
                            $maxPersonnesCharge = (int) floor($ef['charges']['plafond_annuel'] / $ef['charges']['par_personne_annuel']);
                            $maxEnfantsCharge = max(0, $maxPersonnesCharge);
                            $conjointChecked = (bool) old('conjoint_charge');
                            $selectedNbEnfants = min((int) old('nb_enfants', 0), $conjointChecked ? max(0, $maxEnfantsCharge - 1) : $maxEnfantsCharge);
                        @endphp
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold" for="nb_enfants">{{ __('ui.calculator.children_label') }}</label>
                                <select name="nb_enfants" id="nb_enfants" class="form-select" data-max-personnes="{{ $maxPersonnesCharge }}">
                                    @for($i = 0; $i <= $maxEnfantsCharge; $i++)
                                    <option value="{{ $i }}" {{ $selectedNbEnfants === $i ? 'selected' : '' }}>{{ $i === $maxEnfantsCharge ? $i.' '.__('ui.calculator.children_or_more') : $i }}</option>
                                    @endfor
                                </select>
                            </div>
                        </div>
                        <div class="mt-3 p-3 rounded-2" style="background:var(--g-50); border:1px solid var(--g-200)">
                            <div class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" name="conjoint_charge"
                                           id="conjointCharge" value="1" {{ $conjointChecked ? 'checked' : '' }}>
                                    <label class="form-check-label fw-semibold" for="conjointCharge">{{ __('ui.calculator.spouse_label') }}</label>
                                    <div class="form-text">{{ __('ui.calculator.spouse_help') }}</div>
                            </div>
                        </div>
                        <div class="form-text mt-2">{{ __('ui.calculator.family_help', ['amount' => number_format($ef['charges']['par_personne_annuel'], 0, ',', "\u{00A0}"), 'ceiling' => number_format($ef['charges']['plafond_annuel'], 0, ',', "\u{00A0}")]) }} ({{ __('ui.fiscal_year.parameters_of', ['exercice' => $ef['exercice']]) }})</div>
                    </div>
                </details>

                <div class="quick-submit-panel d-flex flex-column flex-md-row align-items-md-center gap-3 mb-4">
                    <button type="submit" class="btn flex-shrink-0">
                        <i class="bi bi-calculator me-2" aria-hidden="true"></i>{{ __('ui.calculator.submit') }}
                    </button>
                    <p class="small mb-0">
                        {{ __('ui.footer.privacy') }} {{ __('ui.footer.privacy_detail') }}
                        <a href="{{ route('trust') }}">{{ __('ui.home.trust_link') }}</a>
                    </p>
                </div>

                {{-- 2. Primes et anciennete --}}
                <details class="step-section section-card mb-3" id="step-primes" data-step-section {{ (old('nb_annees_anciennete') || old('prime_bilan') || old('prime_rendement') || old('autres_primes')) || $niveaux['step-primes'] === 'direct' ? 'open' : '' }} @if (old('nb_annees_anciennete') || old('prime_bilan') || old('prime_rendement') || old('autres_primes')) data-remplie @endif>
                    <summary>
                        <span class="step-label"><i class="bi bi-cash-stack me-2" style="color:var(--s-warn)" aria-hidden="true"></i>{{ __('ui.calculator.step2_title') }}<span class="step-question">{{ __('ui.parcours.questions.step-primes') }}</span></span>
                        <span class="step-pill">{{ __('ui.calculator.step_optional') }}</span>
                    </summary>
                    <div class="card-body px-4 py-3">

                        @php
                            $ancienneteTranches = config('payroll.anciennete.tranches');
                            $premiereTrancheAnciennete = $ancienneteTranches[0]['min_annees'] ?? 0;
                            $ancienneteOptions = collect([[
                                'annees' => 0,
                                'label' => __('ui.calculator.seniority_option_below', ['years' => $premiereTrancheAnciennete]),
                            ]])->merge(collect($ancienneteTranches)->map(function ($tranche) {
                                $taux = number_format($tranche['taux'] * 100, 0, ',', ' ');
                                $label = $tranche['max_annees'] === null
                                    ? __('ui.calculator.seniority_option_from', ['min' => $tranche['min_annees'], 'rate' => $taux])
                                    : __('ui.calculator.seniority_option_range', ['min' => $tranche['min_annees'], 'max' => $tranche['max_annees'], 'rate' => $taux]);

                                return [
                                    'annees' => $tranche['min_annees'],
                                    'label' => $label,
                                ];
                            }));
                            $ancienneteValue = (int) old('nb_annees_anciennete', 0);
                            $oldPrimesImposables = (float) old('autres_primes', 0) + (float) old('prime_bilan', 0) + (float) old('prime_rendement', 0);
                        @endphp

                        {{-- Anciennete --}}
                        <div class="p-3 rounded-2 mb-3" style="background:var(--s-warn-bg); border:1px solid rgba(217,119,6,0.2);">
                            <div class="fw-semibold small mb-2">
                                <i class="bi bi-hourglass-split me-1" style="color:var(--s-warn)" aria-hidden="true"></i>{{ __('ui.calculator.seniority_heading') }}
                            </div>
                            <div class="row g-2 align-items-end">
                                <div class="col-7">
                                    <label class="form-label small mb-1" for="nb_annees_anciennete">{{ __('ui.calculator.seniority_bracket') }}</label>
                                    <select name="nb_annees_anciennete" id="nb_annees_anciennete" class="form-select form-select-sm">
                                        @foreach($ancienneteOptions as $option)
                                        <option value="{{ $option['annees'] }}" {{ $ancienneteValue === $option['annees'] ? 'selected' : '' }}>{{ $option['label'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-5 text-end">
                                    <div class="small text-muted">{{ __('ui.calculator.seniority_rate') }}</div>
                                    <div class="fw-bold" id="anciennete_taux_label">-</div>
                                    <div class="small" id="anciennete_montant_label" style="color:var(--s-succ)"></div>
                                </div>
                            </div>
                            <div class="form-text mt-1">{{ __('ui.calculator.seniority_help') }}</div>
                        </div>

                        <input type="hidden" name="prime_bilan" value="0">
                        <input type="hidden" name="prime_rendement" value="0">

                        <div class="mb-1">
                            <label class="form-label fw-semibold small" for="autres_primes">{{ __('ui.calculator.taxable_bonuses_label') }} <span class="text-muted fw-normal">{{ __('ui.calculator.taxable_bonuses_sub') }}</span></label>
                            <div class="input-group">
                                <input type="number" name="autres_primes" id="autres_primes"
                                       class="form-control @error('autres_primes') is-invalid @enderror"
                                       {{ $ariaChamp('autres_primes') }}
                                       value="{{ $oldPrimesImposables }}"
                                       min="0" step="0.01" placeholder="0">
                                <span class="input-group-text">{{ __('ui.result.unit_mad_month_label') }}</span>
                                <x-erreur-champ champ="autres_primes" id="autres_primes" />
                            </div>
                            <div class="form-text">{{ __('ui.calculator.taxable_bonuses_help') }}</div>
                        </div>

                    </div>
                </details>

                {{-- 3. Heures supplementaires --}}
                <details class="step-section section-card mb-3" id="step-heures-sup" data-step-section {{ (old('heures_sup')) || $niveaux['step-heures-sup'] === 'direct' ? 'open' : '' }} @if (old('heures_sup')) data-remplie @endif>
                    <summary>
                        <span class="step-label"><i class="bi bi-clock-history me-2" style="color:var(--s-info)" aria-hidden="true"></i>{{ __('ui.calculator.step3_title') }}<span class="step-question">{{ __('ui.parcours.questions.step-heures-sup') }}</span></span>
                        <span class="step-pill">{{ __('ui.calculator.step_optional') }}</span>
                    </summary>
                    <div class="card-body px-4 py-3">
                        <div class="form-text mb-3">{{ __('ui.calculator.overtime_help', ['hours' => config('payroll.smig.heures_legales')]) }} {{ __('ui.overtime.public_holiday') }}</div>
                        <div id="hsContainer">
                            @if(old('heures_sup'))
                                @foreach(old('heures_sup') as $i => $hs)
                                <div class="hs-row row g-2 mb-3 align-items-end">
                                    <div class="col-12 col-md-7">
                                        <label class="form-label small mb-1" for="heures_sup_{{ $i }}_type">{{ __('ui.calculator.type_label') }}</label>
                                        <select name="heures_sup[{{ $i }}][type]" id="heures_sup_{{ $i }}_type"
                                                class="form-select form-select-sm @error("heures_sup.$i.type") is-invalid @enderror" {{ $ariaChamp("heures_sup.$i.type") }}>
                                            @foreach($hs_labels as $key => $label)
                                            <option value="{{ $key }}" {{ ($hs['type'] ?? '') === $key ? 'selected' : '' }}>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col col-md-4">
                                        @php
                                            $cleHeures = "heures_sup.$i.nb_heures";
                                            $idHeures = "heures_sup_{$i}_nb_heures";
                                        @endphp
                                        <label class="form-label small mb-1" for="{{ $idHeures }}">{{ __('ui.calculator.hours_label') }}</label>
                                        <input type="number" name="heures_sup[{{ $i }}][nb_heures]" id="{{ $idHeures }}"
                                               class="form-control form-control-sm @error($cleHeures) is-invalid @enderror"
                                               {{ $ariaChamp($cleHeures) }}
                                               value="{{ $hs['nb_heures'] ?? '' }}" min="0" step="0.5">
                                    </div>
                                    <div class="col-auto col-md-1">
                                        <button type="button" class="btn btn-sm btn-outline-danger remove-row" title="{{ __('ui.calculator.remove') }}" aria-label="{{ __('ui.calculator.remove_overtime_aria') }}">
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <x-erreur-champ champ="heures_sup.{{ $i }}.type" id="heures_sup_{{ $i }}_type" ligne />
                                    <x-erreur-champ :champ="$cleHeures" :id="$idHeures" ligne />
                                </div>
                                @endforeach
                            @endif
                        </div>
                        <p class="text-muted small mb-2" id="hsPlaceholder" {{ old('heures_sup') ? 'style=display:none' : '' }}>
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ __('ui.calculator.overtime_placeholder') }}
                        </p>
                        {{-- Seul bouton d'ajout, sous la liste : il suit le message vide et une nouvelle ligne apparaît juste au-dessus (#57). --}}
                        <button type="button" class="btn btn-sm" id="addHS" style="border:1px solid var(--s-info);color:var(--s-info)">
                            <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>{{ __('ui.calculator.add_overtime') }}
                        </button>
                    </div>
                </details>

                {{-- 4. Indemnites traitees comme exonerees --}}
                <details class="step-section section-card mb-3" id="step-indemnites" data-step-section {{ (old('indemnites') || old('avantages_cnss')) || $niveaux['step-indemnites'] === 'direct' ? 'open' : '' }} @if (old('indemnites') || old('avantages_cnss')) data-remplie @endif>
                    <summary>
                        <span class="step-label"><i class="bi bi-gift me-2" style="color:var(--s-succ)" aria-hidden="true"></i>{{ __('ui.calculator.step7_title') }}<span class="step-question">{{ __('ui.parcours.questions.step-indemnites') }}</span></span>
                        <span class="step-pill">{{ __('ui.calculator.step_optional') }}</span>
                    </summary>
                    <div class="card-body px-4 py-3">
                        <div class="form-text mb-3">{{ __('ui.calculator.allowance_help') }}</div>
                        <div class="row g-2 mb-3 align-items-end">
                            <div class="col-7">
                                <label class="form-label small mb-1 fw-semibold" for="joursTravailles">{{ __('ui.calculator.working_days_label') }}</label>
                                <input type="number" name="jours_travailles" id="joursTravailles"
                                       class="form-control form-control-sm @error('jours_travailles') is-invalid @enderror"
                                       {{ $ariaChamp('jours_travailles') }}
                                       value="{{ old('jours_travailles', config('payroll.jours_travailles_defaut')) }}"
                                       min="1" max="31" step="1">
                            </div>
                            <div class="col-5">
                                <div class="form-text mb-1">{{ __('ui.calculator.working_days_help') }}</div>
                            </div>
                            <x-erreur-champ champ="jours_travailles" id="joursTravailles" ligne />
                        </div>
                        <div id="indemniteContainer">
                            @if(old('indemnites'))
                                @foreach(old('indemnites') as $i => $ind)
                                <div class="ind-row row g-2 mb-3 align-items-end">
                                    <div class="col-12 col-md-7">
                                        <label class="form-label small mb-1" for="indemnites_{{ $i }}_type">{{ __('ui.calculator.allowance_type_label') }}</label>
                                        <select name="indemnites[{{ $i }}][type]" id="indemnites_{{ $i }}_type"
                                                class="form-select form-select-sm ind-type-select @error("indemnites.$i.type") is-invalid @enderror"
                                                {{ $ariaChamp("indemnites.$i.type", "indemnites_{$i}_plafond") }}>
                                            @foreach($indemnites_config as $key => $cfg)
                                            <option value="{{ $key }}" {{ ($ind['type'] ?? '') === $key ? 'selected' : '' }}>
                                                {{ $cfg['label'] }}
                                            </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col col-md-4">
                                        <label class="form-label small mb-1" for="indemnites_{{ $i }}_montant">{{ __('ui.calculator.allowance_amount_label') }}</label>
                                        <div class="input-group input-group-sm">
                                            <input type="number" name="indemnites[{{ $i }}][montant]" id="indemnites_{{ $i }}_montant"
                                                   class="form-control form-control-sm @error("indemnites.$i.montant") is-invalid @enderror"
                                                   {{ $ariaChamp("indemnites.$i.montant", "indemnites_{$i}_plafond") }}
                                                   value="{{ $ind['montant'] ?? '' }}" min="0" step="0.01">
                                            <span class="input-group-text">{{ __('ui.result.unit_mad_month_label') }}</span>
                                        </div>
                                    </div>
                                    <div class="col-auto col-md-1">
                                        <button type="button" class="btn btn-sm btn-outline-danger remove-row" aria-label="{{ __('ui.calculator.remove_allowance_aria') }}">
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <x-erreur-champ champ="indemnites.{{ $i }}.type" id="indemnites_{{ $i }}_type" ligne />
                                    <x-erreur-champ champ="indemnites.{{ $i }}.montant" id="indemnites_{{ $i }}_montant" ligne />
                                    {{-- Sous les champs alignés en bas : l'aide ne les décale plus (#57). --}}
                                    <div class="col-12">
                                        <div class="ind-alerte small fw-semibold result-warn-ink" role="status"></div>
                                        <div class="form-text mt-0 ind-plafond-hint" id="indemnites_{{ $i }}_plafond">{{ $indemnites_config[$ind['type'] ?? '']['aide'] ?? '' }}</div>
                                    </div>
                                </div>
                                @endforeach
                            @endif
                        </div>
                        <p class="text-muted small mb-2" id="indemnitePlaceholder" {{ old('indemnites') ? 'style=display:none' : '' }}>
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ __('ui.calculator.allowance_placeholder') }}
                        </p>
                        <button type="button" class="btn btn-sm" id="addIndemnite" style="border:1px solid var(--s-succ);color:var(--s-succ)">
                            <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>{{ __('ui.calculator.add_allowance') }}
                        </button>

                        {{-- Cumul annuel des aides ponctuelles (#54) : affiché avec une ligne « aide sociale ». --}}
                        <div class="mt-3" id="aides_sociales_wrap">
                            <label class="form-label fw-semibold small" for="aides_sociales_deja_versees">{{ __('ui.allowances.aid_label') }}</label>
                            <div class="input-group input-group-sm">
                                <input type="number" name="aides_sociales_deja_versees" id="aides_sociales_deja_versees"
                                       class="form-control @error('aides_sociales_deja_versees') is-invalid @enderror"
                                       {{ $ariaChamp('aides_sociales_deja_versees', 'aides_sociales_help') }}
                                       value="{{ old('aides_sociales_deja_versees', 0) }}" min="0" step="0.01" placeholder="0">
                                <span class="input-group-text">MAD</span>
                                <x-erreur-champ champ="aides_sociales_deja_versees" id="aides_sociales_deja_versees" />
                            </div>
                            <div class="form-text" id="aides_sociales_help">{{ __('ui.allowances.aid_help') }}</div>
                        </div>

                        <hr class="my-3">

                        <div id="step-avantages-cnss">
                        <div class="mb-1">
                            <label class="form-label fw-semibold small" for="avantages_cnss">{{ __('ui.calculator.cnss_exempt_label') }}</label>
                            <div class="input-group">
                                <input type="number" name="avantages_cnss" id="avantages_cnss"
                                       class="form-control @error('avantages_cnss') is-invalid @enderror"
                                       {{ $ariaChamp('avantages_cnss', 'avantages_cnss_help') }}
                                       value="{{ old('avantages_cnss', 0) }}"
                                       min="0" step="0.01" placeholder="0">
                                <span class="input-group-text">{{ __('ui.result.unit_mad_month_label') }}</span>
                                <x-erreur-champ champ="avantages_cnss" id="avantages_cnss" />
                            </div>
                            <div class="form-text" id="avantages_cnss_help">{{ __('ui.calculator.cnss_exempt_help') }} {{ __('ui.calculator.cnss_exempt_consolidated_help') }}</div>
                        </div>
                        </div>
                    </div>
                </details>

                {{-- 6. CIMR & epargne retraite --}}
                <details class="step-section section-card mb-3" id="step-cimr" data-step-section {{ (old('cimr_taux') || old('retraite_complementaire_mensuel')) || $niveaux['step-cimr'] === 'direct' ? 'open' : '' }} @if (old('cimr_taux') || old('retraite_complementaire_mensuel')) data-remplie @endif>
                    <summary>
                        <span class="step-label"><i class="bi bi-piggy-bank me-2" style="color:var(--s-cot)" aria-hidden="true"></i>{{ __('ui.calculator.step4_title') }}<span class="step-question">{{ __('ui.parcours.questions.step-cimr') }}</span></span>
                        <span class="step-pill">{{ __('ui.calculator.step_optional') }}</span>
                    </summary>
                    <div class="card-body px-4 py-3">

                        {{-- #350 : ce qui est couvert et ce qui ne l'est pas. --}}
                        <p class="form-text mt-0 mb-3" role="note" data-limite-retraite>{{ __('ui.fiscal_year.retirement_limit') }}</p>

                        <div class="fw-semibold small mb-2">
                            <i class="bi bi-bank me-1" style="color:var(--s-cot)" aria-hidden="true"></i>{{ __('ui.calculator.cimr_section_heading') }}
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold small" for="cimrTaux">{{ __('ui.calculator.cimr_employee_rate') }}</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" name="cimr_taux" id="cimrTaux"
                                           class="form-control @error('cimr_taux') is-invalid @enderror"
                                           {{ $ariaChamp('cimr_taux') }}
                                           value="{{ old('cimr_taux', 0) }}"
                                           min="0" max="50" step="0.5" placeholder="0" inputmode="decimal">
                                    <span class="input-group-text">%</span>
                                    <x-erreur-champ champ="cimr_taux" id="cimrTaux" />
                                </div>
                                <div class="form-text">{{ __('ui.calculator.cimr_employee_help') }}</div>
                            </div>
                        </div>

                        <hr class="my-3">

                        <div class="fw-semibold small mb-1">
                            <i class="bi bi-shield-check me-1" style="color:var(--s-info)" aria-hidden="true"></i>{{ __('ui.calculator.rc_section_heading') }}
                        </div>
                        @php
                            // Une ancienne saisie avec cotisation ne précise pas qui la verse.
                            $rcLegacy = old('rc_mode') === null && is_numeric(old('retraite_complementaire_mensuel'))
                                && old('retraite_complementaire_mensuel') > 0;
                            $rcMode = old('rc_mode') ?? ($rcLegacy ? null : 'paie');
                        @endphp
                        <div class="mb-3">
                            <label for="rc_mode" class="form-label fw-semibold small">{{ __('ui.calculator.rc_mode_label') }}</label>
                            <select id="rc_mode" name="rc_mode" class="form-select @error('rc_mode') is-invalid @enderror"
                                    {{ $ariaChamp('rc_mode', 'rc_help') }}>
                                @if($rcLegacy)
                                    <option value="" selected>{{ __('ui.calculator.rc_legacy') }}</option>
                                @endif
                                @foreach(['paie', 'paie_sans_deduction', 'hors_paie'] as $modeRc)
                                    <option value="{{ $modeRc }}" @selected($rcMode === $modeRc)>{{ __('ui.calculator.rc_'.$modeRc) }}</option>
                                @endforeach
                            </select>
                            <x-erreur-champ champ="rc_mode" id="rc_mode" />
                            <div class="form-text" id="rc_help">{{ __('ui.calculator.rc_section_help') }}</div>
                        </div>

                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold small" for="retraite_complementaire_mensuel">
                                    {{ __('ui.calculator.rc_employee_label') }} <span class="text-muted fw-normal">{{ __('ui.calculator.monthly') }}</span>
                                </label>
                                <div class="input-group input-group-sm">
                                    <input type="number" name="retraite_complementaire_mensuel" id="retraite_complementaire_mensuel"
                                           class="form-control @error('retraite_complementaire_mensuel') is-invalid @enderror"
                                           {{ $ariaChamp('retraite_complementaire_mensuel') }}
                                           value="{{ old('retraite_complementaire_mensuel', 0) }}"
                                           min="0" step="0.01" placeholder="0">
                                    <span class="input-group-text">{{ __('ui.result.unit_mad_month_label') }}</span>
                                    <x-erreur-champ champ="retraite_complementaire_mensuel" id="retraite_complementaire_mensuel" />
                                </div>
                                <div class="form-text">{{ __('ui.calculator.rc_employee_help') }}</div>
                            </div>
                        </div>

                    </div>
                </details>

                {{-- 7. AMO, santé et prévoyance. Après erreur, conserver la saisie brute sans la convertir. --}}
                @php
                    // Un bulletin donne la mutuelle en taux : unité proposée sur un formulaire
                    // vierge. Une ancienne saisie sans unité garde celle du moteur (#210).
                    $uniteSaisie = function (string $champUnite): string {
                        $regle = \App\Services\UniteCotisation::CHAMPS[$champUnite];
                        $vierge = (float) (is_numeric(old($regle['valeur'])) ? old($regle['valeur']) : 0) === 0.0;
                        $unite = old($champUnite) ?? ($vierge && $champUnite === 'mutuelle_salarie_unite' ? 'pct' : $regle['defaut']);

                        return $unite === 'pct' ? 'pct' : 'mad';
                    };
                    $employeurRenseigne = collect(['cimr_taux_employeur', 'rc_part_employeur', 'mutuelle_patronale', 'assurance_at_taux', 'assurance_rc_pro'])
                        ->contains(fn (string $champ) => (float) old($champ) > 0);
                    $amoMode = old('amo_mode') ?? \App\Services\ModeAmo::depuisSaisie(old())->value;
                    $amoPct = fn ($taux) => number_format($taux * 100, 2, in_array(app()->getLocale(), ['en', 'ar'], true) ? '.' : ',', '');
                @endphp
                <details class="step-section section-card mb-3" id="step-mutuelle" data-step-section {{ ($amoMode !== 'standard' || old('mutuelle_salarie') || old('prevoyance_salarie')) || $niveaux['step-mutuelle'] === 'direct' ? 'open' : '' }} @if ($amoMode !== 'standard' || old('mutuelle_salarie') || old('prevoyance_salarie')) data-remplie @endif>
                    <summary>
                        <span class="step-label"><i class="bi bi-heart-pulse-fill me-2" style="color:var(--s-tax)" aria-hidden="true"></i>{{ __('ui.calculator.step6_title') }}<span class="step-question">{{ __('ui.parcours.questions.step-mutuelle') }}</span></span>
                        <span class="step-pill">{{ __('ui.calculator.step_optional') }}</span>
                    </summary>
                    <div class="card-body px-4 py-3">

                        <div class="mb-3" data-amo-choice>
                            <label for="amo_mode" class="form-label fw-semibold small">{{ __('ui.calculator.amo_mode_label') }}</label>
                            <select name="amo_mode" id="amo_mode" class="form-select @error('amo_mode') is-invalid @enderror"
                                    {{ $ariaChamp('amo_mode', 'amo_rates amo_help') }}>
                                @foreach(\App\Services\ModeAmo::cases() as $choix)
                                    <option value="{{ $choix->value }}" @selected($amoMode === $choix->value)>{{ __('ui.calculator.amo_'.$choix->value) }}</option>
                                @endforeach
                            </select>
                            <x-erreur-champ champ="amo_mode" id="amo_mode" />
                            <div class="form-text" id="amo_rates">{{ __('ui.calculator.amo_override_help', [
                                'rate' => $amoPct(config('payroll.amo.taux')),
                                'employer' => $amoPct(config('payroll.amo.taux_patronal')),
                            ]) }}</div>
                            <div class="form-text" id="amo_help">{{ __('ui.calculator.amo_override_warning') }}</div>
                            <div id="amo_taux_salarie_wrap" class="mt-2">
                                <label class="form-label fw-semibold small" for="amo_taux_salarie">{{ __('ui.calculator.amo_override_rate_label') }}</label>
                                <div class="input-group input-group-sm" style="max-width: 200px;">
                                    <input type="number" name="amo_taux_salarie" id="amo_taux_salarie"
                                           class="form-control @error('amo_taux_salarie') is-invalid @enderror"
                                           value="{{ old('amo_taux_salarie') }}"
                                           {{ $ariaChamp('amo_taux_salarie') }}
                                           min="0" max="100" step="any" inputmode="decimal">
                                    <span class="input-group-text">%</span>
                                    <x-erreur-champ champ="amo_taux_salarie" id="amo_taux_salarie" />
                                </div>
                            </div>
                            <div id="amo_exoneration_wrap" class="mt-2">
                                <label class="form-label fw-semibold small" for="amo_exoneration_partielle">{{ __('ui.calculator.amo_exemption_label') }}</label>
                                <select name="amo_exoneration_partielle" id="amo_exoneration_partielle"
                                        class="form-select form-select-sm @error('amo_exoneration_partielle') is-invalid @enderror"
                                        {{ $ariaChamp('amo_exoneration_partielle', 'amo_exoneration_help') }}>
                                    <option value="0">{{ __('ui.calculator.amo_exemption_unknown') }}</option>
                                    <option value="1" @selected(old('amo_exoneration_partielle'))>{{ __('ui.calculator.amo_exemption_yes') }}</option>
                                </select>
                                <x-erreur-champ champ="amo_exoneration_partielle" id="amo_exoneration_partielle" />
                                <div class="form-text" id="amo_exoneration_help">{{ __('ui.calculator.amo_exemption_help', [
                                    'solidarity' => $amoPct(config('payroll.amo.taux_solidarite')),
                                    'employer' => $amoPct(config('payroll.amo.taux_patronal')),
                                ]) }}</div>
                            </div>
                        </div>

                        <hr class="my-3">

                        <div class="fw-semibold small mb-2">
                            <i class="bi bi-shield-plus me-1" style="color:var(--s-tax)" aria-hidden="true"></i>{{ __('ui.calculator.employee_cover_heading') }}
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold small" for="mutuelle_salarie">{{ __('ui.calculator.mutual_employee_label') }}</label>
                                <x-cotisation-unite champ="mutuelle_salarie" unite="mutuelle_salarie_unite" :choisie="$uniteSaisie('mutuelle_salarie_unite')" :aria="$ariaChamp('mutuelle_salarie', 'mutuelle_salarie_help')" />
                                <div class="form-text" id="mutuelle_salarie_help">{{ __('ui.calculator.mutual_employee_help') }} {{ __('ui.calculator.unit_base_social') }}</div>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold small" for="prevoyance_salarie">{{ __('ui.calculator.prevoyance_label') }}</label>
                                <x-cotisation-unite champ="prevoyance_salarie" unite="prevoyance_salarie_unite" :choisie="$uniteSaisie('prevoyance_salarie_unite')" :aria="$ariaChamp('prevoyance_salarie', 'prevoyance_salarie_help')" />
                                <div class="form-text" id="prevoyance_salarie_help">{{ __('ui.calculator.prevoyance_help') }} {{ __('ui.calculator.unit_base_social') }}</div>
                            </div>
                        </div>

                        <label class="form-label fw-semibold small" for="prevoyance_deductible">{{ __('ui.calculator.prevoyance_deductible_label') }}</label>
                        <select name="prevoyance_deductible" id="prevoyance_deductible"
                                class="form-select form-select-sm @error('prevoyance_deductible') is-invalid @enderror"
                                {{ $ariaChamp('prevoyance_deductible', 'prevoyance_deductible_help') }}>
                            <option value="1">{{ __('ui.calculator.prevoyance_deductible_yes') }}</option>
                            <option value="0" @selected(! filter_var(old('prevoyance_deductible') ?? true, FILTER_VALIDATE_BOOLEAN))>{{ __('ui.calculator.prevoyance_deductible_no') }}</option>
                        </select>
                        <x-erreur-champ champ="prevoyance_deductible" id="prevoyance_deductible" />
                        <div class="form-text" id="prevoyance_deductible_help">{{ __('ui.calculator.prevoyance_deductible_help') }}</div>

                    </div>
                </details>

                {{-- 8. Côté employeur (#210) : aucun de ces champs ne change le net. --}}
                <details class="step-section section-card mb-3" id="step-employeur" data-step-section {{ ($employeurRenseigne) || $niveaux['step-employeur'] === 'direct' ? 'open' : '' }} @if ($employeurRenseigne) data-remplie @endif>
                    <summary>
                        <span class="step-label"><i class="bi bi-building me-2" style="color:var(--s-warn)" aria-hidden="true"></i>{{ __('ui.calculator.step10_title') }}<span class="step-question">{{ __('ui.parcours.questions.step-employeur') }}</span></span>
                        <span class="step-pill">{{ __('ui.calculator.step_optional') }}</span>
                    </summary>
                    <div class="card-body px-4 py-3">
                        <p class="form-text mt-0 mb-3" role="note">{{ __('ui.calculator.employer_section_help') }}</p>

                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold small" for="mutuelle_patronale">{{ __('ui.calculator.mutual_employer_label') }}</label>
                                <div class="input-group input-group-sm js-inconnu-wrap" data-inconnu-wrap="mutuelle_patronale">
                                    <input type="number" name="mutuelle_patronale" id="mutuelle_patronale"
                                           class="form-control @error('mutuelle_patronale') is-invalid @enderror"
                                           {{ $ariaChamp('mutuelle_patronale') }}
                                           value="{{ old('mutuelle_patronale', 0) }}"
                                           min="0" step="0.01" placeholder="0">
                                    <span class="input-group-text">{{ __('ui.result.unit_mad_month_label') }}</span>
                                    <x-erreur-champ champ="mutuelle_patronale" id="mutuelle_patronale" />
                                </div>
                                <input type="hidden" name="mutuelle_patronale_inconnu" id="mutuelle_patronale_inconnu" value="{{ $inconnu('mutuelle_patronale') ? 1 : 0 }}">
                                <div class="form-check mt-1">
                                    <input class="form-check-input js-inconnu-toggle" type="checkbox" id="mutuelle_patronale_toggle" data-inconnu-target="mutuelle_patronale" {{ $inconnu('mutuelle_patronale') ? 'checked' : '' }}>
                                    <label class="form-check-label small text-muted" for="mutuelle_patronale_toggle">{{ __('ui.calculator.unknown_value_label') }}</label>
                                </div>
                                <div class="form-text">{{ __('ui.calculator.mutual_employer_help') }}</div>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold small" for="cimrTauxEmployeur">{{ __('ui.calculator.cimr_employer_rate') }}</label>
                                <div class="input-group input-group-sm js-inconnu-wrap" data-inconnu-wrap="cimr_taux_employeur">
                                    <input type="number" name="cimr_taux_employeur" id="cimrTauxEmployeur"
                                           class="form-control @error('cimr_taux_employeur') is-invalid @enderror"
                                           {{ $ariaChamp('cimr_taux_employeur') }}
                                           value="{{ old('cimr_taux_employeur', 0) }}"
                                           min="0" max="50" step="0.5" placeholder="0" inputmode="decimal">
                                    <span class="input-group-text">%</span>
                                    <x-erreur-champ champ="cimr_taux_employeur" id="cimrTauxEmployeur" />
                                </div>
                                <input type="hidden" name="cimr_taux_employeur_inconnu" id="cimr_taux_employeur_inconnu" value="{{ $inconnu('cimr_taux_employeur') ? 1 : 0 }}">
                                <div class="form-check mt-1">
                                    <input class="form-check-input js-inconnu-toggle" type="checkbox" id="cimr_taux_employeur_toggle" data-inconnu-target="cimr_taux_employeur" {{ $inconnu('cimr_taux_employeur') ? 'checked' : '' }}>
                                    <label class="form-check-label small text-muted" for="cimr_taux_employeur_toggle">{{ __('ui.calculator.unknown_value_label') }}</label>
                                </div>
                                <div class="form-text">{{ __('ui.calculator.cimr_employer_help') }}</div>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold small" for="rc_part_employeur">
                                    {{ __('ui.calculator.rc_employer_label') }} <span class="text-muted fw-normal">{{ __('ui.calculator.monthly') }}</span>
                                </label>
                                <div class="input-group input-group-sm js-inconnu-wrap" data-inconnu-wrap="rc_part_employeur">
                                    <input type="number" name="rc_part_employeur" id="rc_part_employeur"
                                           class="form-control @error('rc_part_employeur') is-invalid @enderror"
                                           {{ $ariaChamp('rc_part_employeur', 'rc_employer_help') }}
                                           value="{{ old('rc_part_employeur', 0) }}"
                                           min="0" step="0.01" placeholder="0">
                                    <span class="input-group-text">{{ __('ui.result.unit_mad_month_label') }}</span>
                                    <x-erreur-champ champ="rc_part_employeur" id="rc_part_employeur" />
                                </div>
                                <input type="hidden" name="rc_part_employeur_inconnu" id="rc_part_employeur_inconnu" value="{{ $inconnu('rc_part_employeur') ? 1 : 0 }}">
                                <div class="form-check mt-1">
                                    <input class="form-check-input js-inconnu-toggle" type="checkbox" id="rc_part_employeur_toggle" data-inconnu-target="rc_part_employeur" {{ $inconnu('rc_part_employeur') ? 'checked' : '' }}>
                                    <label class="form-check-label small text-muted" for="rc_part_employeur_toggle">{{ __('ui.calculator.unknown_value_label') }}</label>
                                </div>
                                <div class="form-text" id="rc_employer_help">{{ __('ui.calculator.rc_employer_help') }}</div>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold small" for="assurance_at_taux">{{ __('ui.calculator.assurance_at_label') }}</label>
                                <x-cotisation-unite champ="assurance_at_taux" unite="assurance_at_unite" :choisie="$uniteSaisie('assurance_at_unite')" :aria="$ariaChamp('assurance_at_taux', 'assurance_at_taux_help')" inconnu />
                                <input type="hidden" name="assurance_at_taux_inconnu" id="assurance_at_taux_inconnu" value="{{ $inconnu('assurance_at_taux') ? 1 : 0 }}">
                                <div class="form-check mt-1">
                                    <input class="form-check-input js-inconnu-toggle" type="checkbox" id="assurance_at_taux_toggle" data-inconnu-target="assurance_at_taux" {{ $inconnu('assurance_at_taux') ? 'checked' : '' }}>
                                    <label class="form-check-label small text-muted" for="assurance_at_taux_toggle">{{ __('ui.calculator.unknown_value_label') }}</label>
                                </div>
                                <div class="form-text" id="assurance_at_taux_help">{{ __('ui.calculator.assurance_at_help') }} {{ __('ui.calculator.unit_base_sbi') }}</div>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold small" for="assurance_rc_pro">{{ __('ui.calculator.assurance_rc_pro_label') }}</label>
                                <x-cotisation-unite champ="assurance_rc_pro" unite="assurance_rc_pro_unite" :choisie="$uniteSaisie('assurance_rc_pro_unite')" :aria="$ariaChamp('assurance_rc_pro', 'assurance_rc_pro_help')" inconnu />
                                <input type="hidden" name="assurance_rc_pro_inconnu" id="assurance_rc_pro_inconnu" value="{{ $inconnu('assurance_rc_pro') ? 1 : 0 }}">
                                <div class="form-check mt-1">
                                    <input class="form-check-input js-inconnu-toggle" type="checkbox" id="assurance_rc_pro_toggle" data-inconnu-target="assurance_rc_pro" {{ $inconnu('assurance_rc_pro') ? 'checked' : '' }}>
                                    <label class="form-check-label small text-muted" for="assurance_rc_pro_toggle">{{ __('ui.calculator.unknown_value_label') }}</label>
                                </div>
                                <div class="form-text" id="assurance_rc_pro_help">{{ __('ui.calculator.assurance_rc_pro_help') }} {{ __('ui.calculator.unit_base_sbi') }}</div>
                            </div>
                        </div>

                    </div>
                </details>

                {{-- 9. Retenues --}}
                <details class="step-section section-card mb-3" id="step-retenues" data-step-section {{ (old('retenues_exonerees_ir') || old('retenues_imposees_ir')) || $niveaux['step-retenues'] === 'direct' ? 'open' : '' }} @if (old('retenues_exonerees_ir') || old('retenues_imposees_ir')) data-remplie @endif>
                    <summary>
                        <span class="step-label"><i class="bi bi-dash-circle me-2" style="color:var(--s-neutral)" aria-hidden="true"></i>{{ __('ui.calculator.step9_title') }}<span class="step-question">{{ __('ui.parcours.questions.step-retenues') }}</span></span>
                        <span class="step-pill">{{ __('ui.calculator.step_optional') }}</span>
                    </summary>
                    <div class="card-body px-4 py-3">

                        <div class="mb-3">
                            <label class="form-label fw-semibold small" for="retenues_exonerees_ir">{{ __('ui.calculator.retenues_exonerees_ir_label') }}</label>
                            <div class="input-group">
                                <input type="number" name="retenues_exonerees_ir" id="retenues_exonerees_ir" class="form-control @error('retenues_exonerees_ir') is-invalid @enderror"
                                       {{ $ariaChamp('retenues_exonerees_ir') }}
                                       value="{{ old('retenues_exonerees_ir', 0) }}" min="0" step="0.01" placeholder="0">
                                <span class="input-group-text">{{ __('ui.result.unit_mad_month_label') }}</span>
                                <x-erreur-champ champ="retenues_exonerees_ir" id="retenues_exonerees_ir" />
                            </div>
                            <div class="form-text">{{ __('ui.calculator.retenues_exonerees_ir_help') }}</div>
                        </div>

                        <div class="mb-1">
                            <label class="form-label fw-semibold small" for="retenues_imposees_ir">{{ __('ui.calculator.retenues_imposees_ir_label') }}</label>
                            <div class="input-group">
                                <input type="number" name="retenues_imposees_ir" id="retenues_imposees_ir" class="form-control @error('retenues_imposees_ir') is-invalid @enderror"
                                       {{ $ariaChamp('retenues_imposees_ir') }}
                                       value="{{ old('retenues_imposees_ir', 0) }}" min="0" step="0.01" placeholder="0">
                                <span class="input-group-text">{{ __('ui.result.unit_mad_month_label') }}</span>
                                <x-erreur-champ champ="retenues_imposees_ir" id="retenues_imposees_ir" />
                            </div>
                            <div class="form-text">{{ __('ui.calculator.retenues_imposees_ir_help') }}</div>
                        </div>

                    </div>
                </details>

                {{-- Rubriques rares pour ce public (#212) : masquées par le script, toutes visibles sans lui. --}}
                <button type="button" class="btn w-100 fw-semibold mb-3" id="autresRubriques" style="border:1px dashed var(--g-600);color:var(--g-600)" hidden></button>
                <p class="form-text mb-0" data-hypotheses>{{ __('ui.parcours.assumptions', ['days' => config('payroll.jours_travailles_defaut')]) }}</p>

                </div>
            </div>
        </div>

        {{-- Submit --}}
        <div class="row mb-5">
            <div class="col d-flex flex-column flex-sm-row justify-content-center gap-2 action-bar p-3">
                <button type="submit" class="btn btn-lg px-5 text-white fw-bold"
                        style="background:var(--g-500); min-width:240px; font-family:var(--f-body)">
                    <i class="bi bi-calculator-fill me-2" aria-hidden="true"></i>{{ __('ui.calculator.submit') }}
                </button>
                <a href="{{ route('calculator.index') }}" class="btn btn-lg px-4" style="border:1px solid var(--ink-3);color:var(--ink-2);font-family:var(--f-body)">
                    <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>{{ __('ui.calculator.reset') }}
                </a>
            </div>
        </div>

    </form>
</div>
@endsection

@push('scripts')
@php
    $seuilAnciennete = config('payroll.anciennete.tranches')[0]['min_annees'] ?? 0;
    $transSeniorityBelow = __('ui.calculator.seniority_below_threshold', ['years' => $seuilAnciennete]);
    $transSummary = [
        'seniority' => __('ui.calculator.summary_seniority'),
        'overtimeOne' => __('ui.calculator.summary_overtime_one'),
        'overtimeOther' => __('ui.calculator.summary_overtime_other'),
        'allowancesOne' => __('ui.calculator.summary_allowances_one'),
        'allowancesOther' => __('ui.calculator.summary_allowances_other'),
        'cnssBenefits' => __('ui.calculator.summary_cnss_benefits'),
        'mutual' => __('ui.calculator.summary_mutual'),
        'prevoyance' => __('ui.calculator.summary_prevoyance'),
        'childrenOne' => __('ui.calculator.summary_children_one'),
        'childrenOther' => __('ui.calculator.summary_children_other'),
        'spouse' => __('ui.calculator.summary_spouse'),
        'deductions' => __('ui.calculator.summary_deductions'),
    ];
@endphp
<script>
const INDEMNITES_CONFIG = @json($indemnites_config);
const HS_LABELS = @json($hs_labels);
const INTL_LOCALE = @json(config('app.supported_locales.'.app()->getLocale().'.intl'));
const MODE_GROSS_TO_NET = 'gross_to_net';
const MODE_NET_TO_GROSS = 'net_to_gross';
const TRANS_TYPE = @json(__('ui.calculator.type_label'));
const TRANS_HOURS = @json(__('ui.calculator.hours_label'));
const TRANS_REMOVE = @json(__('ui.calculator.remove'));
const TRANS_REMOVE_OVERTIME = @json(__('ui.calculator.remove_overtime_aria'));
const TRANS_ALLOWANCE_TYPE = @json(__('ui.calculator.allowance_type_label'));
const TRANS_ALLOWANCE_AMOUNT = @json(__('ui.calculator.allowance_amount_label'));
const TRANS_REMOVE_ALLOWANCE = @json(__('ui.calculator.remove_allowance_aria'));
const TRANS_OR_MORE = @json(__('ui.calculator.children_or_more'));
const TRANS_ALLOWANCE_DUPLICATE = @json(__('ui.allowances.duplicate'));
const TRANS_ALLOWANCE_INCOMPATIBLE = @json(__('ui.allowances.incompatible'));
const TRANS_ALLOWANCE_ABOVE_CAP = @json(__('ui.allowances.above_cap'));
// Mêmes formulations que le tableau des indemnités de la documentation (#17).
const TRANS_WIZARD_MODE_GROSS = @json(__('ui.calculator.wizard_mode_gross'));
const TRANS_WIZARD_MODE_NET = @json(__('ui.calculator.wizard_mode_net'));
const TRANS_SUMMARY = @json($transSummary);
const TRANS_SENIORITY_BELOW = @json($transSeniorityBelow);

// Remplace les paramètres :name d'une traduction (résumés d'étapes).
function transReplace(template, params) {
    return Object.keys(params).reduce((text, name) => text.split(':' + name).join(String(params[name])), template);
}

const salaireBaseGroup = document.getElementById('salaireBaseGroup');
const salaireBaseInput = document.getElementById('salaire_base');
const netCibleGroup = document.getElementById('netCibleGroup');
const netCibleInput = document.getElementById('net_cible');
const modeInputs = document.querySelectorAll('input[name="mode"]');

function updateCalculationMode() {
    const selectedMode = document.querySelector('input[name="mode"]:checked')?.value || MODE_GROSS_TO_NET;
    const isNetToGross = selectedMode === MODE_NET_TO_GROSS;

    salaireBaseGroup.hidden = isNetToGross;
    salaireBaseInput.required = !isNetToGross;
    netCibleGroup.hidden = !isNetToGross;
    netCibleInput.required = isNetToGross;

    // Update wizard mode badge
    const badgeIcon = document.querySelector('#wizardModeBadge i');
    const badgeLabel = document.getElementById('wizardModeLabel');
    if (badgeIcon && badgeLabel) {
        badgeIcon.className = isNetToGross ? 'bi bi-arrow-up-circle' : 'bi bi-arrow-down-circle';
        badgeLabel.textContent = isNetToGross ? TRANS_WIZARD_MODE_NET : TRANS_WIZARD_MODE_GROSS;
    }
}

modeInputs.forEach(input => input.addEventListener('change', updateCalculationMode));
updateCalculationMode();

// Tranches d'anciennete (pour apercu cote client)
const ANCIENNETE_TRANCHES = @json(config('payroll.anciennete.tranches'));
const SENIORITY_MIN_YEARS = @json($seuilAnciennete);

function getTauxAnciennete(annees) {
    if (annees < SENIORITY_MIN_YEARS) return 0;
    for (const t of ANCIENNETE_TRANCHES) {
        if (annees >= t.min_annees && (t.max_annees === null || annees <= t.max_annees)) return t.taux * 100;
    }
    return 0;
}

function updateAnciennete() {
    const annees = parseInt(document.getElementById('nb_annees_anciennete').value) || 0;
    const salaire = parseFloat(document.getElementById('salaire_base').value) || 0;
    const taux = getTauxAnciennete(annees);
    const montant = salaire * taux / 100;
    const labelEl = document.getElementById('anciennete_taux_label');
    const montantEl = document.getElementById('anciennete_montant_label');
    labelEl.textContent = taux > 0 ? taux + '%' : TRANS_SENIORITY_BELOW;
    montantEl.textContent = taux > 0 ? '→ ' + montant.toLocaleString(INTL_LOCALE, {minimumFractionDigits:2, maximumFractionDigits:2}) + ' {{ __('ui.result.unit_mad_month_label') }}' : '';
}

document.getElementById('nb_annees_anciennete').addEventListener('change', updateAnciennete);
document.getElementById('salaire_base').addEventListener('input', updateAnciennete);
updateAnciennete(); // Init

const nbEnfantsSelect = document.getElementById('nb_enfants');
const conjointChargeInput = document.getElementById('conjointCharge');

function updateChildrenOptions() {
    const maxPersonnes = parseInt(nbEnfantsSelect.dataset.maxPersonnes, 10) || 0;
    const maxEnfants = conjointChargeInput.checked ? Math.max(0, maxPersonnes - 1) : maxPersonnes;
    const currentValue = Math.min(parseInt(nbEnfantsSelect.value, 10) || 0, maxEnfants);

    nbEnfantsSelect.innerHTML = '';
    for (let i = 0; i <= maxEnfants; i++) {
        const option = document.createElement('option');
        option.value = i;
        option.textContent = i === maxEnfants ? i + ' ' + TRANS_OR_MORE : i;
        option.selected = i === currentValue;
        nbEnfantsSelect.appendChild(option);
    }
}

conjointChargeInput.addEventListener('change', updateChildrenOptions);
updateChildrenOptions();

// ---- Wizard navigation ----
const stepSections = Array.from(document.querySelectorAll('[data-step-section]'));
const wizardStepItems = document.querySelectorAll('[data-wizard-step]');
const wizardMobilePills = document.querySelectorAll('[data-wizard-mobile]');
const wizardSummaryEls = document.querySelectorAll('[data-wizard-summary]');

function formatMAD(val) {
    if (!val || val <= 0) return '';
    return val.toLocaleString(INTL_LOCALE, {maximumFractionDigits: 0}) + ' MAD';
}

// Cotisation saisie en % ou en MAD (#210) : texte du résumé, vide si nulle.
function cotisationSaisie(champ, unite) {
    const val = parseFloat(document.getElementById(champ).value) || 0;
    if (val <= 0) return '';
    return document.getElementById(unite).value === 'pct' ? val + '%' : formatMAD(val);
}

// Les bornes du champ suivent l'unité ; la valeur saisie n'est jamais convertie.
document.querySelectorAll('[data-cotisation-unite] select').forEach(select => {
    select.addEventListener('change', () => {
        const champ = select.parentElement.querySelector('input');
        champ.max = select.value === 'pct' ? 100 : 10000000;
        champ.step = select.value === 'pct' ? '0.001' : '0.01';
    });
});

function getStepSummary(index) {
    const section = stepSections[index];
    if (!section) return '';

    switch (section.id) {
        case 'step-remuneration': {
            const mode = document.querySelector('input[name="mode"]:checked')?.value || MODE_GROSS_TO_NET;
            const isNet = mode === MODE_NET_TO_GROSS;
            const val = parseFloat((isNet ? netCibleInput : salaireBaseInput).value) || 0;
            return val > 0 ? formatMAD(val) : '';
        }
        case 'step-primes': {
            const parts = [];
            const annees = parseInt(document.getElementById('nb_annees_anciennete').value) || 0;
            const taux = getTauxAnciennete(annees);
            if (taux > 0) parts.push(transReplace(TRANS_SUMMARY.seniority, {rate: taux}));
            const primes = parseFloat(document.getElementById('autres_primes').value) || 0;
            if (primes > 0) parts.push(formatMAD(primes));
            return parts.join(' + ');
        }
        case 'step-heures-sup': {
            const rows = section.querySelectorAll('#hsContainer .hs-row');
            const count = rows.length;
            return count > 0 ? transReplace(count > 1 ? TRANS_SUMMARY.overtimeOther : TRANS_SUMMARY.overtimeOne, {count}) : '';
        }
        case 'step-indemnites': {
            const count = section.querySelectorAll('#indemniteContainer .ind-row').length;
            const parts = [];
            if (count > 0) parts.push(transReplace(count > 1 ? TRANS_SUMMARY.allowancesOther : TRANS_SUMMARY.allowancesOne, {count}));
            const total = parseFloat(document.getElementById('avantages_cnss').value) || 0;
            if (total > 0) parts.push(transReplace(TRANS_SUMMARY.cnssBenefits, {amount: formatMAD(total)}));
            return parts.join(' + ');
        }
        case 'step-cimr': {
            const parts = [];
            const taux = parseFloat(document.getElementById('cimrTaux').value) || 0;
            if (taux > 0) parts.push('CIMR ' + taux + '%');
            const rc = parseFloat(document.getElementById('retraite_complementaire_mensuel').value) || 0;
            if (rc > 0) parts.push('RC ' + formatMAD(rc));
            return parts.join(' + ');
        }
        case 'step-mutuelle': {
            const parts = [];
            const mut = cotisationSaisie('mutuelle_salarie', 'mutuelle_salarie_unite');
            if (mut) parts.push(transReplace(TRANS_SUMMARY.mutual, {amount: mut}));
            const prev = cotisationSaisie('prevoyance_salarie', 'prevoyance_salarie_unite');
            if (prev) parts.push(transReplace(TRANS_SUMMARY.prevoyance, {amount: prev}));
            return parts.join(' + ');
        }
        case 'step-employeur': {
            const parts = [];
            const mut = parseFloat(document.getElementById('mutuelle_patronale').value) || 0;
            if (mut > 0) parts.push(transReplace(TRANS_SUMMARY.mutual, {amount: formatMAD(mut)}));
            const cimr = parseFloat(document.getElementById('cimrTauxEmployeur').value) || 0;
            if (cimr > 0) parts.push('CIMR ' + cimr + '%');
            const at = cotisationSaisie('assurance_at_taux', 'assurance_at_unite');
            if (at) parts.push('AT ' + at);
            const rc = cotisationSaisie('assurance_rc_pro', 'assurance_rc_pro_unite');
            if (rc) parts.push('RC ' + rc);
            return parts.join(' + ');
        }
        case 'step-charges-famille': {
            const parts = [];
            const nb = parseInt(document.getElementById('nb_enfants').value) || 0;
            if (nb > 0) parts.push(transReplace(nb > 1 ? TRANS_SUMMARY.childrenOther : TRANS_SUMMARY.childrenOne, {count: nb}));
            if (document.getElementById('conjointCharge').checked) parts.push(TRANS_SUMMARY.spouse);
            return parts.join(' + ');
        }
        case 'step-retenues': {
            const exo = parseFloat(document.getElementById('retenues_exonerees_ir').value) || 0;
            const imp = parseFloat(document.getElementById('retenues_imposees_ir').value) || 0;
            const val = exo + imp;
            return val > 0 ? transReplace(TRANS_SUMMARY.deductions, {amount: formatMAD(val)}) : '';
        }
        default:
            return '';
    }
}

function updateWizardState() {
    stepSections.forEach((section, i) => {
        const isOpen = section.open;
        const summary = getStepSummary(i);
        const hasContent = summary.length > 0;
        // Constat unique de la coche : rubrique fermée et renseignée (#286).
        const completed = !isOpen && hasContent;

        // Update desktop sidebar
        const stepItem = document.querySelector(`[data-wizard-step="${i}"]`);
        if (stepItem) {
            stepItem.classList.toggle('active', isOpen);
            stepItem.classList.toggle('completed', completed);
        }

        // Update summary text
        const summaryEl = document.querySelector(`[data-wizard-summary="${i}"]`);
        if (summaryEl) {
            summaryEl.textContent = summary;
        }

        // Update mobile pills
        const pill = document.querySelector(`[data-wizard-mobile="${i}"]`);
        if (pill) {
            pill.classList.toggle('active', isOpen);
            pill.classList.toggle('completed', completed);
            pill.textContent = completed ? '\u2713' : pill.dataset.rang;
        }

        // Boutons bureau et mobile (#286) : rubrique désignée et état ouvert lus sur la
        // vraie rubrique, description de la coche seulement quand elle est dessinée.
        [stepItem?.querySelector('[data-wizard-nav]'), pill].forEach(button => {
            if (!button) return;
            button.setAttribute('aria-controls', section.id);
            button.setAttribute('aria-expanded', String(isOpen));
            if (completed) {
                button.setAttribute('aria-describedby', 'wizardStepFilledDesc');
            } else {
                button.removeAttribute('aria-describedby');
            }
        });
    });
}

function navigateToStep(index) {
    const target = stepSections[index];
    if (!target) return;
    if (target.hidden) montrerAutresRubriques();

    stepSections.forEach((section, i) => {
        if (i !== index) section.open = false;
    });
    target.open = true;
    target.scrollIntoView({behavior: 'smooth', block: 'start'});
    updateWizardState();
}

// Sidebar click handlers
document.querySelectorAll('[data-wizard-nav]').forEach(btn => {
    btn.addEventListener('click', () => {
        navigateToStep(parseInt(btn.dataset.wizardNav, 10));
    });
});

// Mobile pill click handlers
wizardMobilePills.forEach(pill => {
    pill.addEventListener('click', () => {
        navigateToStep(parseInt(pill.dataset.wizardMobile, 10));
    });
});

// Listen to toggle events on details to sync wizard state
stepSections.forEach(section => {
    section.addEventListener('toggle', () => {
        updateWizardState();
    });
});

// Listen to input/change events to update summaries
document.getElementById('payrollForm').addEventListener('input', () => {
    updateWizardState();
});
document.getElementById('payrollForm').addEventListener('change', () => {
    updateWizardState();
});

// ---- Public du formulaire (#212) : affichage seulement, aucune saisie n'est effacée ----
const NIVEAUX = @json(\App\Services\ParcoursSaisie::NIVEAUX);
const TRANS_AUTRES_RUBRIQUES = @json(__('ui.parcours.more_sections'));
const boutonAutres = document.getElementById('autresRubriques');
let autresVisibles = false;

// Une rubrique renseignée, par le lien ou par l'utilisateur, reste toujours visible.
function rubriqueRenseignee(section) {
    return section.hasAttribute('data-remplie') || section.querySelector('.hs-row, .ind-row, .is-invalid') !== null
        || Array.from(section.querySelectorAll('input:not([type="hidden"]), select')).some(champ => {
            if (champ.type === 'checkbox') return champ.checked !== champ.defaultChecked;
            // Un champ vidé vaut zéro, comme sa valeur par défaut.
            if (champ.tagName === 'INPUT') return (champ.value || '0') !== (champ.defaultValue || '0');
            const defaut = Array.from(champ.options).find(option => option.defaultSelected) || champ.options[0];
            return champ.value !== defaut?.value;
        });
}

function appliquerPublic(ouvrirDirectes) {
    const niveaux = NIVEAUX[document.querySelector('input[name="public"]:checked').value];
    let masquees = 0;
    let rang = 0;
    stepSections.forEach((section, i) => {
        const niveau = niveaux[section.id];
        const masquer = niveau === 'autres' && !autresVisibles && !rubriqueRenseignee(section);
        if (masquer) section.open = false;
        else if (ouvrirDirectes && niveau === 'direct') section.open = true;
        section.hidden = masquer;
        masquer ? masquees++ : rang++;
        const pastille = document.querySelector(`[data-wizard-mobile="${i}"]`);
        document.querySelector(`[data-wizard-step="${i}"]`).hidden = masquer;
        pastille.hidden = masquer;
        pastille.dataset.rang = rang;
        pastille.setAttribute('aria-label', `${rang}. ${pastille.dataset.titre}`);
    });
    boutonAutres.hidden = masquees === 0;
    boutonAutres.textContent = transReplace(TRANS_AUTRES_RUBRIQUES, {count: masquees});
    updateWizardState();
}

function montrerAutresRubriques() {
    autresVisibles = true;
    appliquerPublic(false);
}

document.querySelectorAll('input[name="public"]').forEach(choix => choix.addEventListener('change', () => {
    autresVisibles = false;
    appliquerPublic(true);
}));
boutonAutres.addEventListener('click', () => {
    const premiere = stepSections.find(section => section.hidden);
    montrerAutresRubriques();
    premiere.querySelector('summary').focus();
});
document.querySelectorAll('[data-aller-rubrique]').forEach(lien => lien.addEventListener('click', evenement => {
    evenement.preventDefault();
    const cible = document.querySelector(lien.getAttribute('href'));
    navigateToStep(stepSections.indexOf(cible));
    cible.querySelector('summary').focus({preventScroll: true});
}));

// Initialize wizard state
appliquerPublic(false);

// Au retour du navigateur, les champs sont restaurés après ce script et sans événement :
// une charge saisie resterait masquée et partirait comme inconnue (#474).
window.addEventListener('pageshow', () => {
    document.querySelectorAll('.js-inconnu-toggle, #amo_mode, select[name$="_unite"]').forEach(champ => champ.dispatchEvent(new Event('change')));
    // Public restauré différent de celui de la page : ouvrir ses rubriques, comme au clic.
    appliquerPublic(!document.querySelector('input[name="public"]:checked').defaultChecked);
});

// Lien profond depuis la documentation ou le resultat (#step-xxx) : ouvre l'etape ciblee
const hashStepIndex = stepSections.indexOf(document.getElementById(window.location.hash.slice(1))?.closest('[data-step-section]'));
if (hashStepIndex !== -1) {
    navigateToStep(hashStepIndex);
}

const formErrors = document.getElementById('formErrors');
if (formErrors) {
    formErrors.focus();
    formErrors.querySelectorAll('[data-champ-erreur]').forEach(lien => {
        lien.addEventListener('click', evenement => {
            evenement.preventDefault();
            const champ = document.getElementById(lien.dataset.champErreur);
            const rubrique = champ?.closest('details');
            if (!rubrique) return;
            rubrique.open = true;
            champ.focus();
            champ.scrollIntoView({ block: 'center' });
        });
    });
}

// Après un refus serveur, les lignes restituées gardent leurs clés, qui peuvent
// avoir des trous (0 et 2 si la ligne 1 a été supprimée). Une nouvelle ligne
// part de la plus grande clé restituée : repartir du nombre de lignes reprendrait
// une clé existante et le serveur ne garderait qu'une des deux lignes (#57).
function prochaineCle(conteneur, rubrique) {
    const motif = new RegExp(`^${rubrique}\\[(\\d+)\\]`);
    const cles = [...document.querySelectorAll(`#${conteneur} [name^="${rubrique}["]`)]
        .map(champ => motif.exec(champ.name))
        .filter(Boolean)
        .map(correspondance => Number(correspondance[1]));
    return cles.length ? Math.max(...cles) + 1 : 0;
}

// ---- Heures supplementaires ----
let hsIndex = prochaineCle('hsContainer', 'heures_sup');

function buildHsOptions(selectedType) {
    return Object.entries(HS_LABELS).map(([k, v]) =>
        `<option value="${k}" ${k === selectedType ? 'selected' : ''}>${v}</option>`
    ).join('');
}

document.getElementById('addHS').addEventListener('click', () => {
    const i = hsIndex++;
    const row = document.createElement('div');
    row.className = 'hs-row row g-2 mb-3 align-items-end';
    row.innerHTML = `
        <div class="col-12 col-md-7">
            <label class="form-label small mb-1" for="heures_sup_${i}_type">${TRANS_TYPE}</label>
            <select name="heures_sup[${i}][type]" id="heures_sup_${i}_type" class="form-select form-select-sm">${buildHsOptions('semaine_diurne')}</select>
        </div>
        <div class="col col-md-4">
            <label class="form-label small mb-1" for="heures_sup_${i}_nb_heures">${TRANS_HOURS}</label>
            <input type="number" name="heures_sup[${i}][nb_heures]" id="heures_sup_${i}_nb_heures" class="form-control form-control-sm" value="" min="0" step="0.5" placeholder="0">
        </div>
        <div class="col-auto col-md-1">
            <button type="button" class="btn btn-sm btn-outline-danger remove-row" title="${TRANS_REMOVE}" aria-label="${TRANS_REMOVE_OVERTIME}"><i class="bi bi-trash" aria-hidden="true"></i></button>
        </div>`;
    document.getElementById('hsContainer').appendChild(row);
    document.getElementById('hsPlaceholder').style.display = 'none';
    row.querySelector('.remove-row').addEventListener('click', () => {
        row.remove();
        updateHsPlaceholder();
        updateWizardState();
        // Le bouton d'ajout suit la liste : il reprend le focus de la ligne supprimée (#57).
        document.getElementById('addHS').focus();
    });
    updateWizardState();
    // La nouvelle ligne apparaît au-dessus du bouton : le focus passe à son type.
    row.querySelector('select').focus();
});

function updateHsPlaceholder() {
    document.getElementById('hsPlaceholder').style.display =
        document.querySelectorAll('#hsContainer .hs-row').length ? 'none' : '';
}

// ---- Indemnites ----
let indIndex = prochaineCle('indemniteContainer', 'indemnites');

function buildIndOptions(selectedType) {
    return Object.entries(INDEMNITES_CONFIG).map(([k, cfg]) =>
        `<option value="${k}" ${k === selectedType ? 'selected' : ''}>${cfg.label}</option>`
    ).join('');
}

// Aide rédigée par le serveur, commune aux lignes restituées et ajoutées (#17).
function getPlafondHint(select) {
    return INDEMNITES_CONFIG[select.value]?.aide ?? '';
}

// Plafond d'IR estimé pendant la saisie (#57). null : le serveur seul peut conclure.
function plafondIrEstime(regle) {
    const base = salaireBaseInput.disabled ? NaN : parseFloat(salaireBaseInput.value);
    const jours = parseInt(document.getElementById('joursTravailles').value, 10);
    const deja = parseFloat(document.getElementById('aides_sociales_deja_versees').value) || 0;
    const plafonds = Object.entries(regle).filter(([cle]) => cle !== 'pct_brut').map(([cle, valeur]) => ({
        mois: valeur,
        jour: valeur * jours,
        pct_base: valeur * base,
        an: Math.max(0, valeur - deja),
    }[cle]));
    const plafond = Math.min(...plafonds);
    return plafonds.length && Number.isFinite(plafond) ? plafond : null;
}

// Doublon, couple incompatible ou dépassement : annoncé sans bloquer, le serveur reste l'arbitre.
function controlerIndemnites() {
    const lignes = Array.from(document.querySelectorAll('#indemniteContainer .ind-row'));
    const types = lignes.map(ligne => ligne.querySelector('select').value);
    lignes.forEach((ligne, rang) => {
        const cfg = INDEMNITES_CONFIG[types[rang]];
        const montant = parseFloat(ligne.querySelector('input[type="number"]').value) || 0;
        const avant = types.slice(0, rang);
        const exclu = avant.find(type => cfg?.exclut.includes(type));
        const plafond = cfg ? plafondIrEstime(cfg.plafond_ir) : null;
        let alerte = '';
        if (avant.includes(types[rang])) {
            alerte = TRANS_ALLOWANCE_DUPLICATE;
        } else if (exclu) {
            alerte = transReplace(TRANS_ALLOWANCE_INCOMPATIBLE, {a: INDEMNITES_CONFIG[exclu].label, b: cfg.label});
        } else if (plafond !== null && montant - plafond >= 0.01) {
            alerte = transReplace(TRANS_ALLOWANCE_ABOVE_CAP, {amount: (montant - plafond).toLocaleString(INTL_LOCALE, {maximumFractionDigits: 2})});
        }
        const zone = ligne.querySelector('.ind-alerte');
        if (zone.textContent !== alerte) zone.textContent = alerte;
    });
    document.getElementById('aides_sociales_wrap').hidden = !types.includes('aide_sociale');
}

function createIndRow(i, selectedType) {
    const row = document.createElement('div');
    row.className = 'ind-row row g-2 mb-3 align-items-end';
    row.innerHTML = `
        <div class="col-12 col-md-7">
            <label class="form-label small mb-1" for="indemnites_${i}_type">${TRANS_ALLOWANCE_TYPE}</label>
            <select name="indemnites[${i}][type]" id="indemnites_${i}_type" class="form-select form-select-sm ind-type-select" aria-describedby="indemnites_${i}_plafond">${buildIndOptions(selectedType || Object.keys(INDEMNITES_CONFIG)[0])}</select>
        </div>
        <div class="col col-md-4">
            <label class="form-label small mb-1" for="indemnites_${i}_montant">${TRANS_ALLOWANCE_AMOUNT}</label>
            <div class="input-group input-group-sm">
                <input type="number" name="indemnites[${i}][montant]" id="indemnites_${i}_montant" class="form-control form-control-sm" aria-describedby="indemnites_${i}_plafond" value="" min="0" step="0.01" placeholder="0">
                <span class="input-group-text">{{ __('ui.result.unit_mad_month_label') }}</span>
            </div>
        </div>
        <div class="col-auto col-md-1">
            <button type="button" class="btn btn-sm btn-outline-danger remove-row" aria-label="${TRANS_REMOVE_ALLOWANCE}"><i class="bi bi-trash" aria-hidden="true"></i></button>
        </div>
        <div class="col-12">
            <div class="ind-alerte small fw-semibold result-warn-ink" role="status"></div>
            <div class="form-text mt-0 ind-plafond-hint" id="indemnites_${i}_plafond"></div>
        </div>`;
    const sel = row.querySelector('.ind-type-select');
    const hint = row.querySelector('.ind-plafond-hint');
    sel.addEventListener('change', () => { hint.textContent = getPlafondHint(sel); });
    hint.textContent = getPlafondHint(sel);
    row.querySelector('.remove-row').addEventListener('click', () => {
        row.remove();
        updateIndemnitePlaceholder();
        updateWizardState();
        document.getElementById('addIndemnite').focus();
    });
    return row;
}

document.getElementById('addIndemnite').addEventListener('click', () => {
    const i = indIndex++;
    const row = createIndRow(i, null);
    document.getElementById('indemniteContainer').appendChild(row);
    updateIndemnitePlaceholder();
    updateWizardState();
    row.querySelector('select').focus();
});

['input', 'change'].forEach(nom => document.getElementById('payrollForm').addEventListener(nom, controlerIndemnites));

function updateIndemnitePlaceholder() {
    document.getElementById('indemnitePlaceholder').style.display =
        document.querySelectorAll('#indemniteContainer .ind-row').length ? 'none' : '';
    controlerIndemnites();
}

// Hints sur les lignes existantes (rechargement apres erreur)
document.querySelectorAll('.ind-type-select').forEach(sel => {
    const hint = sel.closest('.ind-row').querySelector('.ind-plafond-hint');
    if (hint) hint.textContent = getPlafondHint(sel);
    sel.addEventListener('change', () => { if (hint) hint.textContent = getPlafondHint(sel); });
});

controlerIndemnites();

// Boutons supprimer existants
document.querySelectorAll('.remove-row').forEach(btn => {
    btn.addEventListener('click', () => {
        const row = btn.closest('.hs-row, .ind-row');
        if (!row) return;
        const ajout = document.getElementById(row.classList.contains('hs-row') ? 'addHS' : 'addIndemnite');
        row.remove(); updateHsPlaceholder(); updateIndemnitePlaceholder(); updateWizardState();
        ajout.focus();
    });
});

// ---- Toggles « Je ne connais pas cette valeur » ----
document.querySelectorAll('.js-inconnu-toggle').forEach(toggle => {
    const target = toggle.dataset.inconnuTarget;
    const wrap = document.querySelector(`[data-inconnu-wrap="${target}"]`);
    const hidden = document.getElementById(target + '_inconnu');

    function applyInconnu() {
        const unknown = toggle.checked;
        if (wrap) wrap.hidden = unknown;
        if (hidden) hidden.value = unknown ? 1 : 0;
        updateWizardState();
    }

    toggle.addEventListener('change', applyInconnu);
    applyInconnu();
});

// Sans JavaScript, le champ reste accessible et le moteur applique le mode choisi.
const amoMode = document.getElementById('amo_mode');
const amoRate = document.getElementById('amo_taux_salarie');
function afficherTauxAmo() {
    const personnalise = amoMode.value === 'personnalise';
    document.getElementById('amo_taux_salarie_wrap').hidden = !personnalise;
    amoRate.disabled = !personnalise;
    amoRate.required = personnalise;
    const sansPrelevement = amoMode.value === 'sans_prelevement';
    document.getElementById('amo_exoneration_wrap').hidden = !sansPrelevement;
    document.getElementById('amo_exoneration_partielle').disabled = !sansPrelevement;
}
amoMode.addEventListener('change', afficherTauxAmo);
afficherTauxAmo();

// ---- Validation cote client avant soumission ----
const payrollForm = document.getElementById('payrollForm');
payrollForm.addEventListener('submit', (e) => {
    const selectedMode = document.querySelector('input[name="mode"]:checked')?.value || MODE_GROSS_TO_NET;
    const isNetToGross = selectedMode === MODE_NET_TO_GROSS;
    const requiredInput = isNetToGross ? netCibleInput : salaireBaseInput;
    const value = parseFloat(requiredInput.value);

    if (!requiredInput.value || isNaN(value) || value <= 0) {
        e.preventDefault();
        requiredInput.classList.add('is-invalid');
        requiredInput.setAttribute('aria-invalid', 'true');
        const group = isNetToGross ? netCibleGroup : salaireBaseGroup;
        if (group) {
            const section = group.closest('[data-step-section]');
            if (section) section.open = true;
        }
        requiredInput.focus();
        requiredInput.scrollIntoView({behavior: 'smooth', block: 'center'});
    }
});

[salaireBaseInput, netCibleInput].forEach(input => {
    if (input) input.addEventListener('input', () => {
        input.classList.remove('is-invalid');
        input.removeAttribute('aria-invalid');
    });
});

</script>
@endpush
