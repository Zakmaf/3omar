{{-- Essai en direct d'une route. $corps : JSON de départ, absent pour un GET. --}}
<details class="mt-3">
    <summary class="fw-semibold mb-2 text-tone-link"><i class="bi bi-play-circle me-1" aria-hidden="true"></i>{{ __('ui.api.try_it') }}</summary>
    <form class="api-try-form" data-api-url="{{ url('/api/v1'.$route) }}" data-api-method="{{ isset($corps) ? 'POST' : 'GET' }}" data-error-label="{{ __('ui.api.try_it_error') }}">
        @isset($corps)
        <p class="text-tone-muted small mt-2 mb-2">{{ __('ui.api.try_it_desc') }}</p>
        <label class="form-label small fw-semibold" for="essai-{{ $id }}">{{ __('ui.api.try_it_body_label') }}</label>
        <textarea dir="ltr" id="essai-{{ $id }}" class="form-control form-control-sm mb-2 api-try-body font-code" rows="8" spellcheck="false">{{ $corps }}</textarea>
        @endisset
        <button type="submit" class="btn btn-brand btn-sm api-try-submit" data-sending-label="{{ __('ui.api.try_it_sending') }}">
            <i class="bi bi-send me-1" aria-hidden="true"></i>{{ __('ui.api.try_it_send') }}
        </button>
        <div class="mt-2 d-none api-try-result-wrap" role="status">
            <div class="small fw-semibold mb-1">{{ __('ui.api.try_it_response_label') }} <span class="api-try-status"></span></div>
            <pre dir="ltr" tabindex="0" class="api-code api-try-output bg-soft-brand"><code></code></pre>
        </div>
    </form>
</details>
