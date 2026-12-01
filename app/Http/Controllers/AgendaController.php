<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Agenda\FluxAgenda;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Abonnement d'agenda personnel (US-206) : le flux en lecture seule et la régénération du lien. */
final class AgendaController
{
    public function __construct(private readonly FluxAgenda $agenda) {}

    /** US-206-P1, N2, N3 : GET seulement ; un lien inconnu, remplacé ou d'un compte désactivé donne 404. */
    public function flux(string $jeton): Response
    {
        $membre = $this->agenda->membre($jeton);
        abort_if($membre === null, 404);

        $aujourdhui = DateTimeImmutable::createFromInterface(now('Europe/Paris')->startOfDay());

        return response($this->agenda->contenu($membre, $aujourdhui), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="la-narbonnaise.ics"',
            'Cache-Control' => 'private, max-age=900',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function regenerer(Request $request): RedirectResponse
    {
        /** @var \App\Models\User $membre */
        $membre = $request->user();
        $this->agenda->regenerer($membre);

        return redirect()->to(route('profil').'#agenda')
            ->with('status', 'Nouveau lien créé : l\'ancien ne fonctionne plus. Ajoutez de nouveau le calendrier à votre agenda.');
    }
}
