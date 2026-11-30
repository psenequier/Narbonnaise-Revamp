@extends('layouts.app')
@section('titre', 'Reprise de GRR')
@section('contenu')
@if ($errors->has('reprise'))
    <p role="alert" class="rounded-lg border border-erreur bg-erreur-fond p-3 text-sm text-erreur">{{ $errors->first('reprise') }}</p>
@endif
@if ($ouverte)
    <form method="POST" action="{{ route('admin.reprise.lancer') }}" class="flex flex-wrap items-center gap-3 rounded-2xl border border-bord bg-white p-5">
        @csrf
        <p class="mr-auto text-sm">Reprend comptes et réservations depuis les tables GRR, puis contrôle. Relançable sans doublon ; GRR n'est jamais modifié.</p>
        <button class="h-11 rounded-lg bg-sapin px-4 font-bold text-white">Lancer la reprise</button>
    </form>
@endif
<section class="rounded-2xl border border-bord bg-white p-5 text-sm" aria-labelledby="archives">
    <h2 id="archives" class="mb-2 text-lg font-extrabold">Archives de la bascule</h2>
    <p class="mb-2">Sauvegarde complète et export GRR, chiffrés (mot de passe des sauvegardes). À télécharger et ranger hors d'OVH.</p>
    @forelse ($archives as $a)
        <p class="flex flex-wrap items-center gap-2 border-t border-bord py-2" data-archive="{{ $a['type'] }}">
            <span class="mr-auto">{{ $a['type'] === 'grr' ? 'Export GRR' : 'Sauvegarde complète' }} · {{ \Illuminate\Support\Carbon::parse($a['cree_le'])->timezone('Europe/Paris')->format('d/m/Y H:i') }} · {{ count($a['tables']) }} tables{{ $a['intacte'] ? '' : ' · ALTÉRÉE' }}</span>
            @if ($a['intacte'])<a href="{{ route('admin.reprise.archive', $a['fichier']) }}" class="font-bold text-sapin underline">Télécharger</a>@endif
        </p>
    @empty
        <p class="text-gris">Aucune archive.</p>
    @endforelse
</section>
<section class="flex flex-col gap-3 rounded-2xl border border-bord bg-white p-5" aria-labelledby="annonces">
    <h2 id="annonces" class="text-lg font-extrabold">Annonces de la bascule</h2>
    <form method="POST" action="{{ route('admin.reprise.annoncer') }}" class="flex flex-wrap items-end gap-2 text-sm">
        @csrf
        <label class="flex flex-col font-bold">Date de la bascule<input type="date" name="date" required class="h-11 rounded-lg border border-bord px-2"></label>
        <label class="flex flex-col font-bold">Durée de la coupure<input name="duree" value="une nuit, de 22 h à 6 h" required maxlength="100" class="h-11 rounded-lg border border-bord px-2"></label>
        <button class="h-11 rounded-lg border border-sapin px-3 font-bold text-sapin">Envoyer l'annonce maintenant</button>
    </form>
    {{-- Erreurs de l'annonce sous son formulaire (elles s'affichaient sous « Anciennes attributions », vu le 30 nov. 2026). --}}
    @if ($errors->hasAny(['date', 'duree']))
        <div role="alert" class="rounded-lg border border-erreur bg-erreur-fond p-3 text-sm text-erreur">@foreach ([...$errors->get('date'), ...$errors->get('duree')] as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif
    <p class="text-sm text-gris">L'annonce part dès que vous cliquez : choisissez le moment (7 jours avant la bascule, de préférence). Les chiffres sont calculés depuis la dernière reprise, au moment de l'envoi.</p>
    <details class="text-sm" open>
        <summary class="cursor-pointer font-bold">Texte de l'annonce</summary>
        <div class="mt-2 max-w-xl rounded-xl border border-bord bg-fond p-4 text-base leading-relaxed">
            <p class="mb-3 text-sm text-gris">Objet : {{ \App\Mail\MessageSite::sujet('bascule.annonce') }}</p>
            @include('emails._bascule-annonce-texte', ['d' => $annonce])
        </div>
    </details>
    <details class="text-sm" @if ($errors->has('texte')) open @endif>
        <summary class="cursor-pointer font-bold">Modifier le texte de l'annonce</summary>
        <form method="POST" action="{{ route('admin.reprise.annonce-texte') }}" class="mt-2 flex max-w-xl flex-col gap-2">
            @csrf
            @method('PUT')
            <p class="text-gris">Une ligne vide sépare deux paragraphes. <strong>{date}</strong> et <strong>{duree}</strong> sont remplacés par la date et la durée saisies au moment de l'envoi. Les liens et la mise en forme ne sont pas repris : le texte part tel quel.</p>
            <label for="texte-annonce" class="sr-only">Texte de l'annonce</label>
            <textarea id="texte-annonce" name="texte" rows="16" maxlength="10000" class="rounded-lg border border-bord p-3 text-base leading-relaxed">{{ old('texte', $annonce['texte_libre'] !== '' ? $annonce['texte_libre'] : $annonceParDefaut) }}</textarea>
            @error('texte')<p class="text-erreur">{{ $message }}</p>@enderror
            <div class="flex flex-wrap gap-2">
                <button class="h-11 rounded-lg bg-sapin px-3 font-bold text-white">Enregistrer le texte</button>
                @if ($annonce['texte_libre'] !== '')
                    <button name="origine" value="1" class="h-11 rounded-lg border border-bord px-3 font-bold">Revenir au texte d'origine</button>
                @endif
            </div>
        </form>
    </details>
    <form method="POST" action="{{ route('admin.reprise.mise-en-service') }}">
        @csrf
        <button class="h-11 rounded-lg bg-sapin px-3 text-sm font-bold text-white">Jour J : envoyer la nouvelle adresse et les liens de mot de passe</button>
    </form>
</section>
@if ($controle === null)
    <p class="rounded-lg border border-bord bg-white p-4">Aucune reprise lancée.</p>
@else
<section class="rounded-2xl border p-5 {{ $controle['valide'] ? 'border-sapin bg-sapin-clair' : 'border-erreur bg-erreur-fond' }}" data-controle="{{ $controle['valide'] ? 'valide' : 'non-valide' }}">
    <h2 class="text-lg font-extrabold">{{ $controle['valide'] ? 'Reprise validée' : 'Reprise non validée' }}</h2>
    <p class="text-sm">Comptes GRR : {{ $controle['comptes']['grr'] }} = {{ $controle['comptes']['repris'] }} repris + {{ $controle['comptes']['anomalies'] }} en anomalie</p>
    <table class="mt-3 w-full text-sm">
        <thead><tr class="text-left"><th>Année</th><th>Réservations GRR</th><th>Site</th><th>Nuits GRR</th><th>Site</th><th>Écart</th></tr></thead>
        <tbody>
        @foreach ($controle['annees'] as $annee => $a)
            <tr data-annee="{{ $annee }}" data-ecart="{{ $a['ecart'] ? 'oui' : 'non' }}"><td>{{ $annee }}</td><td>{{ $a['grr_reservations'] }}</td><td>{{ $a['site_reservations'] }}</td>
                <td>{{ $a['grr_nuits'] }}</td><td>{{ $a['site_nuits'] }}</td><td>{{ $a['ecart'] ? 'ÉCART' : '' }}</td></tr>
        @endforeach
        </tbody>
    </table>
</section>

<section class="rounded-2xl border border-bord bg-white p-5">
    <h2 class="mb-2 text-lg font-extrabold">{{ count($controle['echantillon']) }} réservations tirées au hasard</h2>
    <ul class="flex flex-col gap-1 text-sm">
    @foreach ($controle['echantillon'] as $e)<li data-echantillon><strong>GRR</strong> {{ $e['grr'] }}<br><strong>Site</strong> {{ $e['site'] }}</li>@endforeach
    </ul>
</section>
@endif

@if ($import)
<section class="rounded-2xl border border-bord bg-white p-5 text-sm">
    <h2 class="mb-2 text-lg font-extrabold">Anomalies de l'import</h2>
    @foreach (['a_reinitialiser' => 'Mot de passe à réinitialiser', 'doublons_email' => 'Doublons d\'e-mail', 'comptes_rejetes' => 'Comptes rejetés', 'rejets' => 'Entrées rejetées', 'chevauchements' => 'Chevauchements historiques'] as $cle => $titre)
        @if (! empty($import[$cle]))
            <h3 class="mt-2 font-bold">{{ $titre }} ({{ count($import[$cle]) }})</h3>
            <ul class="list-disc pl-5">@foreach ($import[$cle] as $l)<li>{{ $l }}</li>@endforeach</ul>
        @endif
    @endforeach
</section>
@endif

<section class="rounded-2xl border border-bord bg-white p-5">
    <h2 class="mb-2 text-lg font-extrabold">Anciennes attributions à valider</h2>
    @if ($errors->hasAny(['lignee_id', 'proposition']))
        <div role="alert" class="mb-2 rounded-lg border border-erreur bg-erreur-fond p-3 text-sm text-erreur">@foreach ([...$errors->get('lignee_id'), ...$errors->get('proposition')] as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif
    @forelse ($propositions as $p)
        @php($cles = json_decode($p->creneaux, true))
        <form method="POST" action="{{ route('admin.reprise.valider', $p->id) }}" class="flex flex-wrap items-center gap-2 border-t border-bord py-2 text-sm" data-proposition="{{ $p->id }}">
            @csrf
            <span class="mr-auto">Entrée GRR n° {{ $p->grr_entry_id }} · « {{ $p->libelle }} » · du {{ $cles[0] ?? '' }} au {{ end($cles) }} ({{ count($cles) }} créneaux)</span>
            <select name="lignee_id" required aria-label="Lignée" class="h-11 rounded-lg border border-bord px-2">
                <option value="">Lignée…</option>
                @foreach ($lignees as $l)<option value="{{ $l->id }}" @selected($p->lignee_id === $l->id)>{{ $l->nom }}</option>@endforeach
            </select>
            <button class="h-11 rounded-lg bg-sapin px-3 font-bold text-white">Valider</button>
        </form>
    @empty
        <p class="text-sm text-gris">Aucune.</p>
    @endforelse
</section>
@endsection
