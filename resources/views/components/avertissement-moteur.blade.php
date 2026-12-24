{{--
    Avertissement du moteur de paie. Le texte est partagé avec l'API et reste
    inchangé : seul ce rendu isole ses nombres décimaux, pour garder en arabe
    l'ordre des chiffres et le signe à gauche (#440).

    $message : texte traduit, sans balisage
--}}
@props(['message'])
{!! preg_replace('/(?<![\d,.])-?\d{1,3}(?: \d{3})*,\d+/', '<bdi dir="ltr" class="text-nowrap">$0</bdi>', e($message)) !!}
