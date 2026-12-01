@extends('layouts.app')
@section('titre', 'Mon profil')
@php($champ = 'h-11 rounded-lg border border-bord px-3 font-normal')
@php($bouton = 'h-11 rounded-lg bg-sapin px-4 font-bold text-white')
@php($carte = 'flex flex-col gap-4 rounded-2xl border border-bord bg-white p-6')
@section('contenu')

<section class="{{ $carte }}" aria-labelledby="infos">
    <h2 id="infos" class="text-lg font-extrabold">Mes informations</h2>
    @foreach ($errors->updateProfileInformation->all() as $erreur)<p role="alert" class="text-sm text-erreur">{{ $erreur }}</p>@endforeach
    @if (session('status') === 'profile-information-updated')<p role="status" class="text-sm">Informations enregistrées.</p>@endif
    <form method="POST" action="{{ route('user-profile-information.update') }}" class="grid gap-4 sm:grid-cols-2">
        @csrf @method('PUT')
        <label class="flex flex-col gap-1 text-sm font-bold">Prénom
            <input name="prenom" value="{{ old('prenom', $user->prenom) }}" required autocomplete="given-name" class="{{ $champ }}">
        </label>
        <label class="flex flex-col gap-1 text-sm font-bold">Nom
            <input name="nom" value="{{ old('nom', $user->nom) }}" required autocomplete="family-name" class="{{ $champ }}">
        </label>
        <label class="flex flex-col gap-1 text-sm font-bold sm:col-span-2">Adresse e-mail
            <input type="email" name="email" value="{{ old('email', $user->email) }}" required autocomplete="email" class="{{ $champ }}">
        </label>
        @if ($user->email_en_attente)
            <p class="text-sm text-gris sm:col-span-2">En attente de confirmation : {{ $user->email_en_attente }}. Cliquez sur le lien reçu à cette adresse.</p>
        @endif
        <div><button type="submit" class="{{ $bouton }}">Enregistrer</button></div>
    </form>
</section>

<section class="{{ $carte }}" aria-labelledby="mdp">
    <h2 id="mdp" class="text-lg font-extrabold">Mot de passe</h2>
    @foreach ($errors->updatePassword->all() as $erreur)<p role="alert" class="text-sm text-erreur">{{ $erreur }}</p>@endforeach
    @if (session('status') === 'password-updated')<p role="status" class="text-sm">Mot de passe modifié. Vos autres sessions ont été fermées.</p>@endif
    <form method="POST" action="{{ route('user-password.update') }}" class="flex flex-col gap-4">
        @csrf @method('PUT')
        <label for="identifiant-profil" hidden>Adresse e-mail</label><input id="identifiant-profil" type="email" value="{{ $user->email }}" autocomplete="username" readonly hidden>
        <label class="flex flex-col gap-1 text-sm font-bold">Mot de passe actuel
            <input type="password" name="current_password" required autocomplete="current-password" class="{{ $champ }}">
        </label>
        <label class="flex flex-col gap-1 text-sm font-bold">Nouveau mot de passe
            <input type="password" name="password" required autocomplete="new-password" class="{{ $champ }}">
        </label>
        <label class="flex flex-col gap-1 text-sm font-bold">Confirmation
            <input type="password" name="password_confirmation" required autocomplete="new-password" class="{{ $champ }}">
        </label>
        <div><button type="submit" class="{{ $bouton }}">Changer le mot de passe</button></div>
    </form>
</section>

<section class="{{ $carte }}" aria-labelledby="google">
    <h2 id="google" class="text-lg font-extrabold">Compte Google</h2>
    @error('google')<p role="alert" class="text-sm text-erreur">{{ $message }}</p>@enderror
    @if ($user->google_id)
        <p class="text-sm">Un compte Google est lié : vous pouvez l'utiliser pour vous connecter.</p>
        <form method="POST" action="{{ route('profil.google.delier') }}">@csrf @method('DELETE')
            <button type="submit" class="h-11 rounded-lg border border-bord px-4 font-bold">Délier</button>
        </form>
    @elseif (! config('services.google.client_id'))
        <p class="text-sm">La connexion avec Google n'est pas encore disponible.</p>
    @else
        <p class="text-sm">Liez un compte Google, même d'une autre adresse, pour vous connecter sans mot de passe.</p>
        <a href="{{ route('profil.google.lier') }}" class="self-start rounded-lg border border-bord px-4 py-2.5 font-bold">Lier mon compte Google</a>
    @endif
</section>

@include('assistants.profil')

<section class="{{ $carte }}" aria-labelledby="suppression">
    <h2 id="suppression" class="text-lg font-extrabold">Supprimer mon compte</h2>
    @if ($user->suppression_demandee_le !== null)
        <p class="text-sm" data-suppression-demandee>Demande envoyée le {{ $user->suppression_demandee_le->timezone('Europe/Paris')->format('d/m/Y') }} : un admin va la confirmer.</p>
    @else
        <p class="text-sm text-gris">Un admin confirme la suppression. Seul votre prénom est conservé, avec vos réservations passées ; votre nom, votre adresse e-mail, votre mot de passe et votre compte Google lié sont effacés.</p>
        <form method="POST" action="{{ route('profil.suppression') }}">@csrf
            <button type="submit" class="h-11 rounded-lg border border-erreur px-4 font-bold text-erreur">Demander la suppression de mon compte</button>
        </form>
    @endif
</section>

{{-- US-206 : abonnement d'agenda personnel, calendrier à part « La Narbonnaise » (décisions du 1er déc. 2026). --}}
<section id="agenda" class="{{ $carte }}" aria-labelledby="agenda-titre" data-agenda>
    <h2 id="agenda-titre" class="text-lg font-extrabold">Voir le calendrier dans mon agenda</h2>
    <p class="text-sm text-gris">Les occupations de l'appartement (12 prochains mois) arrivent dans un calendrier à part, « La Narbonnaise », en lecture seule. Vos séjours y sont marqués « Mon séjour » avec le nombre de personnes ; ceux des autres « Occupé », sans nom ; les vacances attribuées et les fermetures aussi. Vous pouvez le masquer, changer sa couleur ou le supprimer sans toucher à vos autres agendas.</p>
    <div class="flex flex-wrap gap-2">
        <a href="{{ $agenda['google'] }}" target="_blank" rel="noopener" class="flex h-11 items-center rounded-lg bg-sapin px-4 font-bold text-white">Ajouter à Google Agenda</a>
        <a href="{{ $agenda['webcal'] }}" class="flex h-11 items-center rounded-lg border border-bord-fort bg-white px-4 font-bold">Ajouter sur iPhone ou Mac</a>
    </div>
    <details class="rounded-lg border border-bord-doux bg-fond p-3 text-sm">
        <summary class="cursor-pointer font-bold text-sapin">Mac et iPhone : comment faire</summary>
        <ol class="mt-2 flex list-decimal flex-col gap-1 pl-5">
            <li>Le bouton ouvre l'app Calendrier. Sinon : Calendrier → Fichier → Nouvel abonnement à un calendrier, puis collez le lien ci-dessous.</li>
            <li>Choisissez l'emplacement <strong>iCloud</strong> pour l'avoir aussi sur l'iPhone et l'iPad.</li>
            <li>Actualisation automatique : <strong>toutes les heures</strong>.</li>
        </ol>
        <p class="mt-2 text-gris">Google Agenda relit le lien tout seul, en général plusieurs fois par jour (on ne peut pas le forcer).</p>
    </details>
    <details class="rounded-lg border border-bord-doux bg-fond p-3 text-sm">
        <summary class="cursor-pointer font-bold text-sapin">Autre agenda (Outlook…) : copier le lien</summary>
        <div class="mt-2 flex flex-wrap items-center gap-2">
            <input id="agenda-lien" readonly value="{{ $agenda['https'] }}" aria-label="Lien de l'agenda" class="h-11 min-w-0 flex-1 rounded-lg border border-bord-fort bg-white px-3 font-mono text-xs">
            <button type="button" data-copier="agenda-lien" class="h-11 rounded-lg border border-bord-fort bg-white px-4 font-bold">Copier</button>
        </div>
        <p class="mt-2 text-gris">Ce lien est personnel : ne le partagez pas. S'il a circulé, régénérez-le : l'ancien cessera de fonctionner et il faudra rajouter le nouveau à votre agenda.</p>
        <form method="POST" action="{{ route('profil.agenda.regenerer') }}" class="mt-2">
            @csrf
            <button class="h-11 rounded-lg border border-bord-fort bg-white px-4 font-bold text-erreur">Régénérer le lien</button>
        </form>
    </details>
</section>

<section class="{{ $carte }}" aria-labelledby="prefs">
    <h2 id="prefs" class="text-lg font-extrabold">E-mails d'information</h2>
    <p class="text-sm text-gris">Les alertes de sécurité et les e-mails sur vos propres créneaux sont toujours envoyés.</p>
    <form method="POST" action="{{ route('profil.preferences') }}" class="flex flex-col gap-3">
        @csrf @method('PUT')
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="recoit_emails_autres" value="1" @checked($user->recoit_emails_autres)> Réservations des autres membres</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="recoit_annonces_attribution" value="1" @checked($user->recoit_annonces_attribution)> Annonces d'attribution</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="recoit_rappel_sejour" value="1" @checked($user->recoit_rappel_sejour)> Rappel 3 jours avant chacun de mes séjours, avec la météo</label>
        <div><button type="submit" class="{{ $bouton }}">Enregistrer</button></div>
    </form>
</section>
@endsection
