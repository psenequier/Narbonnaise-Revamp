{{-- US-507 : rappel 3 jours avant le séjour (maquette validée par Pascal le 1er déc. 2026). --}}
@component('emails._cadre')
<p style="margin:0 0 12px;font-size:20px;font-weight:800">Bonjour {{ $d['prenom'] }}, c'est dans 3 jours !</p>
<p style="margin:0 0 8px"><strong>{{ $d['periode'] }}</strong><br>{{ $d['creneaux'] }} · {{ $d['mode'] }}@if (! empty($d['nombre_personnes'])) · {{ $d['nombre_personnes'] }} personne{{ $d['nombre_personnes'] > 1 ? 's' : '' }}@endif</p>
@if (($d['commentaire'] ?? '') !== '')
<p style="margin:0 0 16px;color:#5B6673">« {{ $d['commentaire'] }} »</p>
@endif
@if (! empty($d['meteo']))
<table style="width:100%;border-collapse:collapse;font-size:14px;margin:0 0 8px">
<tr style="background:#F3F7F0"><th style="text-align:left;padding:6px">Météo prévue au Recoin</th><th style="padding:6px">Ciel</th><th style="padding:6px">Min / max</th><th style="padding:6px">Neige</th></tr>
@foreach ($d['meteo'] as $j)
<tr><td style="padding:6px">{{ $j['jour'] }}</td><td style="padding:6px;text-align:center">{{ $j['ciel'] }}</td><td style="padding:6px;text-align:center">{{ $j['temperatures'] }}</td><td style="padding:6px;text-align:center">{{ $j['neige'] }}</td></tr>
@endforeach
</table>
<p style="margin:0 0 16px;font-size:12px;color:#5B6673">Prévision Open-Meteo du {{ $d['meteo_le'] }}. Elle peut changer : consultez la page Météo (bulletin de M. Caplain, risque d'avalanche) avant de partir.</p>
@else
<p style="margin:0 0 16px;font-size:13px;color:#5B6673">La prévision météo n'est pas disponible pour l'instant : consultez la page Météo avant de partir.</p>
@endif
<p style="margin:0"><a href="{{ $d['lien_reservation'] }}" style="color:#12433F;font-weight:700">Voir ma réservation</a> · <a href="{{ $d['lien_meteo'] }}" style="color:#12433F;font-weight:700">Météo et avalanche</a> · <a href="{{ $d['lien_webcams'] }}" style="color:#12433F;font-weight:700">Webcams</a></p>
<p style="margin:12px 0 0;font-size:13px">Un empêchement ? Annulez dès que possible pour libérer l'appartement. Pour ne plus recevoir ces rappels : votre profil, « E-mails d'information ».</p>
@endcomponent
