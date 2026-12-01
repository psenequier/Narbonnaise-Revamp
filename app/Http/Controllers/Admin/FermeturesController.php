<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Fermetures\RefusFermeture;
use App\Domain\Fermetures\ServiceFermetures;
use App\Domain\Reservations\AvisReservation;
use App\Models\Fermeture;
use App\Models\Reservation;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Fermetures de l'appartement (US-605), carte de l'écran Admin → Règles de réservation.
 * Quand des réservations tombent dans les dates, une confirmation les liste d'abord.
 */
final class FermeturesController
{
    public function __construct(private readonly ServiceFermetures $fermetures) {}

    public function creer(Request $request): RedirectResponse
    {
        $valide = $request->validate([
            'debut' => ['required', 'date_format:Y-m-d'],
            'fin' => ['required', 'date_format:Y-m-d'],
            'motif' => ['required', 'string', 'min:3', 'max:200'],
            'confirmer' => ['nullable', 'in:1'],
        ], [
            'debut.required' => 'Indiquez la date de début.',
            'fin.required' => 'Indiquez la date de fin.',
            'motif.required' => 'Indiquez le motif : il est visible par les membres.',
            'motif.min' => 'Indiquez le motif : il est visible par les membres.',
        ]);
        $debut = (string) $valide['debut'];
        $fin = (string) $valide['fin'];
        $motif = trim((string) $valide['motif']);
        $aujourdhui = DateTimeImmutable::createFromInterface(now('Europe/Paris')->startOfDay());

        try {
            $this->fermetures->verifier($debut, $fin, $motif, $aujourdhui);
            $touchees = $this->fermetures->reservationsTouchees($debut, $fin);
            if ($touchees->isNotEmpty() && ($valide['confirmer'] ?? null) !== '1') {
                return back()->withInput()->with('fermeture_a_confirmer', [
                    'titre' => 'Fermer '.Fermeture::periodeEntre($debut, $fin).' ?',
                    'reservations' => array_values($touchees->map(fn (Reservation $r) => self::resume($r))->all()),
                ]);
            }
            /** @var User $admin */
            $admin = $request->user();
            [, $conflits] = $this->fermetures->creer($debut, $fin, $motif, $admin, $aujourdhui);
        } catch (RefusFermeture $e) {
            return back()->withInput()->withErrors(['fermeture' => $e->getMessage()]);
        }

        return redirect()->route('admin.parametres')->with('status', $conflits > 0
            ? 'Fermeture enregistrée : '.$conflits.' réservation'.($conflits > 1 ? 's sont' : ' est').' en conflit, les admins ont été prévenus par e-mail.'
            : 'Fermeture enregistrée.');
    }

    public function retirer(Fermeture $fermeture): RedirectResponse
    {
        $leves = $this->fermetures->retirer($fermeture);

        return redirect()->route('admin.parametres')->with('status', 'Fermeture retirée : les dates sont de nouveau réservables.'
            .($leves > 0 ? ' '.$leves.' conflit'.($leves > 1 ? 's levés' : ' levé').'.' : ''));
    }

    /** « Claire Durand, du mercredi 21 avril au jeudi 22 avril (ouverte, 4 pers.) ». */
    public static function resume(Reservation $r): string
    {
        $premier = $r->creneaux->first();
        $dernier = $r->creneaux->last();
        $dates = $premier !== null && $dernier !== null
            ? 'du '.AvisReservation::libelle($premier).' au '.AvisReservation::libelle($dernier)
            : '';

        return trim($r->user?->prenom.' '.$r->user?->nom).', '.$dates.' ('.($r->mode === 'exclusive' ? 'exclusive' : 'ouverte')
            .($r->nombre_personnes !== null ? ', '.$r->nombre_personnes.' pers.' : '').')';
    }
}
