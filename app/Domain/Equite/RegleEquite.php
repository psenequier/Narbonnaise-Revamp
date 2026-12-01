<?php

declare(strict_types=1);

namespace App\Domain\Equite;

use DateTimeImmutable;
use Illuminate\Support\Carbon;

/**
 * Limitation des réservations (US-310, US-311), hors vacances, pour les dates de la saison
 * seulement (décision de Pascal du 1er déc. 2026 : l'appartement est très demandé en saison,
 * libre le reste de l'année) :
 *
 * - délai maximal : en saison, on ne réserve pas plus de N jours à l'avance (0 = pas de limite) ;
 * - après X séjours dans la saison concernée, le membre ne réserve plus, dans cette
 *   saison, qu'au plus Y jours à l'avance (X ou Y à 0 = règle désactivée).
 *
 * « Après X séjours » : X séjours libres, les suivants limités, donc limité dès que X séjours
 * sont déjà comptés (choix de Pascal du 1er déc. 2026, plus simple à expliquer aux membres ;
 * écart à la lettre d'US-311-P1, qui laissait libre le membre ayant exactement X réservations).
 * Dans les Y derniers jours, tout le monde réserve : un créneau proche et libre se remplit.
 *
 * Entre les vacances de Noël et celles de février, les week-ends sont rares et très demandés :
 * un seuil propre (après X2 séjours dans cette période) s'y applique, compté sur cette seule période, avec le même délai Y
 * (décision de Pascal du 1er déc. 2026). X2 à 0 : pas de règle propre.
 */
final readonly class RegleEquite
{
    public function __construct(
        public int $delaiMaximalJours = 0,
        public int $seuilReservations = 0,
        public int $delaiReduitJours = 0,
        public int $seuilEntreVacances = 0,
    ) {}

    /**
     * @param  int  $sejoursDansLaSaison  séjours non annulés du membre dans la saison, sans celui demandé
     * @param  string|null  $saison  libellé de la saison du créneau (« 2026-2027 ») ; null : hors saison, pas de limite
     */
    public function verifier(
        DateTimeImmutable $aujourdhui,
        DateTimeImmutable $premierCreneau,
        int $sejoursDansLaSaison,
        ?string $saison = null,
    ): Verdict {
        // Comparaison de jours civils : on ignore les fuseaux (Paris pour « aujourd'hui »,
        // UTC pour une date lue en base), sinon minuit à Paris tombe la veille en UTC.
        $utc = new \DateTimeZone('UTC');
        $du = new DateTimeImmutable($aujourdhui->format('Y-m-d'), $utc);
        $au = new DateTimeImmutable($premierCreneau->format('Y-m-d'), $utc);
        $jours = (int) $du->diff($au)->format('%r%a');

        if ($jours < 0) {
            return Verdict::refus('Ce créneau est déjà passé.');
        }
        if ($saison === null) {
            return Verdict::accord();
        }

        if ($this->delaiMaximalJours > 0 && $jours > $this->delaiMaximalJours) {
            return Verdict::refus(
                "En saison, on ne peut pas réserver plus de {$this->delaiMaximalJours} jours à l'avance. "
                .'Cette date sera réservable à partir du '.self::dateLongue($au->modify("-{$this->delaiMaximalJours} days")).'.'
            );
        }

        if ($this->regleMultipleActive()
            && $sejoursDansLaSaison >= $this->seuilReservations
            && $jours > $this->delaiReduitJours) {
            return Verdict::refus(
                'Vous avez déjà '.self::sejours($sejoursDansLaSaison)." dans la saison {$saison} : "
                ."pour cette saison, vous pouvez réserver au plus {$this->delaiReduitJours} jours à l'avance. "
                .'Cette date sera réservable à partir du '.self::dateLongue($au->modify("-{$this->delaiReduitJours} days")).'.'
            );
        }

        return Verdict::accord();
    }

    /**
     * Règle propre à la période entre les vacances de Noël et de février.
     *
     * @param  int  $sejoursEntreVacances  séjours non annulés du membre dans cette période, sans celui demandé
     */
    public function verifierEntreVacances(
        DateTimeImmutable $aujourdhui,
        DateTimeImmutable $premierCreneau,
        int $sejoursEntreVacances,
    ): Verdict {
        $utc = new \DateTimeZone('UTC');
        $au = new DateTimeImmutable($premierCreneau->format('Y-m-d'), $utc);
        $jours = (int) (new DateTimeImmutable($aujourdhui->format('Y-m-d'), $utc))->diff($au)->format('%r%a');

        if ($this->regleEntreVacancesActive()
            && $sejoursEntreVacances >= $this->seuilEntreVacances
            && $jours > $this->delaiReduitJours) {
            return Verdict::refus(
                'Vous avez déjà '.self::sejours($sejoursEntreVacances).' entre les vacances de Noël et de février : '
                ."pour cette période, vous pouvez réserver au plus {$this->delaiReduitJours} jours à l'avance. "
                .'Cette date sera réservable à partir du '.self::dateLongue($au->modify("-{$this->delaiReduitJours} days")).'.'
            );
        }

        return Verdict::accord();
    }

    public function regleEntreVacancesActive(): bool
    {
        return $this->seuilEntreVacances > 0 && $this->delaiReduitJours > 0;
    }

    public function regleMultipleActive(): bool
    {
        return $this->seuilReservations > 0 && $this->delaiReduitJours > 0;
    }

    /** « 1 séjour », « 4 séjours ». */
    public static function sejours(int $nombre): string
    {
        return $nombre.($nombre > 1 ? ' séjours' : ' séjour');
    }

    /** « dimanche 3 janvier 2027 », « lundi 1er mars 2027 ». */
    public static function dateLongue(DateTimeImmutable $jour): string
    {
        $date = Carbon::instance($jour);
        $date->locale('fr');
        $numero = $date->day === 1 ? '1er' : (string) $date->day;

        return $date->translatedFormat('l').' '.$numero.' '.$date->translatedFormat('F Y');
    }
}
