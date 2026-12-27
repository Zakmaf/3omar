{{-- Texte officiel d'une règle (#477, #488). Son titre se lit tel quel dans toutes les langues. --}}
@props(['source'])
@if ($source['url'])
<a href="{{ $source['url'] }}" target="_blank" rel="noopener noreferrer" lang="fr" dir="ltr" {{ $attributes }} data-source>{{ $source['titre'] }}</a>
@else
<span lang="fr" dir="ltr" data-source>{{ $source['titre'] }}</span>
@endif
