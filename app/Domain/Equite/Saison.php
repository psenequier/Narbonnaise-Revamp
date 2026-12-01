<?php

declare(strict_types=1);

namespace App\Domain\Equite;

use DateTimeImmutable;

/**
 * Saison de ski d'une date : de l'ouverture à la fermeture de la station, jours compris
 * (paramètres station.ouverture.AAAA-AAAA et station.fermeture.AAAA-AAAA ; sans dates
 * saisies, du 1er décembre au 30 avril). La limitation des réservations ne vise que ces
 * dates (décision de Pascal du 1er déc. 2026).
 */
final readonly class Saison
{
    public function __construct(
        public string $libelle,
        public DateTimeImmutable $debut,
        public DateTimeImmutable $fin,
    ) {}

    /** Année de début de la saison d'une date : la saison 2026-2027 court de septembre 2026 à août 2027. */
    public static function anneeDe(DateTimeImmutable $jour): int
    {
        return (int) $jour->format('Y') - ((int) $jour->format('n') < 9 ? 1 : 0);
    }

    /** La date est-elle entre l'ouverture et la fermeture (jours civils) ? */
    public function contient(DateTimeImmutable $jour): bool
    {
        $j = $jour->format('Y-m-d');

        return $j >= $this->debut->format('Y-m-d') && $j <= $this->fin->format('Y-m-d');
    }

    /**
     * Dates entre les vacances de Noël et de février de la saison (du dernier jour de Noël à la
     * première nuit de février, bornes comprises : ces créneaux-là sont libres) ; null si l'une des
     * deux périodes n'est pas connue.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function entreVacances(string $saison): ?array
    {
        $periodes = \Illuminate\Support\Facades\DB::table('periodes_vacances as p')
            ->join('annees_scolaires as a', 'a.id', '=', 'p.annee_scolaire_id')
            ->where('a.libelle', $saison)
            ->get(['p.nom', 'p.premiere_nuit', 'p.dernier_jour'])
            ->keyBy('nom');
        $noel = $periodes->get('noel')?->dernier_jour;
        $hiver = $periodes->get('hiver')?->premiere_nuit;
        if ($noel === null || $hiver === null) {
            return null;
        }

        return [substr((string) $noel, 0, 10), substr((string) $hiver, 0, 10)];
    }
}
