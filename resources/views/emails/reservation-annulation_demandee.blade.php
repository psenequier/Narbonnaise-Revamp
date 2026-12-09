@component('emails._cadre')
<p style="margin:0 0 12px">Votre assistant IA a demandé l'annulation de cette réservation. <strong>Elle n'est pas encore annulée</strong> : par sécurité, c'est à vous de confirmer.</p>
@include('emails._reservation')
<p style="margin:16px 0 0"><a href="{{ $d['lien_reservation'] }}" style="display:inline-block;padding:10px 16px;background:#1F4D3A;color:#ffffff;border-radius:8px;font-weight:700;text-decoration:none">Confirmer l'annulation sur le site</a></p>
<p style="margin:8px 0 0">Le lien ouvre la page de la réservation (connexion requise), avec le bouton « Annuler ». Si vous ne voulez pas annuler, ne faites rien : la réservation reste en place.</p>
@endcomponent
