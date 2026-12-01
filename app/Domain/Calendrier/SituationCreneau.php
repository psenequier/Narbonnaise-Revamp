<?php

declare(strict_types=1);

namespace App\Domain\Calendrier;

use App\Models\Plage;
use App\Models\Reservation;

/**
 * Ce que l'on sait d'un créneau pour l'afficher : état, lignée, réservations actives.
 * Un créneau fermé (US-605) porte le motif et les dates de la fermeture, et les réservations
 * qu'elle recouvre ($sousFermeture : en conflit ou maintenues), qui ne s'affichent pas comme occupantes.
 */
final readonly class SituationCreneau
{
    /**
     * @param  list<Reservation>  $reservations
     * @param  list<Reservation>  $sousFermeture
     */
    public function __construct(
        public Creneau $creneau,
        public EtatCreneau $etat,
        public ?string $lignee = null,
        public ?string $couleurLignee = null,
        public array $reservations = [],
        public ?Plage $plage = null,
        public ?string $motifFermeture = null,
        public ?string $periodeFermeture = null,
        public array $sousFermeture = [],
    ) {}

    public function cle(): string
    {
        return $this->creneau->cle();
    }

    public function contientMembre(int $userId): bool
    {
        foreach ($this->reservations as $r) {
            if ($r->user_id === $userId) {
                return true;
            }
        }

        return false;
    }
}
