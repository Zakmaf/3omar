@props(['champ', 'unite', 'choisie', 'aria', 'inconnu' => false])
{{-- Valeur d'une cotisation et son unité, % ou MAD par mois (#210). --}}
<div class="input-group input-group-sm{{ $inconnu ? ' js-inconnu-wrap' : '' }}" data-cotisation-unite @if($inconnu) data-inconnu-wrap="{{ $champ }}" @endif>
    <input type="number" name="{{ $champ }}" id="{{ $champ }}"
           class="form-control @error($champ) is-invalid @enderror"
           {{ $aria }}
           value="{{ old($champ, 0) }}"
           min="0" max="{{ $choisie === 'pct' ? 100 : 10000000 }}" step="{{ $choisie === 'pct' ? '0.001' : '0.01' }}" placeholder="0" inputmode="decimal">
    <select name="{{ $unite }}" id="{{ $unite }}" class="form-select flex-grow-0 w-auto @error($unite) is-invalid @enderror" aria-label="{{ __('validation.attributes.'.$unite) }}">
        <option value="pct" @selected($choisie === 'pct')>%</option>
        <option value="mad" @selected($choisie === 'mad')>{{ __('ui.result.unit_mad_month_label') }}</option>
    </select>
    <x-erreur-champ :champ="$champ" :id="$champ" />
    <x-erreur-champ :champ="$unite" :id="$unite" />
</div>
