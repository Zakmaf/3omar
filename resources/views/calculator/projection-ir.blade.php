@push('head')
<style>
    #projection-ir { scroll-margin-block-start: 5rem; }
    .projection-grille {
        display: grid;
        gap: 1rem;
        grid-template-columns: minmax(0, 1fr);
    }
    @media (min-width: 992px) {
        .projection-grille { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); }
    }
    .projection-annee {
        display: grid;
        grid-template-columns: auto auto 1fr;
        column-gap: .6rem;
        align-items: center;
        min-height: 44px;
        padding: .3rem .5rem;
        cursor: pointer;
        border-radius: var(--radius-sm);
    }
    .projection-annee input { accent-color: var(--g-600); }
    .projection-annee bdi:last-of-type { justify-self: end; }
    .projection-annee:hover,
    .projection-annee:has(:checked) { background: var(--s-succ-bg); }
    .projection-annee:focus-within { outline: 2px solid var(--s-info); }
    .projection-barre {
        grid-column: 2 / -1;
        height: .45rem;
        background: var(--hairline);
        border-radius: 1rem;
    }
    .projection-barre::before {
        content: "";
        display: block;
        width: calc(100% * var(--ir) / var(--ir-max));
        height: 100%;
        background: var(--s-tax);
        border-radius: inherit;
    }
    .projection-annee:not(:has(:checked)) + .projection-net { display: none; }
    .projection-table :is(td, th) { padding-block: .6rem; }
    @media (max-width: 575.98px) {
        .projection-table { font-size: .8125rem; }
        .projection-table :is(td, th) { padding-inline: .15rem; }
    }
</style>
@endpush

<section id="projection-ir" tabindex="-1" class="result-section" data-result-section="projection-ir" aria-labelledby="projection-titre">
    <h2 id="projection-titre" class="h4 result-section-title mb-2">
        {{ $texteIr('projection.detail', ['reference' => $r['exercice'], 'fin' => $finIr]) }}
    </h2>
    <p class="result-muted">{{ __('projection.hypothese') }}</p>

    <div class="projection-grille">
        <fieldset class="section-card p-3">
            <legend class="h6 fw-bold mb-1">{{ __('projection.graphique') }}</legend>
            <p class="small result-muted mb-2">{{ __('projection.choix') }}</p>
            <div class="d-flex flex-column" style="--ir-max:{{ $r['ir_net'] ?: 1 }}">
                @foreach ($lignesIr as $annee => $ligne)
                <label class="projection-annee">
                    <input type="radio" name="projection-annee" value="{{ $annee }}" autocomplete="off"
                           aria-describedby="projection-net-{{ $annee }}" @checked($annee === ($premierIr ?? $finIr))>
                    <bdi dir="ltr" class="num fw-semibold">{{ $annee }}</bdi>
                    <bdi dir="ltr" class="num">{{ $montantIr($ligne['ir_mensuel']) }}</bdi>
                    <span class="projection-barre" style="--ir:{{ $ligne['ir_mensuel'] }}" aria-hidden="true"></span>
                </label>
                <p id="projection-net-{{ $annee }}" class="projection-net order-last bg-soft-succ rounded-3 p-2 mt-2 mb-0">
                    <span class="small d-block">{{ $texteIr('projection.net', ['annee' => $annee]) }}</span>
                    <strong class="text-tone-brand-ink"><bdi dir="ltr" class="num">{{ $montantIr($ligne['net_indicatif']) }}</bdi> {{ __('ui.result.unit_mad_month_label') }}</strong>
                </p>
                @endforeach
            </div>
        </fieldset>

        <div class="section-card p-2 p-sm-3">
            <div class="result-table-scroll" data-table-scroll tabindex="0" role="region" aria-labelledby="projection-legende">
                <table class="table table-sm projection-table caption-top text-end mb-0">
                    <caption id="projection-legende" class="text-start fw-bold text-tone-ink pt-0">{{ $texteIr('projection.tableau', ['reference' => $r['exercice']]) }}</caption>
                    <thead class="table-light">
                        <tr>
                            <th scope="col" class="text-start">{{ __('projection.annee') }}</th>
                            <th scope="col">{{ __('projection.ir') }} <span class="d-block fw-normal">{{ __('ui.result.unit_mad_month_label') }}</span></th>
                            <th scope="col">{{ __('projection.economie') }} <span class="d-block fw-normal">{{ __('ui.result.unit_mad_month_label') }}</span></th>
                            <th scope="col">{{ __('projection.economie') }} <span class="d-block fw-normal">{{ __('ui.result.unit_mad_year_label') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lignesIr as $annee => $ligne)
                        <tr data-projection-ir-annee="{{ $annee }}">
                            <th scope="row" class="text-start"><bdi dir="ltr" class="num">{{ $annee }}</bdi></th>
                            <td data-ir-mensuel><bdi dir="ltr" class="num">{{ $montantIr($ligne['ir_mensuel']) }}</bdi></td>
                            <td data-gain-mensuel><bdi dir="ltr" class="num fw-semibold text-tone-brand-ink">{{ $montantIr($ligne['gain_mensuel']) }}</bdi></td>
                            <td data-gain-annuel><bdi dir="ltr" class="num">{{ $montantIr($ligne['gain_annuel']) }}</bdi></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="small result-muted mt-2 mb-0">{{ __('projection.arrondi') }}</p>
        </div>
    </div>

    <p class="small result-muted mt-3 mb-0">
        {{ __('projection.limites') }}
        @if ($projectionIr['reforme_indemnites'] !== null)
            {{ $texteIr('projection.indemnites', ['annee' => $projectionIr['reforme_indemnites']]) }}
        @endif
    </p>
</section>
