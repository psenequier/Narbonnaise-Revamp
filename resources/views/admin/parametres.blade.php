@extends('layouts.app')
@section('titre', 'Paramètres')
@php($champ = 'h-11 w-24 rounded-lg border border-bord-fort bg-white px-3 text-right font-normal tabular-nums')
@php($fmt = fn (DateTimeImmutable $d) => \App\Domain\Equite\RegleEquite::dateLongue($d))
@section('contenu')
{{-- Limitation des réservations (US-310, US-311), en saison seulement : décisions de Pascal du 1er déc. 2026. --}}
<section class="flex flex-col gap-4 rounded-2xl border border-bord bg-white p-5" aria-labelledby="limitation" data-limitation>
    <div class="flex flex-col gap-1">
        <h2 id="limitation" class="text-lg font-extrabold">Limitation des réservations</h2>
        <p class="text-sm text-gris">S'applique seulement aux dates de la saison (ouverture → fermeture de la station, ici du {{ $fmt($saison->debut) }} au {{ $fmt($saison->fin) }}), hors vacances de Noël et de février (attribuées). Hors saison : aucune limite. 0 = règle coupée. Les admins sont soumis à la règle pour leurs propres réservations ; ils ne sont pas limités quand ils corrigent celle d'un membre.</p>
    </div>
    <details class="rounded-lg border border-bord-doux bg-fond p-3 text-sm" data-explication>
        <summary class="cursor-pointer font-bold text-sapin">Comment ça marche ? (exemple avec les réglages conseillés)</summary>
        <div class="mt-2 flex flex-col gap-2">
            <p><strong>But :</strong> que chacun profite de l'appartement en saison, sans qu'il reste vide.</p>
            <ol class="flex list-decimal flex-col gap-1 pl-5">
                <li><strong>Réservation au plus tôt = 0</strong> : pas de date limite, on réserve toute la saison dès qu'elle est ouverte.</li>
                <li><strong>Après 2 séjours dans la saison</strong> : chacun fait 2 séjours librement ; à partir du 3e, il ne réserve plus qu'au plus <strong>14 jours</strong> avant.</li>
                <li><strong>Après 1 séjour entre Noël et février</strong> : les samedis de janvier sont rares ; chacun en prend 1 librement ; pour un 2e, il attend d'être à 14 jours.</li>
                <li><strong>14 jours</strong> : dans les 14 derniers jours, tout le monde peut réserver ce qui reste libre.</li>
            </ol>
            <p class="text-gris">Un séjour = une réservation, quelle que soit sa durée. Les annulées ne comptent pas. On compte les séjours passés et à venir de la saison.</p>
        </div>
    </details>
    <form method="POST" action="{{ route('admin.parametres.limitation') }}" class="flex flex-col text-sm">
        @csrf
        @method('PUT')
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-bord-doux py-4">
            <label for="delai_maximal" class="flex min-w-0 flex-1 flex-col"><strong>Réservation au plus tôt</strong><span class="text-gris">Nombre de jours maximum entre aujourd'hui et le premier créneau réservé dans la saison</span></label>
            <span class="flex items-center gap-2"><input id="delai_maximal" name="delai_maximal" type="number" min="0" max="1095" required value="{{ old('delai_maximal', $regle->delaiMaximalJours) }}" class="{{ $champ }}"><span class="font-bold text-texte-2">jours</span></span>
        </div>
        @error('delai_maximal')<p class="pb-3 text-erreur">{{ $message }}</p>@enderror
        <div class="flex flex-col gap-3 border-t border-bord-doux py-4">
            <strong>Membres qui réservent souvent</strong>
            <div class="flex flex-wrap items-center gap-2 leading-loose">
                <span>Après</span>
                <input name="seuil" type="number" min="0" max="1095" required value="{{ old('seuil', $regle->seuilReservations) }}" aria-label="Nombre de séjours dans la saison" class="{{ $champ }}">
                <span>séjours dans la saison concernée, un membre ne réserve plus, dans cette saison, qu'au plus</span>
                <input name="delai_reduit" type="number" min="0" max="1095" required value="{{ old('delai_reduit', $regle->delaiReduitJours) }}" aria-label="Jours à l'avance" class="{{ $champ }}">
                <span>jours à l'avance.</span>
            </div>
            <span class="text-gris">On compte ses réservations dont les dates tombent dans cette saison, passées et à venir. Les annulées ne comptent pas.</span>
            @error('seuil')<p class="text-erreur">{{ $message }}</p>@enderror
            @error('delai_reduit')<p class="text-erreur">{{ $message }}</p>@enderror
        </div>
        <div class="flex flex-col gap-3 border-t border-bord-doux py-4">
            <strong>Entre les vacances de Noël et de février</strong>
            <div class="flex flex-wrap items-center gap-2 leading-loose">
                <span>Après</span>
                <input name="seuil_entre_vacances" type="number" min="0" max="1095" required value="{{ old('seuil_entre_vacances', $regle->seuilEntreVacances) }}" aria-label="Nombre de séjours entre Noël et février" class="{{ $champ }}">
                <span>séjour(s) dans cette période, un membre n'y réserve plus qu'au plus {{ $regle->delaiReduitJours }} jours à l'avance (même délai que ci-dessus).</span>
            </div>
            <span class="text-gris">@if ($entreVacances !== null)Saison {{ $saison->libelle }} : du {{ $fmt(new DateTimeImmutable($entreVacances[0])) }} au {{ $fmt(new DateTimeImmutable($entreVacances[1])) }}, d'après les dates des vacances.@else Les dates des vacances de la saison {{ $saison->libelle }} ne sont pas encore connues : la règle s'appliquera dès qu'elles le seront.@endif</span>
            @error('seuil_entre_vacances')<p class="text-erreur">{{ $message }}</p>@enderror
        </div>
        <p class="rounded-lg bg-fond p-3" data-en-clair><strong>En clair :</strong> {{ \App\Http\Controllers\Admin\ParametresController::enClair($regle, $aujourdhui, $saison->libelle) }}</p>
        <div class="flex flex-wrap items-center gap-3 pt-4">
            <button class="h-11 rounded-lg bg-sapin px-4 font-bold text-white">Enregistrer</button>
            <span class="text-gris">Chaque changement est inscrit au journal des actions.</span>
        </div>
    </form>
</section>
@endsection
