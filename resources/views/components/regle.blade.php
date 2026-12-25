{{--
    Une règle de paie (#477) : à quoi elle sert, ses valeurs, ce qu'il faut
    savoir, puis ses sources datées. Tout vient de ReglesDePaie.
--}}
@props(['ancre', 'regle', 'titre'])

<section class="card section-card mb-4" id="{{ $ancre }}" aria-labelledby="{{ $ancre }}-titre">
    <div class="card-header px-3 px-sm-4 py-3 d-flex align-items-center gap-2">
        <span class="badge rounded-circle p-2 bg-tone-{{ $regle['ton'] }}"><i class="bi {{ $regle['icone'] }}" aria-hidden="true"></i></span>
        <h2 class="h5 fw-bold mb-0" id="{{ $ancre }}-titre">{{ $titre }}</h2>
    </div>
    <div class="card-body px-3 px-sm-4 py-3">
        <p class="mb-3" data-effet>{{ $regle['effet'] }}</p>
        {{ $slot }}
        <p class="small mb-3" data-note><strong>{{ __('ui.documentation.good_to_know') }}</strong> {{ $regle['note'] }}</p>
        <a href="{{ route('calculator.index') }}#{{ $regle['rubrique'] }}" class="d-inline-flex align-items-center gap-1 fw-semibold" data-lien-rubrique><i class="bi bi-play-circle" aria-hidden="true"></i><span>{{ __('ui.documentation.use_in_simulation') }}</span></a>
        <div class="regle-sources small text-tone-muted" data-sources>
            <span><i class="bi bi-patch-check me-1" aria-hidden="true"></i>{{ __('ui.documentation.verified') }} <time datetime="{{ $regle['verifiee_le'] }}">{{ $regle['verifiee_libelle'] }}</time></span>
            @foreach ($regle['sources'] as $source)
            @if ($source['url'])
            <a href="{{ $source['url'] }}" target="_blank" rel="noopener noreferrer" lang="fr" dir="ltr">{{ $source['titre'] }}</a>
            @else
            <span lang="fr" dir="ltr">{{ $source['titre'] }}</span>
            @endif
            @endforeach
        </div>
    </div>
</section>
