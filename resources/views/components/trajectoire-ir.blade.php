{{--
    Trajectoire des barèmes IR déclarés (#349), réutilisable sur toute page
    publique (Règles de calcul). Aucune donnée de simulation : chaque
    montant vient des profils de config/payroll.php via
    ExercicesFiscaux::trajectoire(), aucune table chiffrée n'est recopiée ici.

    $trajectoire : sortie de ExercicesFiscaux::trajectoire()
    $id          : ancre de la section (lien « trajectoire » du calcul et du
                   résultat), par défaut trajectoire-ir
    $titre       : niveau du titre (h2 par défaut)

    Distinctions affichées : bulletin complet (exercice calculable) ou barème
    seul (2028 à 2031) ; tranches exprimées en revenu net imposable annuel ;
    réformes datées non modélisées (indemnités au 1er janvier 2030) ; autres
    paramètres inconnus et loi future pouvant modifier la trajectoire.

    Le tableau tient sur un écran de 320 px, sans défilement horizontal.
--}}
@props(['trajectoire', 'id' => 'trajectoire-ir', 'titre' => 'h2'])

@php
    $nombre = fn ($valeur) => number_format((float) $valeur, 0, ',', "\u{202F}");
    $taux = fn ($valeur) => rtrim(rtrim(number_format((float) $valeur * 100, 2, ',', ' '), '0'), ',');
    $annees = collect($trajectoire)->pluck('exercice');
    $reformes = collect($trajectoire)
        ->flatMap(fn (array $ligne) => array_map(fn (array $r) => $r + ['exercice' => $ligne['exercice']], $ligne['reformes_non_modelisees']))
        ->values();
@endphp

@once
@push('head')
<style>
    .trajectoire-ir-tranches {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
        gap: .15rem 1rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
</style>
@endpush
@endonce

<section {{ $attributes->class(['trajectoire-ir']) }} id="{{ $id }}" aria-labelledby="{{ $id }}-titre" data-trajectoire-ir>
    <{{ $titre }} class="h5 fw-bold mb-1" id="{{ $id }}-titre">{{ __('ui.trajectory.title', ['annee' => $annees->last()]) }}</{{ $titre }}>
    <p class="mb-3">{{ __('ui.trajectory.intro') }}</p>

    <table class="table table-sm mb-0">
        <caption class="visually-hidden">{{ __('ui.trajectory.caption') }}</caption>
        <thead>
            <tr>
                <th scope="col">{{ __('ui.trajectory.col_year') }}</th>
                <th scope="col">{{ __('ui.trajectory.col_brackets') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($trajectoire as $ligne)
            @php $derniere = count($ligne['tranches']) - 1; @endphp
            <tr data-trajectoire-annee="{{ $ligne['exercice'] }}" data-trajectoire-portee="{{ $ligne['portee'] }}">
                <th scope="row">
                    <time datetime="{{ $ligne['date_effet'] }}">{{ $ligne['exercice'] }}</time>
                    <span class="d-block small fw-normal text-tone-muted">{{ __('ui.trajectory.scope_'.$ligne['portee']) }}</span>
                </th>
                <td>
                    <ul class="trajectoire-ir-tranches">
                        @foreach ($ligne['tranches'] as $i => $tranche)
                        <li>
                            @if ($i === $derniere || $tranche['max'] === null)
                            {{ __('ui.trajectory.bracket_above', ['rate' => $taux($tranche['taux']), 'min' => $nombre($ligne['tranches'][$i - 1]['max'] ?? $tranche['min'])]) }}
                            @elseif ($i === 0)
                            {{ __('ui.trajectory.bracket_upto', ['rate' => $taux($tranche['taux']), 'max' => $nombre($tranche['max'])]) }}
                            @else
                            {{ __('ui.trajectory.bracket_range', ['rate' => $taux($tranche['taux']), 'min' => $nombre($ligne['tranches'][$i - 1]['max']), 'max' => $nombre($tranche['max'])]) }}
                            @endif
                        </li>
                        @endforeach
                    </ul>
                    <span class="d-block small text-tone-muted mt-1" lang="fr" dir="ltr">{{ $ligne['reference_ir'] }}</span>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <ul class="small mt-3 mb-0 text-tone-muted">
        <li>{{ __('ui.trajectory.note_threshold') }}</li>
        <li>{{ __('ui.trajectory.note_scope', ['exercice' => $annees->first()]) }}</li>
        @foreach ($reformes as $reforme)
        <li data-trajectoire-reforme="{{ $reforme['cle'] }}">
            {{ __('ui.trajectory.reform_'.$reforme['cle'], ['date' => \Illuminate\Support\Carbon::parse($reforme['date_effet'])->format('d/m/Y')]) }}
            <span lang="fr" dir="ltr">{{ $reforme['reference'] }}</span>
        </li>
        @endforeach
    </ul>
</section>
