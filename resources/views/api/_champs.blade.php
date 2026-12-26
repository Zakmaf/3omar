{{-- Tableau de champs lu dans openapi.json. Les descriptions du contrat sont en français. --}}
<table class="table table-sm detail-table api-champs mb-3">
    <thead><tr><th scope="col">{{ __('ui.api.field') }}</th><th scope="col">{{ __('ui.api.type') }}</th><th scope="col">{{ __('ui.api.description') }}</th></tr></thead>
    <tbody>
        @foreach ($champs as $champ => $props)
        <tr>
            <td><code dir="ltr">{{ $champ }}</code></td>
            <td><span dir="ltr">{{ $props['type'] ?? 'mixed' }}@isset($props['enum']) <span class="text-tone-muted">({{ implode(', ', array_map(fn ($valeur) => $valeur ?? 'null', $props['enum'])) }})</span>@endisset</span></td>
            <td lang="fr" dir="ltr">{{ $props['description'] ?? '' }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
