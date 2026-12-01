@extends('layouts.app')
@section('titre', ucfirst(\Illuminate\Support\Carbon::instance($jour)->locale('fr')->translatedFormat('l j F Y')))
@section('contenu')
@if ($errors->any())
    <div role="alert" class="rounded-lg border border-erreur bg-erreur-fond p-3 text-sm text-erreur">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
@endif
<a href="{{ route('calendrier.mois', $jour->format('Y-m')) }}" class="text-sm underline">‹ Retour au mois</a>

@foreach ($situations as $type => $situation)
    @php($etat = $situation->etat)
    <section class="flex flex-col gap-3 rounded-2xl border border-bord bg-white p-5" data-creneau="{{ $type }}">
        <div class="flex items-center gap-3">
            <h2 class="text-lg font-extrabold">{{ $type === 'J' ? 'Journée' : 'Nuit (jusqu\'au lendemain)' }}</h2>
            @include('partiels.creneau', ['situation' => $situation])
        </div>

        @if ($etat === \App\Domain\Calendrier\EtatCreneau::Attribue)
            {{-- US-204-N1 : seul le nom de la lignée, jamais de nom de personne. --}}
            <p>Attribué à la lignée <strong>{{ $situation->lignee }}</strong>.</p>
        @elseif ($etat === \App\Domain\Calendrier\EtatCreneau::Attente)
            <p class="text-sm">Vacances scolaires : en attente d'attribution par les admins.</p>
        @elseif ($etat === \App\Domain\Calendrier\EtatCreneau::PasOuvert)
            <p class="text-sm">Pas encore ouvert : l'année scolaire s'ouvre dès que les dates de ses vacances de Noël et de février sont connues.</p>
        @elseif ($etat === \App\Domain\Calendrier\EtatCreneau::Ferme)
            {{-- US-605-P1 : le motif de la fermeture est visible par tous les membres. --}}
            <p class="rounded-lg bg-fond p-3" data-fermeture><strong>L'appartement est fermé : {{ $situation->motifFermeture }}.</strong><br><span class="text-sm text-gris">{{ ucfirst((string) $situation->periodeFermeture) }}.</span></p>
            @foreach ($situation->sousFermeture as $r)
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-alerte bg-alerte-fond p-3" data-sous-fermeture="{{ $r->id }}">
                    <strong>{{ $r->user?->prenom }} {{ $r->user?->nom }}</strong>
                    <span class="text-sm">{{ $r->mode === 'exclusive' ? 'Exclusive' : 'Ouverte' }}</span>
                    @if ($r->nombre_personnes)<span class="text-sm">{{ $r->nombre_personnes }} pers.</span>@endif
                    @if ($r->en_conflit_le !== null)
                        <span class="rounded-full bg-white px-2 text-xs font-bold text-alerte">En conflit avec la fermeture{{ $r->user_id === $moi && ! $admin ? ' : un admin va vous contacter' : '' }}</span>
                        @if ($admin)<a href="{{ route('admin.parametres') }}#conflits-fermeture" class="ml-auto flex min-h-11 items-center rounded-lg border border-bord-fort bg-white px-4 font-bold">Décider</a>@endif
                    @else
                        <span class="rounded-full bg-white px-2 text-xs font-bold text-alerte">Maintenue malgré la fermeture</span>
                    @endif
                </div>
            @endforeach
        @elseif ($situation->reservations === [])
            <p class="text-sm">Libre.</p>
        @else
            <ul class="flex flex-col gap-2">
            @foreach ($situation->reservations as $r)
                <li class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-bord p-3" data-reservation="{{ $r->id }}">
                    <strong>{{ $r->user?->prenom }} {{ $r->user?->nom }}</strong>
                    <span class="text-sm">{{ $r->mode === 'exclusive' ? 'Exclusive' : 'Ouverte' }}</span>
                    @if ($r->nombre_personnes)<span class="text-sm">{{ $r->nombre_personnes }} pers.</span>@endif
                    @if ($r->commentaire)<span class="w-full text-sm text-gris">{{ $r->commentaire }}</span>@endif
                    @if ($r->user_id === $moi)
                        <a href="{{ route('reservations.modifier', $r) }}" class="ml-auto flex min-h-11 items-center rounded-lg border border-bord px-4 font-bold">Modifier</a>
                    @elseif ($admin)
                        {{-- US-309 : l'admin agit sur la réservation d'un autre, avec un motif. --}}
                        <details class="ml-auto">
                            <summary class="flex min-h-11 cursor-pointer list-none items-center rounded-lg border border-alerte px-4 font-bold">Action admin</summary>
                            <div class="mt-2 flex flex-col gap-2 rounded-lg border border-bord p-3">
                                <a href="{{ route('reservations.modifier', $r) }}" class="underline">Modifier cette réservation</a>
                                <form method="POST" action="{{ route('reservations.annuler', $r) }}" class="flex flex-col gap-2">
                                    @csrf @method('DELETE')
                                    <label class="flex flex-col gap-1 text-sm font-bold">Motif de l'annulation (envoyé au membre)
                                        <textarea name="motif" required minlength="3" maxlength="500" rows="2" class="rounded-lg border border-bord p-2 font-normal"></textarea>
                                    </label>
                                    <button type="submit" class="h-11 rounded-lg bg-erreur font-bold text-white">Annuler la réservation</button>
                                </form>
                            </div>
                        </details>
                    @endif
                </li>
            @endforeach
            </ul>
        @endif
    </section>
@endforeach

@if ($jour >= $aujourdhui && collect($situations)->contains(fn ($s) => $s->etat === \App\Domain\Calendrier\EtatCreneau::Libre))
    <a href="{{ route('reservations.formulaire', ['debut' => $jour->format('Y-m-d'), 'fin' => $jour->modify('+1 day')->format('Y-m-d')]) }}" class="self-start rounded-lg bg-sapin px-4 py-3 font-bold text-white">Réserver à partir de ce jour</a>
@endif
@endsection
