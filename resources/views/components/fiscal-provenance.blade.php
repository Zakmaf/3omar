{{--
    Provenance fiscale d'un exercice (#281), commune au résultat, à la
    comparaison et à la page Fiabilité.

    $exercice  : exercice appliqué (ou décrit)
    $reference : métadonnées brutes du profil, telles qu'exposées par le moteur
                 (reference_fiscale) ou par ExercicesFiscaux::referenceFiscale().

    Les textes source et références juridiques sont lus dans config/payroll.php
    et restent en français, langue des textes officiels cités (lang="fr").
    Aucun taux ni barème n'est affiché ici.

    Trois informations distinctes (#349, #351) : le statut de la source (en
    vigueur, adopté par le Parlement, projet), la version et la date du texte
    source (adoption ou dépôt), et la date d'effet de l'exercice (clé publique
    date_effet_projetee). Aucun numéro ni date de Bulletin officiel n'est
    affiché tant que le profil n'en déclare pas.

    Texte adopté (revue de la PR 352) : la date du texte transmis, dont le PDF
    lié est la copie conforme (date_texte_transmis), et la date du vote final
    (date_adoption) sont deux lignes distinctes ; le vote final porte ses
    propres liens officiels (url_adoption, url_rapport_adoption), distincts du
    PDF. Tous les liens externes s'ouvrent sans référent : la page hôte peut
    porter un payload de simulation.
--}}
@props(['exercice', 'reference'])

@php
    $statut = (string) data_get($reference, 'statut', '');
    $source = (array) data_get($reference, 'source', []);
    $reserve = match ($statut) {
        'projet' => 'ui.fiscal_year.project_reserve',
        'adopte' => 'ui.fiscal_year.adopted_reserve',
        default => null,
    };
    $referenceIr = data_get($reference, 'reference_ir');
    $dateEffet = data_get($reference, 'date_effet_projetee');
    $dateSource = $source['date_adoption'] ?? $source['date_publication'] ?? null;
    $libelleDateSource = isset($source['date_adoption']) ? 'ui.fiscal_year.source_adopted_on' : 'ui.fiscal_year.source_published_on';
    $dateTransmis = $source['date_texte_transmis'] ?? null;
    $liensAdoption = isset($source['date_adoption']) ? array_filter([
        'ui.fiscal_year.source_adoption_release' => $source['url_adoption'] ?? null,
        'ui.fiscal_year.source_adoption_report' => $source['url_rapport_adoption'] ?? null,
    ], fn ($url) => is_string($url) && $url !== '') : [];
@endphp

@once
@push('head')
<style>
    .fiscal-provenance {
        border: 1px solid var(--hairline);
        border-inline-start: 4px solid var(--s-succ);
        border-radius: var(--radius-sm);
        background: var(--paper);
        padding: .75rem 1rem;
        min-width: 0;
        overflow-wrap: anywhere;
    }

    .fiscal-provenance[data-fiscal-status="projet"],
    .fiscal-provenance[data-fiscal-status="adopte"] {
        border-inline-start-color: var(--s-warn);
    }

    .fiscal-provenance-status {
        border: 1px solid var(--hairline-strong);
        color: var(--ink);
        background: transparent;
        font-weight: 600;
    }

    .fiscal-provenance-meta {
        display: flex;
        flex-wrap: wrap;
        gap: .25rem 1.5rem;
        margin: 0;
    }

    .fiscal-provenance-meta > div {
        min-width: 0;
    }

    .fiscal-provenance-meta dt {
        display: inline;
        font-weight: 600;
        color: var(--ink-2);
    }

    .fiscal-provenance-meta dt::after {
        content: " : ";
    }

    .fiscal-provenance-meta dd {
        display: inline;
        margin: 0;
        color: var(--ink);
    }

    .fiscal-provenance-year {
        direction: ltr;
        unicode-bidi: isolate;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }
</style>
@endpush
@endonce

<div {{ $attributes->class(['fiscal-provenance']) }} data-fiscal-year="{{ $exercice }}" data-fiscal-status="{{ $statut }}">
    <p class="mb-1">
        <span class="fw-semibold">{{ __('ui.fiscal_year.label') }}</span>
        <span class="fw-bold fiscal-provenance-year">{{ $exercice }}</span>
        <span class="badge rounded-pill fiscal-provenance-status ms-1">{{ __('ui.fiscal_year.status_'.$statut) }}</span>
    </p>
    <dl class="fiscal-provenance-meta small">
        <div>
            <dt>{{ __('ui.fiscal_year.source') }}</dt>
            <dd lang="fr">
                @if (! empty($source['url']))
                <a href="{{ $source['url'] }}" target="_blank" rel="noopener noreferrer" style="color:var(--s-info);text-decoration:underline">{{ $source['texte'] ?? '' }}</a>
                @else
                {{ $source['texte'] ?? '' }}
                @endif
            </dd>
        </div>
        @if (! empty($source['version']))
        <div>
            <dt>{{ __('ui.fiscal_year.source_version') }}</dt>
            <dd><span lang="fr">{{ $source['version'] }}</span></dd>
        </div>
        @endif
        @if (is_string($dateTransmis) && $dateTransmis !== '')
        <div data-fiscal-source-transmitted="{{ $dateTransmis }}">
            <dt>{{ __('ui.fiscal_year.source_transmitted_on') }}</dt>
            <dd><time datetime="{{ $dateTransmis }}" class="fiscal-provenance-year">{{ $dateTransmis }}</time></dd>
        </div>
        @endif
        @if (is_string($dateSource) && $dateSource !== '')
        <div @if (isset($source['date_adoption'])) data-fiscal-source-adopted="{{ $dateSource }}" @endif>
            <dt>{{ __($libelleDateSource) }}</dt>
            <dd>
                <time datetime="{{ $dateSource }}" class="fiscal-provenance-year">{{ $dateSource }}</time>
                @foreach ($liensAdoption as $libelleLien => $urlLien)
                <span aria-hidden="true">·</span>
                <a href="{{ $urlLien }}" target="_blank" rel="noopener noreferrer" style="color:var(--s-info);text-decoration:underline">{{ __($libelleLien) }}</a>
                @endforeach
            </dd>
        </div>
        @endif
        @if (is_string($dateEffet) && $dateEffet !== '')
        <div data-fiscal-effective-date="{{ $dateEffet }}">
            <dt>{{ __('ui.fiscal_year.effective_date') }}</dt>
            <dd><time datetime="{{ $dateEffet }}" class="fiscal-provenance-year">{{ $dateEffet }}</time></dd>
        </div>
        @endif
        @if (is_string($referenceIr) && $referenceIr !== '')
        <div>
            <dt>{{ __('ui.fiscal_year.reference') }}</dt>
            <dd lang="fr">{{ $referenceIr }}</dd>
        </div>
        @endif
    </dl>
    @if ($reserve !== null)
    <p class="small mb-0 mt-2" style="color:var(--ink-2)">
        <i class="bi bi-exclamation-triangle-fill me-1" style="color:var(--s-warn)" aria-hidden="true"></i>{{ __($reserve) }}
    </p>
    @endif
</div>
