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

{{-- Assistants IA (décisions de Pascal du 9 déc. 2026) : limites en plus des règles du site, protections fixes
     expliquées, statistiques (résumé quotidien gardé 2 ans) et accès autorisés. --}}
@php($ia = $assistants)
<section class="flex flex-col gap-4 rounded-2xl border border-bord bg-white p-5" aria-labelledby="assistants" data-assistants>
    <div class="flex flex-col gap-1">
        <h2 id="assistants" class="text-lg font-extrabold">Assistants IA (Claude, ChatGPT…)</h2>
        <p class="text-sm text-gris">Une réservation faite par un assistant suit d'abord <strong>toutes</strong> les règles ci-dessus, comme sur le site. Les limites ci-dessous s'y <strong>ajoutent</strong>. 0 = pas de limite en plus.</p>
    </div>
    @if ($ia->disjoncteLe !== null && $ia->mode !== \App\Domain\Assistants\ReglagesAssistants::RESERVATION)
        <p role="alert" class="rounded-lg border border-erreur p-3 text-sm" data-disjoncte><strong>Disjoncteur déclenché le {{ \Illuminate\Support\Carbon::parse($ia->disjoncteLe)->locale('fr')->translatedFormat('j F à H\hi') }}</strong> : trop d'actions par assistant en une heure, ils sont passés en lecture seule. Regardez le <a href="{{ route('admin.journal') }}" class="font-bold text-sapin underline">journal</a>, puis choisissez « Lire et réserver » et enregistrez pour les remettre en marche.</p>
    @endif
    <form method="POST" action="{{ route('admin.parametres.assistants') }}" class="flex flex-col text-sm">
        @csrf
        @method('PUT')
        <fieldset class="flex flex-wrap items-center justify-between gap-3 border-t border-bord-doux py-4">
            <legend class="sr-only">Ce que les assistants peuvent faire</legend>
            <span class="flex min-w-0 flex-1 flex-col" style="flex-basis:16rem"><strong>Ce que les assistants peuvent faire</strong><span class="text-gris">Coupé : aucun outil ne répond. Lecture seule : calendrier, disponibilités, statistiques et réservations du membre.</span></span>
            <span class="flex flex-col gap-1">
                @foreach (\App\Domain\Assistants\ReglagesAssistants::MODES as $valeur => $libelle)
                    <label class="flex min-h-8 items-center gap-2"><input type="radio" name="mode" value="{{ $valeur }}" @checked(old('mode', $ia->mode) === $valeur)> {{ $libelle }}</label>
                @endforeach
            </span>
        </fieldset>
        @error('mode')<p class="pb-3 text-erreur">{{ $message }}</p>@enderror
        @foreach ([
            ['actions_par_jour', 'Actions par membre et par jour', 'Réserver, modifier et annuler confondus, de minuit à minuit.', $ia->actionsParJour, 'actions'],
            ['nuits_max', 'Nuits au plus par réservation', 'Au-delà, le membre réserve sur le site.', $ia->nuitsMax, 'nuits'],
            ['jours_avance_max', 'Réservation au plus tôt', 'Jours maximum entre aujourd\'hui et le premier créneau, toute l\'année.', $ia->joursAvanceMax, 'jours'],
            ['disjoncteur_par_heure', 'Disjoncteur', 'Au-delà, tous les assistants passent en lecture seule et les admins reçoivent un e-mail. Un admin remet « Lire et réserver ».', $ia->disjoncteurParHeure, 'actions / heure, tous membres'],
        ] as [$nom, $titre, $aide, $valeur, $unite])
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-bord-doux py-4">
                <label for="ia_{{ $nom }}" class="flex min-w-0 flex-1 flex-col" style="flex-basis:16rem"><strong>{{ $titre }}</strong><span class="text-gris">{{ $aide }}</span></label>
                <span class="flex items-center gap-2"><input id="ia_{{ $nom }}" name="{{ $nom }}" type="number" min="0" max="1095" required value="{{ old($nom, $valeur) }}" class="{{ $champ }}"><span class="font-bold text-texte-2">{{ $unite }}</span></span>
            </div>
            @error($nom)<p class="pb-3 text-erreur">{{ $message }}</p>@enderror
        @endforeach
        <fieldset class="flex flex-wrap items-center justify-between gap-3 border-t border-bord-doux py-4">
            <legend class="sr-only">Réservations exclusives</legend>
            <span class="flex min-w-0 flex-1 flex-col" style="flex-basis:16rem"><strong>Réservations exclusives</strong><span class="text-gris">Une réservation exclusive bloque l'appartement pour les autres.</span></span>
            <span class="flex flex-col gap-1">
                <label class="flex min-h-8 items-center gap-2"><input type="radio" name="exclusives" value="1" @checked(old('exclusives', $ia->exclusives ? '1' : '0') === '1')> Autorisées</label>
                <label class="flex min-h-8 items-center gap-2"><input type="radio" name="exclusives" value="0" @checked(old('exclusives', $ia->exclusives ? '1' : '0') === '0')> Sur le site seulement</label>
            </span>
        </fieldset>
        @error('exclusives')<p class="pb-3 text-erreur">{{ $message }}</p>@enderror
        <p class="rounded-lg bg-fond p-3" data-en-clair-ia><strong>En clair :</strong> {{ $ia->enClair() }} Une annulation demandée par un assistant n'est faite qu'après un clic du membre, connecté, sur le lien de l'e-mail qu'il reçoit.</p>
        <div class="flex flex-wrap items-center gap-3 pt-4">
            <button class="h-11 rounded-lg bg-sapin px-4 font-bold text-white">Enregistrer</button>
            <span class="text-gris">Chaque changement est inscrit au journal des actions.</span>
        </div>
    </form>
</section>

<section class="flex flex-col gap-3 rounded-2xl border border-bord bg-white p-5" aria-labelledby="assistants-protections" data-assistants-protections>
    <div class="flex flex-col gap-1">
        <h2 id="assistants-protections" class="text-lg font-extrabold">Protections automatiques des assistants</h2>
        <p class="text-sm text-gris">Fixées sur le serveur pour protéger l'hébergement (non modifiables ici). Le blocage est court, et l'assistant reçoit un message clair à redire au membre : ce qui bloque, quand réessayer, et qu'il peut toujours passer par le site.</p>
    </div>
    <div class="overflow-x-auto"><table class="w-full text-left text-sm" style="min-width:600px">
        <thead class="text-gris"><tr><th class="py-2">Protection</th><th>Limite</th><th>Ce qui se passe</th></tr></thead>
        <tbody>
        @foreach ([
            ['Rafale d\'actions', config('assistants.actions_par_minute').' par minute et par membre', 'Refus, réessayer dans moins d\'une minute'],
            ['Rafale de demandes (lectures comprises)', config('assistants.appels_par_minute').' par minute et par membre', 'Refus, réessayer dans moins d\'une minute'],
            ['Toutes les IA ensemble', config('assistants.global_par_minute').' demandes par minute', 'Refus pour tous, moins d\'une minute'],
            ['Par adresse IP', config('assistants.ip_par_minute').' demandes par minute', 'Refus, moins d\'une minute'],
            ['Faux jetons', config('assistants.jetons_invalides_max').' en une minute', 'Adresse IP bloquée '.config('assistants.blocage_ip_minutes').' minutes, noté au journal'],
            ['Refus en série', config('assistants.refus_max').' refus en '.config('assistants.refus_fenetre_minutes').' minutes', 'Actions du membre en pause '.config('assistants.pause_minutes').' minutes, noté au journal'],
            ['Demande trop longue', config('assistants.duree_max_secondes').' secondes', 'Arrêtée, rien n\'est enregistré'],
            ['Mémoire des réponses', 'lectures '.intdiv((int) config('assistants.cache_lectures_secondes'), 60).' minutes ; statistiques jusqu\'au prochain changement', 'La même question ne recalcule rien'],
        ] as [$protection, $limite, $effet])
            <tr class="border-t border-bord-doux"><td class="py-2 font-semibold">{{ $protection }}</td><td>{{ $limite }}</td><td>{{ $effet }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
</section>

@php($s = $statsIa)
<section class="flex flex-col gap-4 rounded-2xl border border-bord bg-white p-5" aria-labelledby="assistants-stats" data-assistants-stats>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="assistants-stats" class="text-lg font-extrabold">Statistiques des assistants</h2>
        <nav class="flex flex-wrap gap-1 text-sm" aria-label="Période">
            @foreach (['14j' => '14 jours', '30j' => '30 jours', '4m' => '4 mois', '2a' => '2 ans'] as $cle => $libelle)
                <a href="{{ route('admin.parametres', ['periode_ia' => $cle]) }}#assistants-stats" @class(['flex min-h-11 items-center rounded-full px-4', 'bg-sapin-clair font-bold text-sapin' => $periodeIa === $cle, 'font-semibold text-texte-2' => $periodeIa !== $cle]) @if ($periodeIa === $cle) aria-current="page" @endif>{{ $libelle }}</a>
            @endforeach
        </nav>
    </div>
    <div class="grid gap-3 text-sm" style="grid-template-columns:repeat(auto-fit,minmax(130px,1fr))">
        @foreach ([[$s['totaux']['demandes'], 'demandes'], [$s['totaux']['actions'], 'actions acceptées'], [$s['totaux']['refus'], 'refus'], [$s['totaux']['blocages'], 'blocages'], [$s['membres_actifs'], 'membres actifs'], [number_format($s['duree_moyenne_ms'] / 1000, 2, ',', ' ').' s', 'durée moyenne']] as [$nombre, $libelle])
            <div class="flex flex-col rounded-lg bg-fond p-3"><span class="text-2xl font-extrabold tabular-nums">{{ $nombre }}</span><span class="text-gris">{{ $libelle }}</span></div>
        @endforeach
    </div>
    @php($pic = max(1, ...array_column($s['par_tranche'], 'demandes')))
    <div class="flex flex-col gap-1 text-sm">
        <strong>Demandes par {{ $s['mensuel'] ? 'mois' : 'jour' }}</strong>
        <div class="flex items-end gap-1 border-b border-bord" style="height:72px" role="img" aria-label="Demandes par {{ $s['mensuel'] ? 'mois' : 'jour' }}">
            @foreach ($s['par_tranche'] as $t)
                <div title="{{ $t['tranche'] }} : {{ $t['demandes'] }}" class="flex-1 rounded-t bg-sapin" style="height:{{ $t['demandes'] > 0 ? max(2, (int) round(70 * $t['demandes'] / $pic)) : 0 }}px"></div>
            @endforeach
        </div>
    </div>
    @if ($s['par_outil'] === [])
        <p class="text-sm text-gris">Aucune demande d'assistant sur cette période.</p>
    @else
        <div class="overflow-x-auto"><table class="w-full text-left text-sm" style="min-width:520px">
            <thead class="text-gris"><tr><th class="py-2">Outil</th><th>Demandes</th><th>Refus</th><th>Blocages</th><th>Durée moyenne</th></tr></thead>
            <tbody>
            @foreach ($s['par_outil'] as $o)
                <tr class="border-t border-bord-doux"><td class="py-2 font-semibold">{{ $o['outil'] }}</td><td class="tabular-nums">{{ $o['demandes'] }}</td><td class="tabular-nums">{{ $o['refus'] }}</td><td class="tabular-nums">{{ $o['blocages'] }}</td><td class="tabular-nums">{{ number_format($o['duree_moyenne_ms'] / 1000, 2, ',', ' ') }} s</td></tr>
            @endforeach
            </tbody>
        </table></div>
        <div class="overflow-x-auto"><table class="w-full text-left text-sm" style="min-width:520px">
            <thead class="text-gris"><tr><th class="py-2">Membre</th><th>Demandes</th><th>Actions</th><th>Refus</th><th>Blocages</th></tr></thead>
            <tbody>
            @foreach ($s['par_membre'] as $m)
                <tr class="border-t border-bord-doux"><td class="py-2 font-semibold">{{ $m['membre'] }}</td><td class="tabular-nums">{{ $m['demandes'] }}</td><td class="tabular-nums">{{ $m['actions'] }}</td><td class="tabular-nums">{{ $m['refus'] }}</td><td class="tabular-nums">{{ $m['blocages'] }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
    <p class="text-sm text-gris">Résumé par jour gardé 2 ans ; le détail de chaque demande est dans le journal, qui garde 4 mois.</p>
</section>

<section class="flex flex-col gap-3 rounded-2xl border border-bord bg-white p-5" aria-labelledby="assistants-acces" data-assistants-acces>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="assistants-acces" class="text-lg font-extrabold">Accès autorisés</h2>
        @if ($accesIa->isNotEmpty())
            <form method="POST" action="{{ route('admin.assistants.retirer-tout') }}">
                @csrf
                @method('DELETE')
                <button class="min-h-11 rounded-full border border-bord-fort px-4 text-sm font-bold text-texte-2">Retirer tous les accès</button>
            </form>
        @endif
    </div>
    @if ($accesIa->isEmpty())
        <p class="text-sm text-gris">Aucun assistant autorisé pour le moment.</p>
    @else
        <div class="overflow-x-auto"><table class="w-full text-left text-sm" style="min-width:640px">
            <thead class="text-gris"><tr><th class="py-2">Membre</th><th>Assistant</th><th>Droits</th><th>Dernier usage</th><th>Actions aujourd'hui</th><th><span class="sr-only">Retirer</span></th></tr></thead>
            <tbody>
            @foreach ($accesIa as $a)
                <tr class="border-t border-bord-doux">
                    <td class="py-2 font-semibold">{{ trim(($a->user->prenom ?? '').' '.($a->user->nom ?? '')) }}</td>
                    <td>{{ $a->client?->nom }} · {{ $a->client?->domaine }}</td>
                    <td>{{ $a->peut(\App\Models\AccesAssistant::RESERVATION) ? 'Lire et réserver' : 'Lecture seule' }}</td>
                    <td>{{ $a->utilise_le?->locale('fr')->timezone('Europe/Paris')->translatedFormat('j M, H\hi') ?? 'jamais' }}</td>
                    <td class="tabular-nums">{{ $actionsIaDuJour[$a->user_id] ?? 0 }}@if ($ia->actionsParJour > 0) / {{ $ia->actionsParJour }}@endif</td>
                    <td class="text-right">
                        <form method="POST" action="{{ route('admin.assistants.retirer', $a) }}">
                            @csrf
                            @method('DELETE')
                            <button class="min-h-11 font-bold text-sapin underline">Retirer</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
    <p class="text-sm text-gris">Chaque demande d'un assistant est notée dans le journal (« via assistant IA »), avec les refus et les limites atteintes.</p>
</section>
@endsection
