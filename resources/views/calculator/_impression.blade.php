{{-- Gabarit d'impression (#211, #49) : seul contenu imprimé de la page résultat. Aucun
     lien vers la simulation : le papier ne transmet que ce qu'il affiche. L'en-tête et le
     pied de tableau se répètent sur chaque page. --}}
@php
    $lignes = app(\App\Services\BulletinImprime::class)->lignes($r);
    $personnes = $r['nb_personnes'];
    $langueDate = str_replace('-', '_', config('app.supported_locales.'.app()->getLocale().'.intl'));
    $tauxImprime = fn (?float $taux) => $taux === null ? '' : rtrim(rtrim(number_format($taux * 100, 2, ',', ' '), '0'), ',').' %';
    $categorie = ['journaliste' => 'category_journalist', 'artiste' => 'category_artist'][$r['input']['type_frais_pro'] ?? ''] ?? 'category_common';
@endphp
<div class="impression" data-impression>
    <table class="impression-page">
        <thead><tr><td>
            <div class="impression-entete">
                <img src="{{ asset('img/logo_header_400x100.png') }}" alt="3omar" width="120" height="30">
                <div>
                    <strong>{{ __('ui.print.title') }}</strong> · <span class="num">3omar.ma</span><br>
                    {{ __('ui.print.generated', ['date' => now()->locale($langueDate)->isoFormat('LL')]) }} · {{ __('ui.print.period') }}<br>
                    {{ __('ui.fiscal_year.label') }} <span class="num">{{ $r['exercice'] }}</span> · {{ __('ui.fiscal_year.status_'.data_get($r, 'reference_fiscale.statut')) }} · <bdi>{{ data_get($r, 'reference_fiscale.source.texte') }}</bdi>
                </div>
            </div>
        </td></tr></thead>
        <tfoot><tr><td>
            <div class="impression-pied"><strong>{{ __('ui.print.disclaimer') }}</strong> · <span class="num">3omar.ma</span></div>
        </td></tr></tfoot>
        <tbody><tr><td>
            <ul class="impression-hypotheses">
                <li>{{ __(($r['mode'] ?? 'gross_to_net') === 'net_to_gross' ? 'ui.print.mode_net' : 'ui.print.mode_gross') }}@isset($r['resolution_net']) {{ __('ui.result.net_target') }} : {{ $money($r['resolution_net']['net_cible']) }}@endisset</li>
                <li>{{ trans_choice('ui.print.dependents', $personnes, ['count' => $personnes]) }} · {{ __('ui.calculator.'.$categorie) }} · {{ __('ui.print.days', ['days' => $r['jours_travailles']]) }}</li>
                <li>{{ $chargesInconnues === [] ? __('ui.print.nothing_unknown') : __('ui.result.employer_cost_missing_intro').' '.implode(__('ui.comparison.list_separator'), array_map(fn ($champ) => __($posteEmployeur[$champ]['label']), $chargesInconnues)) }}</li>
            </ul>

            <table class="impression-lignes" data-impression-bulletin>
                <thead><tr><th scope="col">{{ __('ui.result.detail_col_item') }}</th><th scope="col">{{ __('ui.print.col_base') }}</th><th scope="col">{{ __('ui.result.detail_col_rate') }}</th><th scope="col">{{ __('ui.print.col_amount') }}</th></tr></thead>
                <tbody>
                    @foreach (['gains' => '', 'cotisations' => '− ', 'impot' => '− ', 'retenues' => '− '] as $groupe => $signe)
                    @foreach ($lignes[$groupe] as $ligne)
                    <tr data-ligne="{{ $groupe }}">
                        <td>{{ $ligne['label'] }}@isset($ligne['soumis']) <small>{{ $transNum('ui.result.allowance_split', array_map($fmt, $ligne['soumis'])) }}</small>@endisset</td>
                        <td>@if ($ligne['base'] !== null)<span class="num">{{ $fmt($ligne['base']) }}</span>@endif</td>
                        <td><span class="num">{{ $tauxImprime($ligne['taux']) }}</span></td>
                        <td><span class="num">{{ $signe.$fmt($ligne['montant']) }}</span></td>
                    </tr>
                    @endforeach
                    @if ($groupe === 'gains')
                    <tr class="impression-total"><td colspan="3">{{ __('ui.print.gross_total') }}</td><td><span class="num">{{ $fmt($r['salaire_brut_total']) }}</span></td></tr>
                    @endif
                    @if ($groupe === 'cotisations')
                    <tr class="impression-calcul"><td colspan="4">{{ $transNum('ui.print.tax_steps', [
                        'sbi' => $fmt($r['sbi']), 'fees' => $fmt($r['frais_pro']), 'rni' => $fmt($r['rni']),
                        'gross_tax' => $fmt($r['ir_mensuel_brut']), 'family' => $fmt($r['charges_famille']),
                    ]) }}</td></tr>
                    @endif
                    @endforeach
                    <tr class="impression-total impression-net"><td colspan="3">{{ __('ui.result.net_to_pay') }}</td><td><span class="num">{{ $fmt($r['salaire_net']) }}</span></td></tr>
                </tbody>
            </table>

            <table class="impression-lignes" data-impression-employeur>
                <thead><tr><th scope="col" colspan="3">{{ __('ui.result.flow_employer_title') }}@if ($coutPartiel) ({{ __('ui.result.employer_cost_incomplete_badge') }})@endif</th><th scope="col">{{ __('ui.print.col_amount') }}</th></tr></thead>
                <tbody>
                    @foreach ($lignes['employeur'] as $ligne)
                    <tr data-ligne="employeur">
                        <td>{{ $ligne['label'] }}</td>
                        <td>@if ($ligne['base'] !== null)<span class="num">{{ $fmt($ligne['base']) }}</span>@endif</td>
                        <td><span class="num">{{ $tauxImprime($ligne['taux']) }}</span></td>
                        <td>@if ($ligne['montant'] === null){{ __('ui.result.not_provided') }}@else<span class="num">{{ $fmt($ligne['montant']) }}</span>@endif</td>
                    </tr>
                    @endforeach
                    <tr class="impression-total"><td colspan="3">{{ __('ui.result.total_employer_cost_line') }}</td><td>@if ($coutPartiel){{ __('ui.result.employer_cost_at_least') }} @endif<span class="num">{{ $fmt($r['cout_total_employeur']) }}</span></td></tr>
                </tbody>
            </table>

            @foreach (['warnings_title' => $reglementaires, 'checks_title' => $verifications, 'assumptions_title' => $hypotheses] as $titre => $messages)
            @if ($messages !== [])
            <div class="impression-messages">
                <strong>{{ __('ui.result.'.$titre) }}</strong>
                <ul>@foreach ($messages as $message)<li>{{ $message }}</li>@endforeach</ul>
            </div>
            @endif
            @endforeach
        </td></tr></tbody>
    </table>
</div>
