@extends('layouts.app')

@section('title', __('ui.page_meta.api.title').' | 3omar')
@section('meta_description', __('ui.page_meta.api.description'))

{{-- Routes, champs, exemples et erreurs viennent de openapi.json, comparé au
     moteur par OpenApiContractTest : ne rien recopier ici. --}}
@push('head')
<style>
    .api-page { max-width: 60rem; }
    .api-page h1 { font-size: clamp(1.9rem, 4vw, 3rem); line-height: 1.15; text-wrap: balance; }

    /* Méthodes HTTP : texte blanc, donc fond fixe dans les deux thèmes (AA). */
    .api-methode { color: #fff; font-family: var(--f-mono); font-size: .75rem; }
    .api-methode-post { background: #1B5FD9; }
    .api-methode-get { background: #1B7A4A; }

    .api-code { padding: 1rem; margin-bottom: 1rem; border-radius: var(--bs-border-radius); font-family: var(--f-mono); font-size: .8rem; }
    .api-try-output { max-height: 20rem; overflow: auto; }
    .api-try-body { font-size: .8rem; }
    .api-page summary { min-height: 44px; padding-block: .625rem; }

    /* Sur mobile, chaque champ s'empile : nom, type, description. Côte à côte, les
       noms et valeurs sans espace, comme sans_prelevement, élargissaient la page. */
    @media (max-width: 575.98px) {
        .api-champs thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
        .api-champs tr { display: block; padding: .5rem 0; border-bottom: 1px solid var(--hairline); }
        .api-champs td { display: block; padding: 0; border: 0; overflow-wrap: anywhere; }
        .api-champs td:nth-child(2) { color: var(--ink-2); font-size: .875rem; }
    }
</style>
@endpush

@section('content')
@php
    $json = fn ($valeur) => json_encode($valeur, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $exemple = fn (array $contenu) => $contenu['content']['application/json']['example'];
    $simulations = [
        'brut-vers-net' => ['schema' => 'BrutVersNetInput', 'texte' => 'brut_vers_net_desc'],
        'net-vers-brut' => ['schema' => 'NetVersBrutInput', 'texte' => 'net_vers_brut_desc'],
    ];
    $erreurs = $endpoints['/simuler/brut-vers-net']['post']['responses'];
@endphp
<div class="container api-page">
    <header class="mb-4">
        <div class="eyebrow mb-2">{{ __('ui.api.eyebrow') }}</div>
        <h1 class="fw-bold mb-3">{{ __('ui.api.title') }}</h1>
        <p class="lead">{{ __('ui.api.intro') }}</p>
        <ul class="list-unstyled d-flex flex-wrap column-gap-4 row-gap-2">
            <li><i class="bi bi-unlock me-1 text-tone-brand" aria-hidden="true"></i>{{ __('ui.api.no_auth') }}</li>
            <li><i class="bi bi-globe me-1 text-tone-brand" aria-hidden="true"></i>{{ __('ui.api.cors') }}</li>
            <li><i class="bi bi-speedometer me-1 text-tone-brand" aria-hidden="true"></i>{{ __('ui.api.rate_limit') }}</li>
        </ul>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ asset('api/docs/openapi.json') }}" class="btn btn-brand" target="_blank" rel="noopener">
                <i class="bi bi-file-earmark-code me-1" aria-hidden="true"></i>{{ __('ui.api.openapi_download') }}
            </a>
            <a href="https://github.com/Zakmaf/3omar/blob/main/docs/API.md" class="btn btn-line" target="_blank" rel="noopener">
                <i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>{{ __('ui.api.markdown_reference') }}
            </a>
        </div>
    </header>

    <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="{{ __('ui.api.quick_nav') }}">
        <a class="btn btn-line btn-sm" href="#brut-vers-net" dir="ltr">POST /simuler/brut-vers-net</a>
        <a class="btn btn-line btn-sm" href="#net-vers-brut" dir="ltr">POST /simuler/net-vers-brut</a>
        <a class="btn btn-line btn-sm" href="#parametres" dir="ltr">GET /parametres</a>
        <a class="btn btn-line btn-sm" href="#health" dir="ltr">GET /health</a>
        <a class="btn btn-line btn-sm" href="#errors">{{ __('ui.api.nav_errors') }}</a>
    </nav>

    <section class="section-card p-4 mb-4">
        <h2 class="h6 fw-bold">{{ __('ui.api.base_url') }}</h2>
        <pre dir="ltr" tabindex="0" class="api-code bg-soft-brand"><code>{{ url('/api/v1') }}</code></pre>
        <h2 class="h6 fw-bold">{{ __('ui.api.year_title', ['exercice' => $exercice]) }}</h2>
        <p>{{ __('ui.api.year_text', ['exercice' => $exercice]) }}</p>
        <h2 class="h6 fw-bold">{{ __('ui.api.strict_title') }}</h2>
        <p>{{ __('ui.api.strict_text') }}</p>
        <pre dir="ltr" tabindex="0" class="api-code bg-soft-brand mb-0" id="mode-strict"><code>Prefer: handling=strict</code></pre>
    </section>

    @foreach ($simulations as $id => $simulation)
    @php
        $operation = $endpoints["/simuler/{$id}"]['post'];
        $corps = $json($exemple($operation['requestBody']));
        $schema = $schemas[$simulation['schema']];
        $obligatoires = array_intersect_key($schema['properties'], array_flip($schema['required']));
        $facultatifs = array_diff_key($schema['properties'], $obligatoires);
        $reponse = $schemas['SimulationResult']['properties'];
        $url = url("/api/v1/simuler/{$id}");
    @endphp
    <section class="card section-card mb-4" id="{{ $id }}">
        <div class="card-header px-4 py-3 d-flex align-items-center gap-2">
            <span class="badge px-2 py-1 api-methode api-methode-post">POST</span>
            <h2 class="h6 mb-0"><code dir="ltr" class="font-code">/simuler/{{ $id }}</code></h2>
        </div>
        <div class="card-body px-4 py-3">
            <p>{{ __('ui.api.'.$simulation['texte']) }}</p>

            <h3 class="h6 fw-bold mb-2">{{ __('ui.api.required_fields') }}</h3>
            @include('api._champs', ['champs' => $obligatoires])

            @if ($loop->first)
            <details>
                <summary class="fw-semibold text-tone-link">{{ __('ui.api.optional_fields', ['count' => count($facultatifs)]) }}</summary>
                @include('api._champs', ['champs' => $facultatifs])
            </details>
            @else
            <p>{{ __('ui.api.same_optional') }}</p>
            @endif

            @include('api._code', ['id' => "curl-{$id}", 'titre' => __('ui.api.example_request'), 'code' => "curl -X POST {$url} \\\n  -H \"Content-Type: application/json\" \\\n  -d '{$corps}'"])
            @include('api._code', ['id' => "js-{$id}", 'titre' => __('ui.api.js_example'), 'code' => "fetch(\"{$url}\", {\n  method: \"POST\",\n  headers: {\"Content-Type\": \"application/json\"},\n  body: JSON.stringify({$corps})\n}).then(r => r.json()).then(console.log);"])

            <h3 class="h6 fw-bold mb-2">{{ __('ui.api.response_excerpt') }}</h3>
            <pre dir="ltr" tabindex="0" class="api-code bg-soft-brand"><code>{{ $json($exemple($operation['responses']['200'])) }}</code></pre>

            @if ($loop->first)
            <details>
                <summary class="fw-semibold text-tone-link">{{ __('ui.api.response_fields', ['count' => count($reponse)]) }}</summary>
                @include('api._champs', ['champs' => $reponse])
            </details>
            @endif

            @include('api._essai', ['id' => $id, 'route' => "/simuler/{$id}", 'corps' => $corps])
        </div>
    </section>
    @endforeach

    <section class="card section-card mb-4" id="parametres">
        <div class="card-header px-4 py-3 d-flex align-items-center gap-2">
            <span class="badge px-2 py-1 api-methode api-methode-get">GET</span>
            <h2 class="h6 mb-0"><code dir="ltr" class="font-code">/parametres</code></h2>
        </div>
        <div class="card-body px-4 py-3">
            <p>{{ __('ui.api.parametres_desc') }}</p>
            <h3 class="h6 fw-bold mb-2">{{ __('ui.api.example_request') }}</h3>
            <pre dir="ltr" tabindex="0" id="curl-parametres" class="api-code bg-soft-brand" style="white-space:pre-wrap;overflow-wrap:anywhere"><code>curl {{ url('/api/v1/parametres') }}</code></pre>
            @include('api._essai', ['id' => 'parametres', 'route' => '/parametres'])
        </div>
    </section>

    <section class="card section-card mb-4" id="health">
        <div class="card-header px-4 py-3 d-flex align-items-center gap-2">
            <span class="badge px-2 py-1 api-methode api-methode-get">GET</span>
            <h2 class="h6 mb-0"><code dir="ltr" class="font-code">/health</code></h2>
        </div>
        <div class="card-body px-4 py-3">
            <p>{{ __('ui.api.health_desc') }}</p>
            <h3 class="h6 fw-bold mb-2">{{ __('ui.api.example_response') }}</h3>
            <pre dir="ltr" tabindex="0" class="api-code bg-soft-brand"><code>{{ $json($exemple($endpoints['/health']['get']['responses']['200'])) }}</code></pre>
            @include('api._essai', ['id' => 'health', 'route' => '/health'])
        </div>
    </section>

    <section class="section-card p-4 mb-4" id="errors" aria-labelledby="errors-titre">
        <h2 class="h5 fw-bold" id="errors-titre">{{ __('ui.api.errors_title') }}</h2>
        <p>{{ __('ui.api.errors_intro') }}</p>
        @foreach (['400' => 'error_json', '422' => 'error_validation', '429' => 'error_rate_limit'] as $code => $libelle)
        <h3 class="h6 fw-bold mb-2"><bdi dir="ltr">{{ $code }}</bdi> · {{ __('ui.api.'.$libelle) }}</h3>
        <pre dir="ltr" tabindex="0" class="api-code bg-soft-brand"><code>{{ $json($exemple($erreurs[$code])) }}</code></pre>
        @endforeach
    </section>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.api-copy-btn').forEach(btn => {
    const source = document.getElementById(btn.dataset.copyTarget);
    if (!source) return;
    const defaultHtml = btn.innerHTML;

    btn.addEventListener('click', () => {
        navigator.clipboard.writeText(source.innerText).then(() => {
            btn.innerHTML = '<i class="bi bi-check2 me-1" aria-hidden="true"></i>' + btn.dataset.copiedLabel;
            setTimeout(() => { btn.innerHTML = defaultHtml; }, 1500);
        });
    });
});

document.querySelectorAll('.api-try-form').forEach(form => {
    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        const url = form.dataset.apiUrl;
        const method = form.dataset.apiMethod;
        const errorLabel = form.dataset.errorLabel;
        const bodyField = form.querySelector('.api-try-body');
        const submitBtn = form.querySelector('.api-try-submit');
        const resultWrap = form.querySelector('.api-try-result-wrap');
        const output = form.querySelector('.api-try-output code');
        const statusEl = form.querySelector('.api-try-status');
        const defaultHtml = submitBtn.innerHTML;

        submitBtn.disabled = true;
        submitBtn.textContent = submitBtn.dataset.sendingLabel;
        resultWrap.classList.remove('d-none');
        statusEl.textContent = '';
        statusEl.style.color = '';
        output.textContent = '...';

        try {
            const options = { method, headers: { Accept: 'application/json' } };
            if (bodyField) {
                options.headers['Content-Type'] = 'application/json';
                options.body = bodyField.value;
            }

            const response = await fetch(url, options);
            const text = await response.text();

            statusEl.textContent = response.status + ' ' + response.statusText;
            statusEl.style.color = response.ok ? 'var(--s-succ)' : 'var(--s-tax)';

            try {
                output.textContent = JSON.stringify(JSON.parse(text), null, 2);
            } catch {
                output.textContent = text;
            }
        } catch (err) {
            statusEl.textContent = '';
            output.textContent = errorLabel;
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = defaultHtml;
        }
    });
});
</script>
@endpush
