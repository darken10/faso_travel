{{-- Bandeau de la compagnie. `$titre` remplace le titre du document sur une page annexe. --}}
@php
    $c = $entete['compagnie'];
    $coordonnees = array_filter([$entete['adresse'], $entete['telephone'], $entete['email']]);
@endphp
<table class="tete"><tr>
    <td class="logo">
        @if($entete['logo'])
            <img src="{{ $entete['logo'] }}" alt="">
        @else
            {{-- Compagnie sans logo enregistré : ses initiales tiennent la place. --}}
            <div class="initiales">{{ collect(preg_split('/\s+/', $c->name))->take(2)->map(fn ($mot) => mb_strtoupper(mb_substr($mot, 0, 1)))->implode('') }}</div>
        @endif
    </td>
    <td>
        <div class="nom">{{ $c->name }}</div>
        @if($c->slogant)<div class="petit">{{ $c->slogant }}</div>@endif
        @if($coordonnees)<div class="petit">{{ implode(', ', $coordonnees) }}</div>@endif
    </td>
    <td class="doc">
        <div class="titre">{{ $titre ?? $entete['titre'] }}</div>
        <div class="ref">N° {{ $entete['reference'] }}</div>
    </td>
</tr></table>
<div class="filet"></div>
