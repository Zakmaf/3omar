@extends('layouts.app')

@section('title', __('ui.page_meta.documentation.title').' | 3omar')
@section('meta_description', __('ui.page_meta.documentation.description'))

@section('content')
<div class="container payroll-rules">
    @php
        // Une seule écriture des taux et des montants sur toute la page.
        $pct = fn ($taux) => rtrim(rtrim(number_format($taux * 100, 2, ',', ' '), '0'), ',').' %';
        $montant = fn ($valeur, $decimales = 0) => number_format($valeur, $decimales, ',', "\u{00A0}");
        $baseExemple = 5000;
        $netExemple = 8000;
        $mois = $payroll['ir']['nb_mois'];
        $plafondRetraite = $payroll['retraite_complementaire']['deduction_ir_max_pct'];
    @endphp

    <header class="mb-4 regles-intro">
        <div class="eyebrow mb-2">{{ __('ui.documentation.eyebrow') }}</div>
        <h1 class="fw-bold mb-3">{{ __('ui.documentation.title') }}</h1>
        <p class="lead mb-2">{{ __('ui.documentation.intro') }}</p>
        <span class="badge rounded-pill px-3 py-2 bg-soft-brand text-tone-brand-ink line-brand-soft">{{ __('ui.fiscal_year.label') }} {{ $payroll['year'] }}</span>
    </header>

    <div class="row g-4">
        <div class="col-lg-3">
            <nav class="regles-acces" aria-label="{{ __('ui.documentation.quick_access') }}" data-acces-regles>
                @foreach ($regles as $ancre => $regle)
                <a class="btn btn-line btn-sm d-inline-flex align-items-center" href="#{{ $ancre }}">{{ $regle['nav'] }}</a>
                @endforeach
            </nav>
        </div>

        <div class="col-lg-9">
            <x-regle ancre="cotisations" :regle="$regles['cotisations']" :titre="__('ui.documentation.cnss_title')">
                <table class="table table-sm">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('ui.documentation.col_parameter') }}</th>
                            <th scope="col">{{ __('ui.documentation.col_employee') }}</th>
                            <th scope="col">{{ __('ui.documentation.col_employer') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.rate') }}</th>
                            <td class="fw-bold"><bdi dir="ltr">{{ $pct($payroll['cnss']['taux']) }}</bdi></td>
                            <td class="fw-bold"><bdi dir="ltr">{{ $pct($payroll['cnss']['taux_patronal']) }}</bdi></td>
                        </tr>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.monthly_ceiling') }}</th>
                            <td class="fw-bold" colspan="2"><bdi dir="ltr">{{ $montant($payroll['cnss']['plafond']) }} MAD</bdi></td>
                        </tr>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.max_month') }}</th>
                            <td class="fw-bold"><bdi dir="ltr">{{ $montant($payroll['cnss']['plafond'] * $payroll['cnss']['taux'], 2) }} MAD</bdi></td>
                            <td class="fw-bold"><bdi dir="ltr">{{ $montant($payroll['cnss']['plafond'] * $payroll['cnss']['taux_patronal'], 2) }} MAD</bdi></td>
                        </tr>
                    </tbody>
                </table>
            </x-regle>

            <x-regle ancre="amo" :regle="$regles['amo']" :titre="__('ui.documentation.amo_title')">
                <table class="table table-sm">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('ui.documentation.col_parameter') }}</th>
                            <th scope="col">{{ __('ui.documentation.col_employee') }}</th>
                            <th scope="col">{{ __('ui.documentation.col_employer') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.rate') }}</th>
                            <td class="fw-bold"><bdi dir="ltr">{{ $pct($payroll['amo']['taux']) }}</bdi></td>
                            <td class="fw-bold"><bdi dir="ltr">{{ $pct($payroll['amo']['taux_patronal']) }}</bdi></td>
                        </tr>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.monthly_ceiling') }}</th>
                            <td colspan="2">{{ __('ui.documentation.no_ceiling') }}</td>
                        </tr>
                    </tbody>
                </table>
            </x-regle>

            <x-regle ancre="charges-patronales" :regle="$regles['charges-patronales']" :titre="__('ui.documentation.employer_charges_title')">
                <table class="table table-sm">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('ui.documentation.col_charge') }}</th>
                            <th scope="col">{{ __('ui.documentation.rate') }}</th>
                            <th scope="col">{{ __('ui.documentation.monthly_ceiling') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.family_allowances_doc') }}</th>
                            <td class="fw-bold"><bdi dir="ltr">{{ $pct($payroll['allocations_familiales']['taux_patronal']) }}</bdi></td>
                            <td>{{ __('ui.documentation.no_ceiling') }}</td>
                        </tr>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.tfp_doc') }}</th>
                            <td class="fw-bold"><bdi dir="ltr">{{ $pct($payroll['taxe_formation']['taux_patronal']) }}</bdi></td>
                            <td>{{ __('ui.documentation.no_ceiling') }}</td>
                        </tr>
                    </tbody>
                </table>
            </x-regle>

            <x-regle ancre="cimr" :regle="$regles['cimr']" :titre="__('ui.documentation.cimr_title')">
                <table class="table table-sm">
                    <tbody>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.rate') }}</th>
                            <td class="fw-bold">{{ __('ui.documentation.contract_rate') }}</td>
                        </tr>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.calculation_base') }}</th>
                            <td class="fw-bold">{{ __('ui.documentation.taxable_gross') }}</td>
                        </tr>
                    </tbody>
                </table>
            </x-regle>

            <x-regle ancre="impot" :regle="$regles['impot']" :titre="__('ui.documentation.ir_schedule_title', ['year' => $payroll['year']])">
                <table class="table table-sm">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('ui.documentation.col_rni_bracket') }}</th>
                            <th scope="col">{{ __('ui.documentation.rate') }}</th>
                            <th scope="col">{{ __('ui.documentation.col_fixed_deduction') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($baremes as $tranche)
                        <tr>
                            <th scope="row" class="fw-normal">
                                @if ($tranche['max'] !== null)
                                <bdi dir="ltr">{{ $montant($tranche['min']) }}</bdi> – <bdi dir="ltr">{{ $montant($tranche['max']) }}</bdi>
                                @else
                                <bdi dir="ltr">{{ $montant($tranche['min']) }}</bdi> {{ __('ui.documentation.and_above') }}
                                @endif
                            </th>
                            <td class="fw-bold"><bdi dir="ltr">{{ $pct($tranche['taux']) }}</bdi></td>
                            <td><bdi dir="ltr">{{ $montant($tranche['deduction']) }}</bdi></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                <details class="mb-3">
                    <summary class="fw-semibold">{{ __('ui.documentation.ir_formula') }}</summary>
                    <p class="mt-2 mb-0">{{ __('ui.documentation.ir_formula_detail') }} {{ __('ui.documentation.ir_formula_note', ['months' => $mois]) }}</p>
                </details>
                <a class="d-inline-flex align-items-center mb-2" href="#trajectoire-ir">{{ __('ui.trajectory.jump_link', ['annee' => collect($trajectoire)->max('exercice')]) }}</a>
            </x-regle>

            <x-regle ancre="charges-famille" :regle="$regles['charges-famille']" :titre="__('ui.documentation.family_title')">
                <table class="table table-sm">
                    <tbody>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.family_per_person') }}</th>
                            <td class="fw-bold">{{ __('ui.documentation.per_year', ['amount' => $montant($charges['par_personne_annuel'])]) }}</td>
                        </tr>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.family_maximum') }}</th>
                            <td class="fw-bold">{{ __('ui.documentation.per_year', ['amount' => $montant($charges['plafond_annuel'])]) }}</td>
                        </tr>
                    </tbody>
                </table>
            </x-regle>

            <x-regle ancre="frais-professionnels" :regle="$regles['frais-professionnels']" :titre="__('ui.documentation.pro_fees_title')">
                <table class="table table-sm">
                    <tbody>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.pro_fees_share') }}</th>
                            <td class="fw-bold"><bdi dir="ltr">{{ $pct($payroll['frais_pro']['taux']) }}</bdi></td>
                        </tr>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.monthly_ceiling') }}</th>
                            <td class="fw-bold"><bdi dir="ltr">{{ $montant($plafond_frais_pro, 2) }} MAD</bdi></td>
                        </tr>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.yearly_ceiling') }}</th>
                            <td class="fw-bold"><bdi dir="ltr">{{ $montant($payroll['frais_pro']['plafond_annuel']) }} MAD</bdi></td>
                        </tr>
                    </tbody>
                </table>
            </x-regle>

            <x-regle ancre="remuneration" :regle="$regles['remuneration']" :titre="__('ui.documentation.seniority_title')">
                <table class="table table-sm">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('ui.documentation.col_seniority') }}</th>
                            <th scope="col">{{ __('ui.documentation.rate') }}</th>
                            <th scope="col">{{ __('ui.documentation.col_example', ['base' => $montant($baseExemple)]) }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($payroll['anciennete']['tranches'] as $tranche)
                        <tr>
                            <th scope="row" class="fw-normal">
                                @if ($tranche['max_annees'] !== null)
                                {{ __('ui.documentation.years_to', ['min' => $tranche['min_annees'], 'max' => $tranche['max_annees']]) }}
                                @else
                                {{ __('ui.documentation.years_and_above', ['min' => $tranche['min_annees']]) }}
                                @endif
                            </th>
                            <td class="fw-bold"><bdi dir="ltr">{{ $pct($tranche['taux']) }}</bdi></td>
                            <td><bdi dir="ltr">+{{ $montant($baseExemple * $tranche['taux'], 2) }} MAD</bdi></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-regle>

            <x-regle ancre="retraite-complementaire" :regle="$regles['retraite-complementaire']" :titre="__('ui.documentation.rc_title')">
                <table class="table table-sm">
                    <tbody>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.rc_deductibility') }}</th>
                            <td class="fw-bold">{{ __('ui.documentation.rc_deductibility_value', ['pct' => round($plafondRetraite * 100)]) }}</td>
                        </tr>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.rc_example', ['base' => $montant($netExemple)]) }}</th>
                            <td>{{ __('ui.documentation.rc_example_formula', [
                                'base' => $montant($netExemple),
                                'months' => $mois,
                                'pct' => round($plafondRetraite * 100),
                                'total' => $montant($netExemple * $mois * $plafondRetraite),
                            ]) }}</td>
                        </tr>
                    </tbody>
                </table>
            </x-regle>

            <x-regle ancre="indemnites" :regle="$regles['indemnites']" :titre="__('ui.documentation.allowances_title')">
                <table class="table table-sm">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">{{ __('ui.documentation.col_allowance_type') }}</th>
                            <th scope="col">{{ __('ui.allowances.col_ir') }}</th>
                            <th scope="col">{{ __('ui.allowances.col_social') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($indemnites_config as $indemnite)
                        <tr>
                            <th scope="row" class="fw-normal">{{ $indemnite['label'] }}@if ($indemnite['nature']) <span class="badge text-bg-light">{{ __('ui.result.in_kind_badge') }}</span>@endif</th>
                            <td>{{ $indemnite['ir'] }}</td>
                            <td>{{ $indemnite['social'] }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-regle>

            <x-regle ancre="heures-sup" :regle="$regles['heures-sup']" :titre="__('ui.documentation.smig_title')">
                <table class="table table-sm mb-4">
                    <tbody>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.smig_hourly') }}</th>
                            <td class="fw-bold"><bdi dir="ltr">{{ $montant($payroll['smig']['horaire'], 2) }} MAD</bdi></td>
                        </tr>
                        <tr>
                            <th scope="row" class="fw-normal">{{ __('ui.documentation.smig_monthly', ['hours' => $payroll['smig']['heures_legales']]) }}</th>
                            <td class="fw-bold">{{ __('ui.documentation.per_month', ['amount' => $montant($payroll['smig']['mensuel'], 2)]) }}</td>
                        </tr>
                    </tbody>
                </table>
                <h3 class="h6 fw-bold">{{ __('ui.documentation.overtime_rates_title') }}</h3>
                <ul>
                    @foreach ($hs_labels as $label)
                    <li>{{ $label }}</li>
                    @endforeach
                </ul>
                <p class="small">{{ __('ui.documentation.hourly_rate_formula', ['hours' => $payroll['smig']['heures_legales']]) }}</p>
            </x-regle>

            {{-- Trajectoire des barèmes votés (#349) : page publique, aucune donnée de simulation. --}}
            <div class="section-card p-3 p-sm-4 mb-4">
                <x-trajectoire-ir :trajectoire="$trajectoire" id="trajectoire-ir" titre="h2" />
            </div>

            <section class="section-card p-4 text-center" aria-labelledby="regles-suite-titre">
                <h2 class="h4 fw-bold mb-2" id="regles-suite-titre">{{ __('ui.documentation.closing_title') }}</h2>
                <p class="mb-3">{{ __('ui.documentation.closing_text') }}</p>
                <div class="d-flex flex-wrap gap-3 justify-content-center align-items-center">
                    <a href="{{ route('calculator.index') }}" class="btn btn-brand btn-lg px-4 fw-semibold"><i class="bi bi-calculator me-2" aria-hidden="true"></i>{{ __('ui.home.simulate') }}</a>
                    <a href="https://github.com/Zakmaf/3omar/issues" target="_blank" rel="noopener" class="d-inline-flex align-items-center">{{ __('ui.documentation.closing_report') }}</a>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection

@push('head')
<style>
    .regles-intro { max-width: 46rem; }
    .regles-intro h1 { font-size: clamp(1.9rem, 4vw, 3rem); line-height: 1.15; text-wrap: balance; }
    .regles-acces { display: flex; flex-wrap: wrap; gap: .5rem; }
    @media (min-width: 992px) {
        .regles-acces { flex-direction: column; position: sticky; top: 1rem; }
    }
    .payroll-rules a { min-height: 44px; }
    .payroll-rules .card-body a, .payroll-rules .section-card a:not(.btn) { color: var(--g-600); }
    .payroll-rules summary { min-height: 44px; padding-block: .625rem; color: var(--g-600); }
    .payroll-rules table bdi { white-space: nowrap; }
    .regle-sources { display: flex; flex-wrap: wrap; align-items: center; column-gap: 1rem; margin-top: .75rem; padding-top: .5rem; border-top: 1px solid var(--hairline); }
    .regle-sources a { display: inline-flex; align-items: center; }
    @media (max-width: 575.98px) {
        .payroll-rules table { font-size: .875rem; }
        .payroll-rules table tr > * { padding-inline: .2rem; }
    }
    @media (max-width: 359.98px) { .payroll-rules table bdi { white-space: normal; } .payroll-rules table tr > * { overflow-wrap: anywhere; } }
</style>
@endpush

@push('scripts')
<script>
// Retour à la simulation de cet onglet (#58) : le lien reste local, rien n'est envoyé au serveur.
(() => {
    let simulation = null;
    try { simulation = sessionStorage.getItem('simulation'); } catch (e) {}
    if (!simulation?.startsWith('/calculateur?')) return;
    document.querySelectorAll('[data-lien-rubrique]').forEach(lien => {
        lien.href = simulation + new URL(lien.href).hash;
        lien.querySelector('span').textContent = @json(__('ui.documentation.back_to_simulation'));
    });
})();
</script>
@endpush
