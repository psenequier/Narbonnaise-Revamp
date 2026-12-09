@if (! empty($d['assistant']))
<p style="margin:16px 0 0;padding:12px;background:#F2F5F0;border-radius:8px">Cette action a été faite <strong>par votre assistant IA</strong>, en votre nom. Si ce n'est pas ce que vous vouliez : <a href="{{ $d['lien_reservation'] }}" style="color:#12433F;font-weight:700">modifier ou annuler cette réservation</a> (connexion requise).</p>
@endif
