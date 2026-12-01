@extends('layouts.app')
@section('titre', 'Administration')
@section('contenu')
@php
    // Une seule grille : mêmes écarts partout, cartes de même hauteur.
    $cartes = [
        ['admin.vacances', 'Vacances et attributions', 'Périodes, plages par lignée, conflits'],
        ['admin.lignees', 'Lignées', 'Nom des lignées'],
        ['admin.utilisateurs', 'Utilisateurs', 'Invitations, désactivation, rôles, réinitialisation'],
        ['admin.parametres', 'Règles de réservation', 'Fermetures de l\'appartement, limitation des réservations en saison'],
        ['admin.journal', 'Journal des actions', 'Qui a fait quoi, quand'],
        ['admin.espace', 'Espace occupé', 'Place prise par la base et les fichiers sur l\'hébergement'],
        ['admin.emails', 'E-mails', 'Redirection pendant les essais, e-mail de test, derniers envois'],
        ['admin.reprise', 'Reprise de GRR', 'Rapport de contrôle, attributions à valider'],
    ];
@endphp
<ul class="grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" data-cartes-admin>
    @foreach ($cartes as [$route, $titre, $detail])
        <li class="min-w-0"><a href="{{ route($route) }}" class="flex h-full min-h-11 flex-col gap-1 rounded-2xl border border-bord bg-white p-5 hover:border-sapin">
            <strong>{{ $titre }}</strong><span class="text-sm text-gris">{{ $detail }}</span></a></li>
    @endforeach
</ul>
@endsection
