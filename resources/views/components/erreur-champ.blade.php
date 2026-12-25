{{-- Message d'erreur d'un champ du calculateur (#324, #442). Dans le conteneur du champ,
     après lui, Bootstrap l'affiche tant que le champ porte `is-invalid`. Avec `ligne`, il
     occupe sa propre ligne de grille : les champs voisins restent alignés (#57). --}}
@props(['champ', 'id', 'ligne' => false])
@error($champ)
<div id="{{ $id }}_erreur" class="{{ $ligne ? 'col-12 small mt-1' : 'invalid-feedback' }} text-danger-emphasis">{{ $message }}</div>
@enderror
