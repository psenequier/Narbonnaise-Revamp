@component('emails._cadre')
<p style="margin:0 0 12px">Le disjoncteur des assistants IA s'est déclenché le {{ $d['le'] }} : plus de {{ $d['seuil'] }} réservations, modifications ou annulations faites par des assistants en une heure. <strong>Les assistants sont passés en lecture seule</strong> : ils consultent toujours le calendrier, mais ne réservent plus. Le site, lui, fonctionne normalement.</p>
@if (! empty($d['membres']))
<p style="margin:0 0 4px">Actions par assistant aujourd'hui :</p>
<ul style="padding-left:20px">
@foreach ($d['membres'] as $ligne)<li>{{ $ligne }}</li>@endforeach
</ul>
@endif
<p style="margin:16px 0 0">Après un coup d'œil au journal, remettez « Lire et réserver » dans <a href="{{ $d['lien'] }}" style="color:#12433F;font-weight:700">Admin → Règles de réservation</a>. Cet e-mail n'est envoyé qu'une fois par déclenchement.</p>
@endcomponent
