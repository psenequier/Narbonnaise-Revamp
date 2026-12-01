@extends('layouts.app')
@section('titre', 'Espace occupé')
@section('contenu')
{{-- Place sur l'hébergement OVH (décision de Pascal du 1er déc. 2026). --}}
<section class="flex flex-col gap-4 rounded-2xl border border-bord bg-white p-5" aria-labelledby="espace" data-espace>
    <div class="flex flex-col gap-1">
        <h2 id="espace" class="text-lg font-extrabold">Place sur l'hébergement</h2>
        <p class="text-sm text-gris">Mesurée chaque nuit. Au-delà de {{ $seuil }} % d'un quota, les admins reçoivent une alerte par e-mail.
            Ménage automatique chaque nuit : journal des actions gardé 4 mois, e-mails partis 3 mois (en échec 6 mois), cache périmé.</p>
    </div>
    @if ($mesure === null)
        <p class="rounded-lg bg-fond p-3 text-sm">Pas encore de mesure : elle sera faite cette nuit, ou maintenant avec le bouton ci-dessous.</p>
    @else
        <p class="text-sm text-gris">Dernière mesure : {{ $quand?->format('d/m/Y à H:i') }}.</p>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            @foreach ([['Base de données', $mesure['base_mo'], $mesure['quota_base_mo']], ['Fichiers', $mesure['fichiers_mo'], $mesure['quota_fichiers_mo']]] as [$titre, $mo, $quota])
                @php($pc = \App\Domain\Surveillance\EspaceOccupe::pourcentage($mo, $quota))
                <div class="flex flex-col gap-2 rounded-lg border border-bord-doux p-4" data-jauge="{{ $titre }}">
                    <strong>{{ $titre }}</strong>
                    <span class="text-2xl font-extrabold tabular-nums">{{ number_format($mo, 1, ',', ' ') }} Mo <span class="text-base font-semibold text-gris">sur {{ $quota }} Mo</span></span>
                    {{-- Jauge native : la politique de sécurité interdit les styles en ligne. --}}
                    <meter class="h-3 w-full" min="0" max="{{ max(1, $quota) }}" high="{{ $quota * $seuil / 100 }}" optimum="0" value="{{ $mo }}">{{ $pc }} %</meter>
                    <span class="text-sm {{ $pc >= $seuil ? 'font-bold text-erreur' : 'text-gris' }}">{{ $pc }} %</span>
                </div>
            @endforeach
        </div>
        <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
            <div class="flex flex-col gap-1">
                <strong>Plus gros dossiers</strong>
                <ul>@foreach (array_slice($mesure['dossiers'], 0, 10, true) as $nom => $mo)<li class="flex justify-between gap-3 border-b border-bord-doux py-1"><span class="break-all">{{ $nom }}</span><span class="tabular-nums">{{ number_format($mo, 1, ',', ' ') }} Mo</span></li>@endforeach</ul>
            </div>
            <div class="flex flex-col gap-1">
                <strong>Plus grosses tables</strong>
                <ul>@foreach ($mesure['tables'] as $nom => $mo)<li class="flex justify-between gap-3 border-b border-bord-doux py-1"><span class="break-all">{{ $nom }}</span><span class="tabular-nums">{{ number_format($mo, 1, ',', ' ') }} Mo</span></li>@endforeach</ul>
            </div>
        </div>
    @endif
    <form method="POST" action="{{ route('admin.espace.mesurer') }}">
        @csrf
        <button class="h-11 rounded-lg border border-sapin px-4 text-sm font-bold text-sapin">Mesurer maintenant</button>
    </form>
</section>
@endsection
