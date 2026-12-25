@extends('layouts.app')

@section('title', __('ui.page_meta.trust.title').' | 3omar')
@section('meta_description', __('ui.page_meta.trust.description'))

@section('content')
<div class="container">

    {{-- Page header --}}
    <div class="row justify-content-center mb-5">
        <div class="col-lg-8 text-center">
            <div class="eyebrow mb-2">{{ __('ui.trust.eyebrow') }}</div>
            <h1 class="display-5 fw-bold mb-3" style="letter-spacing:-0.03em">{{ __('ui.trust.title') }}</h1>
            <p class="lead mb-0 text-tone-muted" style="max-width:38rem;margin-inline:auto">{{ __('ui.trust.intro') }}</p>
        </div>
    </div>

    <div class="row g-4">

        {{-- Main column --}}
        <div class="col-lg-8">

            {{-- Privacy section --}}
            <section class="section-card p-4 p-lg-5 mb-4" aria-labelledby="trust-privacy-title">
                <div class="d-flex align-items-start gap-3 mb-3">
                    <span style="font-size:2rem;line-height:1" aria-hidden="true"><i class="bi bi-shield-check text-tone-succ" aria-hidden="true"></i></span>
                    <div>
                        <h2 class="h4 fw-bold mb-1" id="trust-privacy-title">{{ __('ui.trust.privacy_title') }}</h2>
                        <p class="mb-0 text-tone-muted">{{ __('ui.trust.privacy_intro') }}</p>
                    </div>
                </div>
                <div class="row g-3 mt-2">
                    {{-- Inventaire factuel (#300) : icône neutre, pas une coche de garantie --}}
                    @foreach (__('ui.trust.privacy_points') as $point)
                    <div class="col-sm-6">
                        <div class="d-flex gap-2">
                            <i class="bi bi-info-circle flex-shrink-0 mt-1 text-tone-muted" aria-hidden="true"></i>
                            <span>{{ $point }}</span>
                        </div>
                    </div>
                    @endforeach
                </div>
            </section>

            {{-- Open Source section --}}
            <section class="section-card p-4 p-lg-5 mb-4" aria-labelledby="trust-oss-title">
                <div class="d-flex align-items-start gap-3 mb-3">
                    <span style="font-size:2rem;line-height:1" aria-hidden="true"><i class="bi bi-github text-tone-ink" aria-hidden="true"></i></span>
                    <div>
                        <h2 class="h4 fw-bold mb-1" id="trust-oss-title">{{ __('ui.trust.oss_title') }}</h2>
                        <p class="mb-0 text-tone-muted">{{ __('ui.trust.oss_intro') }}</p>
                    </div>
                </div>
                <div class="row g-3 mt-2">
                    @foreach (__('ui.trust.oss_points') as $point)
                    <div class="col-sm-6">
                        <div class="d-flex gap-2">
                            <i class="bi bi-check-circle-fill flex-shrink-0 mt-1 text-tone-succ" aria-hidden="true"></i>
                            <span>{{ $point }}</span>
                        </div>
                    </div>
                    @endforeach
                </div>
                <div class="mt-4 d-flex flex-wrap gap-3">
                    <a href="https://github.com/Zakmaf/3omar" target="_blank" rel="noopener"
                       class="btn btn-line fw-semibold text-tone-ink">
                        <i class="bi bi-github me-2" aria-hidden="true"></i>{{ __('ui.trust.oss_github_cta') }}
                    </a>
                    <a href="https://github.com/Zakmaf/3omar/blob/main/LICENSE" target="_blank" rel="noopener"
                       class="btn btn-line fw-semibold text-tone-ink">
                        <i class="bi bi-file-text me-2" aria-hidden="true"></i>{{ __('ui.trust.oss_license_cta') }}
                    </a>
                    <a href="https://github.com/Zakmaf/3omar/blob/main/SECURITY.md" target="_blank" rel="noopener"
                       class="btn btn-line fw-semibold text-tone-ink">
                        <i class="bi bi-shield-lock me-2" aria-hidden="true"></i>{{ __('ui.trust.oss_security_cta') }}
                    </a>
                </div>
            </section>

            {{-- Limitations section --}}
            <section class="section-card p-4 p-lg-5 mb-4" aria-labelledby="trust-limits-title">
                <div class="d-flex align-items-start gap-3 mb-3">
                    <span style="font-size:2rem;line-height:1" aria-hidden="true"><i class="bi bi-exclamation-triangle text-tone-warn" aria-hidden="true"></i></span>
                    <div>
                        <h2 class="h4 fw-bold mb-1" id="trust-limits-title">{{ __('ui.trust.limits_title') }}</h2>
                        <p class="mb-0 text-tone-muted">{{ __('ui.trust.limits_intro') }}</p>
                        <p class="mb-0 mt-2 fw-semibold text-tone-ink">{{ __('ui.trust.official_payslip_notice') }}</p>
                    </div>
                </div>
                <ul class="mb-0 mt-3 text-tone-muted">
                    @foreach (__('ui.trust.limits_list', ['exercice' => app(\App\Services\ExercicesFiscaux::class)->defaut()]) as $limit)
                    <li class="mb-2">{{ $limit }}</li>
                    @endforeach
                </ul>
                <div class="mt-4 p-3 rounded-3 bg-soft-warn" style="border:1px solid color-mix(in srgb, var(--s-warn) 30%, transparent)">
                    <p class="mb-0 small"><i class="bi bi-exclamation-triangle-fill me-2 text-tone-warn" aria-hidden="true"></i>{{ __('ui.trust.limits_disclaimer') }}</p>
                </div>
                <div class="mt-3">
                    <a href="https://github.com/Zakmaf/3omar/issues/new" target="_blank" rel="noopener"
                       class="small fw-semibold text-decoration-none text-tone-link">
                        <i class="bi bi-bug me-1" aria-hidden="true"></i>{{ __('ui.trust.report_error_cta') }}
                    </a>
                </div>
            </section>

            {{-- Reliability Matrix --}}
            <section class="section-card overflow-hidden mb-4" aria-labelledby="trust-matrix-title">
                <div class="p-4 p-lg-5 pb-3">
                    <div class="eyebrow mb-1">{{ __('ui.trust.matrix_eyebrow') }}</div>
                    <h2 class="h4 fw-bold mb-1" id="trust-matrix-title">{{ __('ui.trust.matrix_title') }}</h2>
                    <p class="mb-0 text-tone-muted">{{ __('ui.trust.matrix_intro') }}</p>
                </div>
                <div class="table-responsive" tabindex="0" role="region" aria-labelledby="trust-matrix-title" data-table-scroll>
                    <table class="table table-sm mb-0" style="min-width:600px" aria-labelledby="trust-matrix-title">
                        <thead class="table-light">
                            <tr>
                                <th class="px-4 py-2" style="width:30%">{{ __('ui.trust.matrix_col_rule') }}</th>
                                <th class="px-3 py-2" style="width:20%">{{ __('ui.trust.matrix_col_value') }}</th>
                                <th class="px-3 py-2" style="width:15%">{{ __('ui.trust.matrix_col_source') }}</th>
                                <th class="px-3 py-2 text-center" style="width:15%">{{ __('ui.trust.matrix_col_checked') }}</th>
                                <th class="px-3 py-2 text-center" style="width:10%">{{ __('ui.trust.matrix_col_confidence') }}</th>
                                <th class="px-3 py-2 text-center" style="width:10%">{{ __('ui.trust.matrix_col_coverage') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($matrix as $row)
                            <tr @if (isset($row['exercice'])) data-matrice-ligne="{{ $row['ligne'] }}" data-matrice-exercice="{{ $row['exercice'] }}" data-matrice-statut="{{ $row['statut'] }}" @endif>
                                <th scope="row" class="px-4 py-2 fw-semibold">
                                    {{ $row['rule'] }}
                                    @if (isset($row['exercice']))
                                    <span class="d-block small fw-normal text-tone-muted">
                                        <i class="bi bi-exclamation-triangle-fill me-1 text-tone-warn" aria-hidden="true"></i>{{ $row['statut_libelle'] }}
                                    </span>
                                    @endif
                                </th>
                                <td class="px-3 py-2 small font-code">{{ $row['taux'] }}<br><span class="text-muted">{{ $row['plafond'] }}</span></td>
                                <td class="px-3 py-2 small">
                                    <span class="badge-legal">{{ $row['source'] }}</span>
                                </td>
                                <td class="px-3 py-2 text-center small font-code text-tone-muted">{{ $row['derniere_verification'] }}</td>
                                <td class="px-3 py-2 text-center">
                                    @if($row['confiance'] === 'high')
                                        <span class="badge rounded-pill bg-soft-succ text-tone-succ" style="border:1px solid currentColor">
                                            <i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>{{ __('ui.trust.confidence_high') }}
                                        </span>
                                    @elseif($row['confiance'] === 'medium')
                                        <span class="badge rounded-pill bg-soft-warn text-tone-warn-ink" style="border:1px solid currentColor">
                                            <i class="bi bi-dash-circle-fill me-1" aria-hidden="true"></i>{{ __('ui.trust.confidence_medium') }}
                                        </span>
                                    @else
                                        <span class="badge rounded-pill bg-soft-tax text-tone-tax" style="border:1px solid currentColor">
                                            <i class="bi bi-x-circle-fill me-1" aria-hidden="true"></i>{{ __('ui.trust.confidence_low') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-center">
                                    @if($row['couverture'] === 'full')
                                        <i class="bi bi-circle-fill text-tone-succ" style="font-size:.55rem" title="{{ __('ui.trust.coverage_full') }}" role="img" aria-label="{{ __('ui.trust.coverage_full') }}"></i>
                                    @else
                                        <i class="bi bi-circle-half text-tone-warn" style="font-size:.55rem" title="{{ __('ui.trust.coverage_partial') }}" role="img" aria-label="{{ __('ui.trust.coverage_partial') }}"></i>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-4 small text-tone-muted">
                    <span class="me-4"><i class="bi bi-circle-fill me-1 text-tone-succ" style="font-size:.55rem" aria-hidden="true"></i>{{ __('ui.trust.coverage_full') }}</span>
                    <span class="me-4"><i class="bi bi-circle-half me-1 text-tone-warn" style="font-size:.55rem" aria-hidden="true"></i>{{ __('ui.trust.coverage_partial') }}</span>
                    <span class="me-4"><i class="bi bi-check-circle-fill me-1 text-tone-succ" aria-hidden="true"></i>{{ __('ui.trust.confidence_high') }}</span>
                    <span><i class="bi bi-dash-circle-fill me-1 text-tone-warn" aria-hidden="true"></i>{{ __('ui.trust.confidence_medium') }}</span>
                </div>

                {{-- Exercices fiscaux déclarés : profil en vigueur et projets datés (#281) --}}
                <div class="px-4 px-lg-5 pb-4 pb-lg-5" id="trust-fiscal-years">
                    <h3 class="h6 fw-bold mb-1 font-display">{{ __('ui.fiscal_year.trust_title') }}</h3>
                    <p class="small mb-3 text-tone-muted">{{ __('ui.fiscal_year.trust_intro', ['exercice' => app(\App\Services\ExercicesFiscaux::class)->defaut()]) }}</p>
                    <ul class="list-unstyled row g-2 mb-0">
                        @foreach ($exercices as $profil)
                        <li class="col-md-6">
                            <x-fiscal-provenance :exercice="$profil['exercice']" :reference="$profil['reference']" />
                            @unless ($profil['calculable'])
                            <p class="small mb-0 mt-1 text-tone-muted">{{ __('ui.fiscal_year.not_calculable_note') }}</p>
                            @endunless
                            {{-- Frais professionnels proposés par un projet calculable (#282) --}}
                            @if ($profil['frais_pro_projet'])
                            <p class="small mb-0 mt-1 text-tone-muted">
                                {{ __('ui.fiscal_year.pro_fees_project', ['rate' => $profil['frais_pro_projet']['rate'], 'cap' => $profil['frais_pro_projet']['cap']]) }}
                                <span lang="fr" dir="ltr">{{ $profil['frais_pro_projet']['reference'] }}</span>
                            </p>
                            @endif
                        </li>
                        @endforeach
                    </ul>
                    {{-- #350 : ce qui est couvert et ce qui ne l'est pas. --}}
                    <p class="small mt-3 mb-0 text-tone-muted" data-limite-retraite>{{ __('ui.fiscal_year.retirement_limit') }}</p>
                </div>
            </section>

            {{-- Trajectoire des barèmes votés (#349) : page publique, aucune donnée de simulation. --}}
            <div class="section-card p-4 p-lg-5 mb-4">
                <x-trajectoire-ir :trajectoire="$trajectoire" id="trajectoire-ir" titre="h2" />
            </div>

        </div>

        {{-- Sidebar --}}
        <div class="col-lg-4 d-none d-lg-block">

            {{-- Quick nav --}}
            <div class="section-card p-4 mb-4 position-sticky" style="top:1.5rem">
                <h3 class="h6 fw-bold mb-3 font-display">{{ __('ui.trust.sidebar_nav_title') }}</h3>
                <ul class="list-unstyled small mb-4">
                    <li class="mb-2">
                        <a href="#trust-privacy-title" class="text-tone-link text-decoration-none">
                            <i class="bi bi-shield-check me-2" aria-hidden="true"></i>{{ __('ui.trust.privacy_title') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="#trust-oss-title" class="text-tone-link text-decoration-none">
                            <i class="bi bi-github me-2" aria-hidden="true"></i>{{ __('ui.trust.oss_title') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="#trust-limits-title" class="text-tone-link text-decoration-none">
                            <i class="bi bi-exclamation-triangle me-2" aria-hidden="true"></i>{{ __('ui.trust.limits_title') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="#trust-matrix-title" class="text-tone-link text-decoration-none">
                            <i class="bi bi-table me-2" aria-hidden="true"></i>{{ __('ui.trust.matrix_title') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="#trajectoire-ir" class="text-tone-link text-decoration-none">
                            <i class="bi bi-graph-down me-2" aria-hidden="true"></i>{{ __('ui.trajectory.title') }}
                        </a>
                    </li>
                </ul>

                <hr style="border-color:var(--hairline)">

                <h3 class="h6 fw-bold mb-3 mt-3 font-display">{{ __('ui.trust.sidebar_links_title') }}</h3>
                <ul class="list-unstyled small mb-0">
                    <li class="mb-2">
                        <a href="{{ route('calculator.index') }}" class="text-tone-link text-decoration-none">
                            <i class="bi bi-calculator me-2" aria-hidden="true"></i>{{ __('ui.nav.calculator') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="{{ route('documentation') }}" class="text-tone-link text-decoration-none">
                            <i class="bi bi-journal-text me-2" aria-hidden="true"></i>{{ __('ui.nav.documentation') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="{{ route('api.documentation') }}" class="text-tone-link text-decoration-none">
                            <i class="bi bi-braces me-2" aria-hidden="true"></i>{{ __('ui.nav.api') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="https://github.com/Zakmaf/3omar" target="_blank" rel="noopener" class="text-tone-link text-decoration-none">
                            <i class="bi bi-github me-2" aria-hidden="true"></i>{{ __('ui.footer.source') }}
                        </a>
                    </li>
                    <li class="mb-2">
                        <a href="https://github.com/Zakmaf/3omar/blob/main/SECURITY.md" target="_blank" rel="noopener" class="text-tone-link text-decoration-none">
                            <i class="bi bi-shield-lock me-2" aria-hidden="true"></i>{{ __('ui.trust.oss_security_cta') }}
                        </a>
                    </li>
                    <li class="mb-0">
                        <a href="https://github.com/Zakmaf/3omar/issues" target="_blank" rel="noopener" class="text-tone-link text-decoration-none">
                            <i class="bi bi-bug me-2" aria-hidden="true"></i>{{ __('ui.footer.report') }}
                        </a>
                    </li>
                </ul>
            </div>

        </div>
    </div>

    {{-- Bottom CTA --}}
    <section class="text-center my-5 py-4" aria-labelledby="trust-cta-title">
        <h2 id="trust-cta-title" class="h4 fw-bold mb-2">{{ __('ui.trust.cta_title') }}</h2>
        <p class="mb-4 text-tone-muted">{{ __('ui.trust.cta_text') }}</p>
        <div class="d-flex flex-wrap gap-3 justify-content-center">
            <a href="{{ route('calculator.index') }}" class="btn btn-brand btn-lg px-5 fw-semibold">
                <i class="bi bi-calculator me-2" aria-hidden="true"></i>{{ __('ui.home.simulate') }}
            </a>
            <a href="{{ route('documentation') }}" class="btn btn-brand-outline btn-lg px-4 fw-semibold">
                <i class="bi bi-journal-text me-2" aria-hidden="true"></i>{{ __('ui.home.rules') }}
            </a>
        </div>
    </section>

</div>
@endsection
