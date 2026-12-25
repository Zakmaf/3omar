{{-- Bloc de code avec bouton Copier. --}}
<div class="d-flex justify-content-between align-items-center mt-3 mb-2">
    <h3 class="h6 fw-bold mb-0">{{ $titre }}</h3>
    <button type="button" class="btn btn-line btn-sm api-copy-btn" data-copy-target="{{ $id }}" data-copied-label="{{ __('ui.api.copy_done') }}">
        <i class="bi bi-clipboard me-1" aria-hidden="true"></i>{{ __('ui.api.copy_button') }}
    </button>
</div>
<pre dir="ltr" tabindex="0" id="{{ $id }}" class="api-code bg-soft-brand"><code>{{ $code }}</code></pre>
