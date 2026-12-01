<?php

declare(strict_types=1);

namespace App\Domain\Fermetures;

use App\Domain\Vacances\Conflits;
use App\Models\Creneau;
use App\Models\Fermeture;
use App\Models\Journal;
use App\Models\Reservation;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fermetures de l'appartement (US-605), décisions de Pascal du 1er déc. 2026 :
 * jours entiers (journées et nuits), pas de date passée, pas pendant les vacances de Noël
 * ou de février, pas de modification (on retire et on recrée). Aucune réservation n'est
 * annulée : celles touchées passent « En conflit » et un admin décide, comme pour les vacances.
 */
final class ServiceFermetures
{
    /** Un an au plus : au-delà, c'est sûrement une faute de frappe. */
    public const JOURS_MAXIMUM = 366;

    public function __construct(private readonly Conflits $conflits) {}

    /** Refuse une fermeture impossible ; ne touche à rien. */
    public function verifier(string $debut, string $fin, string $motif, DateTimeImmutable $aujourdhui): void
    {
        if (trim($motif) === '') {
            throw new RefusFermeture('Indiquez le motif de la fermeture : il est visible par les membres.');
        }
        if ($fin < $debut) {
            throw new RefusFermeture('La date de fin doit être le même jour que le début ou après.');
        }
        if ($debut < $aujourdhui->format('Y-m-d')) {
            throw new RefusFermeture('On ne ferme pas des dates passées.');
        }
        if ((new DateTimeImmutable($debut))->diff(new DateTimeImmutable($fin))->days >= self::JOURS_MAXIMUM) {
            throw new RefusFermeture('Une fermeture dure un an au plus.');
        }
        if (Creneau::query()->whereBetween('date', [$debut, $fin])->whereNotNull('periode_id')->exists()) {
            throw new RefusFermeture('Ces dates touchent les vacances de Noël ou de février, attribuées aux lignées : changez plutôt l\'attribution dans l\'écran Vacances.');
        }
        $autre = Fermeture::query()->where('debut', '<=', $fin)->where('fin', '>=', $debut)->orderBy('debut')->first();
        if ($autre !== null) {
            throw new RefusFermeture('Ces dates touchent déjà la fermeture '.$autre->periode().' (« '.$autre->motif.' »).');
        }
    }

    /**
     * Réservations actives qui tombent pendant ces dates, pour la confirmation.
     *
     * @return Collection<int, Reservation>
     */
    public function reservationsTouchees(string $debut, string $fin): Collection
    {
        return Reservation::query()->actives()
            ->whereHas('creneaux', fn ($q) => $q->whereBetween('date', [$debut, $fin]))
            ->with('user:id,prenom,nom', 'creneaux')
            ->orderBy('id')
            ->get();
    }

    /** @return array{0: Fermeture, 1: int} la fermeture et le nombre de réservations passées « En conflit » */
    public function creer(string $debut, string $fin, string $motif, User $admin, DateTimeImmutable $aujourdhui): array
    {
        $motif = trim($motif);
        $this->verifier($debut, $fin, $motif, $aujourdhui);

        $fermeture = DB::transaction(function () use ($debut, $fin, $motif, $admin) {
            $f = Fermeture::create(['debut' => $debut, 'fin' => $fin, 'motif' => $motif, 'saisie_par' => $admin->id]);
            Journal::ecrire('fermeture.creee', $f, ['debut' => $debut, 'fin' => $fin, 'motif' => $motif]);

            return $f;
        });

        $creneaux = array_values(array_map('intval', Creneau::query()->whereBetween('date', [$debut, $fin])->pluck('id')->all()));
        $conflits = $this->conflits->detecter(
            $creneaux,
            'admin.conflits_fermeture',
            'Une fermeture de l\'appartement ('.$fermeture->periode().', « '.$motif.' ») englobe des réservations existantes. '
                .'Aucune n\'a été annulée : décidez pour chacune depuis Admin → Règles de réservation.',
            route('admin.parametres'),
            memeMaintenues: true,
        );

        return [$fermeture, $conflits];
    }

    /** Rouvre les dates et lève les conflits qui ne venaient que de cette fermeture. @return int conflits levés */
    public function retirer(Fermeture $fermeture): int
    {
        $debut = $fermeture->debut->format('Y-m-d');
        $fin = $fermeture->fin->format('Y-m-d');

        return DB::transaction(function () use ($fermeture, $debut, $fin) {
            Journal::ecrire('fermeture.retiree', $fermeture, ['debut' => $debut, 'fin' => $fin, 'motif' => $fermeture->motif]);
            $fermeture->delete();

            $leves = 0;
            $enConflit = Reservation::query()->actives()->whereNotNull('en_conflit_le')
                ->whereHas('creneaux', fn ($q) => $q->whereBetween('date', [$debut, $fin]))
                ->with('creneaux')->get();
            foreach ($enConflit as $r) {
                if (self::encoreBloquee($r)) {
                    continue;
                }
                $r->forceFill(['en_conflit_le' => null])->save();
                Journal::ecrire('reservation.conflit_leve', $r, ['motif' => 'Fermeture retirée']);
                $leves++;
            }

            return $leves;
        });
    }

    /**
     * Réservations en conflit à cause d'une fermeture (pour la carte des paramètres).
     *
     * @return Collection<int, Reservation>
     */
    public function conflits(): Collection
    {
        return Reservation::query()->actives()->whereNotNull('en_conflit_le')
            ->whereExists(fn ($q) => $q->from('reservation_creneau as rc')
                ->join('creneaux as c', 'c.id', '=', 'rc.creneau_id')
                ->join('fermetures as f', fn ($j) => $j->on('c.date', '>=', 'f.debut')->on('c.date', '<=', 'f.fin'))
                ->whereColumn('rc.reservation_id', 'reservations.id'))
            ->with('user:id,prenom,nom', 'creneaux')
            ->orderBy('id')
            ->get();
    }

    /** Une réservation touche-t-elle encore des vacances ou une autre fermeture ? */
    private static function encoreBloquee(Reservation $r): bool
    {
        foreach ($r->creneaux as $c) {
            $date = $c->date->format('Y-m-d');
            if ($c->periode_id !== null || Fermeture::query()->where('debut', '<=', $date)->where('fin', '>=', $date)->exists()) {
                return true;
            }
        }

        return false;
    }
}
