@extends('layouts.app')

@section('title', __('ui.page_meta.privacy.title').' | 3omar')
@section('meta_description', __('ui.page_meta.privacy.description'))

@section('content')
<div class="container confidentialite">
    <header class="mb-4">
        <div class="eyebrow mb-2">{{ __('ui.privacy.eyebrow') }}</div>
        <h1 class="fw-bold mb-3">{{ __('ui.privacy.title') }}</h1>
        <p class="lead mb-0">{{ __('ui.privacy.lead') }}</p>
    </header>

    <section class="section-card p-4 mb-4" aria-labelledby="simulations-titre">
        <h2 class="h5 fw-bold" id="simulations-titre">{{ __('ui.privacy.simulations_title') }}</h2>
        {{-- Texte arrêté par le propriétaire (#165, question 6) : ne pas le reformuler sans lui. --}}
        <p class="mb-0">{{ __('ui.privacy.simulations_text') }}</p>
    </section>

    <section aria-labelledby="details-titre">
        <h2 class="h5 fw-bold mb-3" id="details-titre">{{ __('ui.privacy.details_title') }}</h2>
        <dl class="section-card p-4 mb-4">
            @foreach (__('ui.privacy.details') as $detail)
            <div @class(['pt-3 mt-3 border-top' => ! $loop->first])>
                <dt class="fw-semibold">{{ $detail['title'] }}</dt>
                <dd class="mb-0">{{ $detail['text'] }}</dd>
            </div>
            @endforeach
        </dl>
    </section>

    <section class="section-card p-4 bg-soft-brand" aria-labelledby="preuve-titre">
        <h2 class="h5 fw-bold" id="preuve-titre">{{ __('ui.privacy.open_title') }}</h2>
        <p>{{ __('ui.privacy.open_text') }}</p>
        <div class="d-flex flex-wrap column-gap-4">
            <a href="https://github.com/Zakmaf/3omar" target="_blank" rel="noopener">{{ __('ui.footer.source') }}</a>
            <a href="https://github.com/Zakmaf/3omar/blob/main/SECURITY.md" target="_blank" rel="noopener">{{ __('ui.privacy.security') }}</a>
            <a href="mailto:support@3omar.ma">support@3omar.ma</a>
        </div>
    </section>
</div>
@endsection

@push('head')
<style>
    .confidentialite { max-width: 48rem; }
    .confidentialite h1 { font-size: clamp(1.9rem, 4vw, 3rem); line-height: 1.15; text-wrap: balance; }
    .confidentialite a { display: inline-flex; align-items: center; min-height: 44px; color: var(--g-600); }
</style>
@endpush
