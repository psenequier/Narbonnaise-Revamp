@extends('layouts.app')
@section('titre', 'Règles de réservation')
@php($champ = 'h-11 w-24 rounded-lg border border-bord-fort bg-white px-3 text-right font-normal tabular-nums')
@php($fmt = fn (DateTimeImmutable $d) => \App\Domain\Equite\RegleEquite::dateLongue($d))
@section('contenu')
@php($saisie = 'h-11 rounded-lg border border-bord-fort bg-white px-3 font-normal')
@php($dansFermeture = fn (\App\Models\Fermeture $f) => $conflitsFermeture->filter(fn ($r) => $r->creneaux->contains(fn ($c) => $c->date->format('Y-m-d') >= $f->debut->format('Y-m-d') && $c->date->format('Y-m-d') <= $f->fin->format('Y-m-d')))->count())
{{-- Fermetures de l'appartement (US-605), décisions de Pascal du 1er déc. 2026 : jours entiers, pas de date
     passée, pas pendant les vacances attribuées, pas de modification (retirer puis recréer). --}}
<section class="flex flex-col gap-4 rounded-2xl border border-bord bg-white p-5" aria-labelledby="fermetures" data-fermetures>
    <div class="flex flex-col gap-1">
        <h2 id="fermetures" class="text-lg font-extrabold">Fermetures de l'appartement</h2>
        <p class="text-sm text-gris">Travaux, location, assemblée de la SCI… Personne ne peut réserver ces jours-là, journées et nuits comprises. Le motif est visible par tous les membres dans le calendrier. Aucune réservation n'est annulée automatiquement : celles déjà prises passent « En conflit » et vous décidez.</p>
    </div>
    @error('fermeture')<p role="alert" class="rounded-lg border border-erreur bg-erreur-fond p-3 text-sm text-erreur">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('admin.fermetures.creer') }}" class="flex flex-wrap items-end gap-3 rounded-lg bg-fond p-3 text-sm">
        @csrf
        <label class="flex flex-col gap-1 font-bold">Du<input type="date" name="debut" required min="{{ $aujourdhui->format('Y-m-d') }}" value="{{ old('debut') }}" class="{{ $saisie }}"></label>
        <label class="flex flex-col gap-1 font-bold">Au (inclus)<input type="date" name="fin" required min="{{ $aujourdhui->format('Y-m-d') }}" value="{{ old('fin') }}" class="{{ $saisie }}"></label>
        <label class="flex min-w-56 flex-1 flex-col gap-1 font-bold">Motif (visible par les membres)<input name="motif" required minlength="3" maxlength="200" value="{{ old('motif') }}" class="{{ $saisie }} w-full"></label>
        <button class="h-11 rounded-lg bg-sapin px-4 font-bold text-white">Fermer ces dates</button>
        @foreach (['debut', 'fin', 'motif'] as $champ)@error($champ)<p class="w-full text-erreur">{{ $message }}</p>@enderror @endforeach
    </form>

    @if (session('fermeture_a_confirmer'))
        @php($aConfirmer = session('fermeture_a_confirmer'))
        {{-- Confirmation sans JavaScript : le formulaire est renvoyé avec « confirmer ». --}}
        <div role="alertdialog" aria-labelledby="fermeture-confirmer" class="flex flex-col gap-3 rounded-lg border border-alerte bg-alerte-fond p-4 text-sm" data-fermeture-a-confirmer>
            <h3 id="fermeture-confirmer" class="text-base font-extrabold">{{ $aConfirmer['titre'] }}</h3>
            <p><strong>{{ count($aConfirmer['reservations']) }} réservation{{ count($aConfirmer['reservations']) > 1 ? 's tombent' : ' tombe' }} pendant cette fermeture :</strong></p>
            <ul class="list-disc pl-5">@foreach ($aConfirmer['reservations'] as $ligne)<li>{{ $ligne }}</li>@endforeach</ul>
            <p>Elles ne seront pas annulées : elles passeront « En conflit » et vous déciderez ensuite (maintenir ou annuler, avec un motif envoyé au membre).</p>
            <form method="POST" action="{{ route('admin.fermetures.creer') }}" class="flex flex-wrap justify-end gap-2">
                @csrf
                <input type="hidden" name="debut" value="{{ old('debut') }}"><input type="hidden" name="fin" value="{{ old('fin') }}"><input type="hidden" name="motif" value="{{ old('motif') }}"><input type="hidden" name="confirmer" value="1">
                <a href="{{ route('admin.parametres') }}" class="flex h-11 items-center rounded-lg border border-bord-fort bg-white px-4 font-bold">Retour</a>
                <button class="h-11 rounded-lg bg-sapin px-4 font-bold text-white">Fermer quand même</button>
            </form>
        </div>
    @endif

    <div class="flex flex-col text-sm">
        <h3 class="pb-2 font-bold">À venir</h3>
        @forelse ($fermeturesAVenir as $f)
            @php($n = $dansFermeture($f))
            <div class="flex flex-wrap items-center gap-3 border-t border-bord-doux py-3" data-fermeture="{{ $f->id }}">
                <span class="flex min-w-0 flex-1 flex-col"><strong>{{ ucfirst($f->periode()) }}</strong><span>{{ $f->motif }}</span><span class="text-gris">Saisie par {{ $f->auteur?->prenom }} {{ $f->auteur?->nom }}{{ $f->created_at !== null ? ' le '.$f->created_at->format('d/m/Y') : '' }}</span></span>
                @if ($n > 0)
                    <a href="#conflits-fermeture" class="rounded-full bg-alerte-fond px-3 py-1 font-bold text-alerte">⚠ {{ $n }} réservation{{ $n > 1 ? 's' : '' }} en conflit</a>
                @else
                    <span class="rounded-full bg-sapin-clair px-3 py-1 font-bold text-sapin">Aucun conflit</span>
                @endif
                <form method="POST" action="{{ route('admin.fermetures.retirer', $f) }}">
                    @csrf @method('DELETE')
                    <button class="h-11 rounded-lg border border-bord-fort bg-white px-3 font-bold text-erreur">Retirer</button>
                </form>
            </div>
        @empty
            <p class="border-t border-bord-doux py-3 text-gris">Aucune fermeture prévue.</p>
        @endforelse
        @if ($fermeturesPassees->isNotEmpty())
            <details class="border-t border-bord-doux py-3">
                <summary class="cursor-pointer font-bold text-sapin">Fermetures passées ({{ $fermeturesPassees->count() }})</summary>
                <ul class="flex flex-col gap-1 pt-2 text-gris">@foreach ($fermeturesPassees as $f)<li>{{ ucfirst($f->periode()) }} : {{ $f->motif }}</li>@endforeach</ul>
            </details>
        @endif
    </div>
</section>

@if ($conflitsFermeture->isNotEmpty())
<section id="conflits-fermeture" class="flex flex-col gap-3 rounded-2xl border border-alerte bg-alerte-fond p-5" aria-labelledby="conflits-fermeture-titre">
    <h2 id="conflits-fermeture-titre" class="text-lg font-extrabold">Réservations en conflit avec une fermeture</h2>
    @error('conflit')<p role="alert" class="text-sm text-erreur">{{ $message }}</p>@enderror
    @foreach ($conflitsFermeture as $r)
        <form method="POST" action="{{ route('admin.conflits.arbitrer', $r) }}" class="flex flex-wrap items-end gap-2 rounded-lg bg-white p-3" data-conflit="{{ $r->id }}">
            @csrf
            <span class="w-full text-sm"><strong>{{ $r->user?->prenom }} {{ $r->user?->nom }}</strong>,
                du {{ $r->creneaux->first()?->date->format('d/m/Y') }} au {{ $r->creneaux->last()?->date->format('d/m/Y') }}</span>
            <label class="flex flex-col text-xs font-bold">Motif (envoyé au membre)<input name="motif" required minlength="3" maxlength="500" class="{{ $saisie }}"></label>
            <button name="decision" value="maintenir" class="h-11 rounded-lg border border-bord-fort bg-white px-3 font-bold">Maintenir</button>
            <button name="decision" value="annuler" class="h-11 rounded-lg bg-erreur px-3 font-bold text-white">Annuler la réservation</button>
        </form>
    @endforeach
</section>
@endif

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
