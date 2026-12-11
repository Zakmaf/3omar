{{--
    Trajectoire des barèmes IR déclarés (#349), réutilisable sur toute page
    publique (Fiabilité, page de gain). Aucune donnée de simulation : chaque
    montant vient des profils de config/payroll.php via
    ExercicesFiscaux::trajectoire(), aucune table chiffrée n'est recopiée ici.

    $trajectoire : sortie de ExercicesFiscaux::trajectoire()
    $id          : ancre de la section (lien « trajectoire » du calcul et du
                   résultat), par défaut trajectoire-ir
    $titre       : niveau du titre (h2 par défaut)

    Distinctions affichées : bulletin complet (exercice calculable) ou barème
    seul (2028 à 2031) ; seuil exonéré exprimé en revenu net imposable annuel ;
    réformes datées non modélisées (indemnités au 1er janvier 2030) ; autres
    paramètres inconnus et loi future pouvant modifier la trajectoire.

    Accessibilité : tableau avec légende et en-têtes, zone défilante
    focalisable au clavier (tabindex, role=region nommée) pour les écrans
    étroits ; montants et années isolés en LTR dans les pages RTL.
--}}
@props(['trajectoire', 'id' => 'trajectoire-ir', 'titre' => 'h2'])

@php
    $nombre = fn ($valeur) => number_format((float) $valeur, 0, ',', "\u{202F}");
    $taux = fn ($valeur) => rtrim(rtrim(number_format((float) $valeur * 100, 2, ',', ' '), '0'), ',');
    $reformes = collect($trajectoire)
        ->flatMap(fn (array $ligne) => array_map(fn (array $r) => $r + ['exercice' => $ligne['exercice']], $ligne['reformes_non_modelisees']))
        ->values();
@endphp

@once
@push('head')
<style>
    .trajectoire-ir-scroll {
        overflow-x: auto;
    }

    .trajectoire-ir-scroll:focus-visible {
        outline: 2px solid var(--s-info);
        outline-offset: 2px;
    }

    .trajectoire-ir-table {
        min-width: 40rem;
    }

    .trajectoire-ir-table th,
    .trajectoire-ir-table td {
        vertical-align: top;
    }

    .trajectoire-ir-num {
        direction: ltr;
        unicode-bidi: isolate;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .trajectoire-ir-tranches {
        margin: 0;
        padding-inline-start: 1rem;
    }

    @media print {
        .trajectoire-ir-scroll {
            overflow: visible;
        }
    }
</style>
@endpush
@endonce

<section {{ $attributes->class(['trajectoire-ir']) }} id="{{ $id }}" aria-labelledby="{{ $id }}-titre" data-trajectoire-ir>
    <{{ $titre }} class="h6 fw-bold mb-1" id="{{ $id }}-titre">{{ __('ui.trajectory.title') }}</{{ $titre }}>
    <p class="small mb-3" style="color:var(--ink-2)">{{ __('ui.trajectory.intro') }}</p>

    <div class="trajectoire-ir-scroll" tabindex="0" role="region" aria-labelledby="{{ $id }}-titre" data-table-scroll>
        <table class="table table-sm trajectoire-ir-table mb-0">
            <caption class="visually-hidden">{{ __('ui.trajectory.caption') }}</caption>
            <thead>
                <tr>
                    <th scope="col">{{ __('ui.trajectory.col_year') }}</th>
                    <th scope="col">{{ __('ui.trajectory.col_effective') }}</th>
                    <th scope="col">{{ __('ui.trajectory.col_scope') }}</th>
                    <th scope="col">{{ __('ui.trajectory.col_threshold') }}</th>
                    <th scope="col">{{ __('ui.trajectory.col_brackets') }}</th>
                    <th scope="col">{{ __('ui.trajectory.col_reference') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($trajectoire as $ligne)
                @php $derniere = count($ligne['tranches']) - 1; @endphp
                <tr data-trajectoire-annee="{{ $ligne['exercice'] }}" data-trajectoire-portee="{{ $ligne['portee'] }}">
                    <th scope="row"><span class="trajectoire-ir-num">{{ $ligne['exercice'] }}</span><br><span class="small fw-normal" style="color:var(--ink-2)">{{ __('ui.fiscal_year.status_'.$ligne['statut']) }}</span></th>
                    <td>
                        @if ($ligne['date_effet'])
                        <time datetime="{{ $ligne['date_effet'] }}" class="trajectoire-ir-num">{{ $ligne['date_effet'] }}</time>
                        @endif
                    </td>
                    <td class="small">{{ __('ui.trajectory.scope_'.$ligne['portee']) }}</td>
                    <td>
                        @if ($ligne['seuil_exonere'] !== null)
                        <span class="trajectoire-ir-num" data-trajectoire-seuil="{{ $ligne['seuil_exonere'] }}">{{ $nombre($ligne['seuil_exonere']) }}</span> <span class="small">{{ __('ui.trajectory.unit_mad_year') }}</span>
                        @endif
                    </td>
                    <td class="small">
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
                    </td>
                    <td class="small" lang="fr">{{ $ligne['reference_ir'] }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <ul class="small mt-3 mb-0" style="color:var(--ink-2)">
        <li>{{ __('ui.trajectory.note_threshold') }}</li>
        <li>{{ __('ui.trajectory.note_scope') }}</li>
        @foreach ($reformes as $reforme)
        <li data-trajectoire-reforme="{{ $reforme['cle'] }}">
            {{ __('ui.trajectory.reform_'.$reforme['cle'], ['date' => $reforme['date_effet']]) }}
            <span lang="fr" dir="ltr">{{ $reforme['reference'] }}</span>
        </li>
        @endforeach
        <li>{{ __('ui.trajectory.note_future_law') }}</li>
    </ul>
</section>
