<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Agenda\FluxAgenda;
use App\Domain\Emails\BoiteEnvoi;
use App\Domain\Equite\RegleEquite;
use App\Domain\Meteo\MeteoRecoin;
use App\Models\Reservation;
use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * US-507 : rappel 3 jours avant le séjour, avec les créneaux et la météo prévue au Recoin.
 * Décisions de Pascal du 1er déc. 2026 : 8 h 17, préférence cochée par défaut, aucun rappel
 * pour une réservation faite le jour même (la confirmation suffit) ni pour une annulée ;
 * un seul rappel par séjour, même si la tâche tourne plusieurs fois (US-507-N2).
 */
final class RappelerSejours extends Command
{
    public const JOURS_AVANT = 3;

    protected $signature = 'sejours:rappeler';

    protected $description = 'Envoie le rappel 3 jours avant chaque séjour';

    public function handle(BoiteEnvoi $boite, MeteoRecoin $meteo): int
    {
        $aujourdhui = now('Europe/Paris')->startOfDay();
        $cible = $aujourdhui->copy()->addDays(self::JOURS_AVANT)->format('Y-m-d');

        $reservations = Reservation::query()->actives()
            ->whereNull('rappel_envoye_le')
            ->where('created_at', '<', $aujourdhui->copy()->utc())
            ->whereHas('creneaux', fn ($q) => $q->where('date', $cible))
            ->whereDoesntHave('creneaux', fn ($q) => $q->where('date', '<', $cible))
            ->whereHas('user', fn ($q) => $q->where('actif', true)->whereNotNull('password')->where('recoit_rappel_sejour', true))
            ->with('user', 'creneaux')
            ->orderBy('id')
            ->get();

        $previsions = $reservations->isEmpty() ? null : $meteo->lire();
        $envoyes = 0;
        foreach ($reservations as $r) {
            // Pose de la date d'envoi d'abord, en une requête : deux passages simultanés n'envoient qu'un rappel.
            if (Reservation::query()->whereKey($r->id)->whereNull('rappel_envoye_le')->update(['rappel_envoye_le' => now()]) !== 1) {
                continue;
            }
            $boite->deposer('reservation.rappel', [(string) $r->user?->email], [], self::donnees($r, $previsions));
            $envoyes++;
        }
        if ($envoyes > 0) {
            $boite->envoyer();
        }
        $this->info("Rappels envoyés : {$envoyes}.");

        return self::SUCCESS;
    }

    /**
     * @param  array{le: int, actuel: array<string, float|int|null>, jours: list<array{date: string, code: int|null, max: float|null, min: float|null, neige: float|null}>}|null  $previsions
     * @return array<string, mixed>
     */
    public static function donnees(Reservation $r, ?array $previsions): array
    {
        $premier = $r->creneaux->firstOrFail();
        $dernier = $r->creneaux->last() ?? $premier;
        $debut = $premier->date->format('Y-m-d');
        $finAffichee = (new DateTimeImmutable(FluxAgenda::finExclusive($dernier->date->format('Y-m-d'), $dernier->type)))->modify('-1 day')->format('Y-m-d');

        $jours = [];
        foreach ($previsions['jours'] ?? [] as $j) {
            if ($j['date'] >= $debut && $j['date'] <= $finAffichee) {
                $date = Carbon::parse($j['date']);
                $date->locale('fr');
                $jours[] = [
                    'jour' => ucfirst($date->translatedFormat('D j')),
                    'ciel' => MeteoRecoin::ciel($j['code'])['texte'],
                    'temperatures' => self::degres($j['min']).' / '.self::degres($j['max']),
                    'neige' => $j['neige'] !== null ? round($j['neige']).' cm' : '–',
                ];
            }
        }
        $quand = null;
        if ($previsions !== null) {
            $le = Carbon::createFromTimestamp($previsions['le'], 'Europe/Paris');
            $le->locale('fr');
            $quand = $le->translatedFormat('l j F, G \h');
        }
        $depart = Carbon::parse($debut);
        $depart->locale('fr');

        return [
            'sujet' => 'Votre séjour commence '.$depart->translatedFormat('l j F'),
            'prenom' => (string) $r->user?->prenom,
            'periode' => $debut === $finAffichee
                ? ucfirst(RegleEquite::dateLongue(new DateTimeImmutable($debut)))
                : 'Du '.RegleEquite::dateLongue(new DateTimeImmutable($debut)).' au '.RegleEquite::dateLongue(new DateTimeImmutable($finAffichee)),
            'creneaux' => FluxAgenda::creneaux($r),
            'mode' => $r->mode === 'exclusive' ? 'réservation exclusive' : 'réservation ouverte',
            'nombre_personnes' => $r->nombre_personnes,
            'commentaire' => trim((string) $r->commentaire),
            'meteo' => $jours,
            'meteo_le' => $quand,
            'lien_reservation' => route('jour', $debut),
            'lien_meteo' => route('meteo'),
            'lien_webcams' => route('webcams'),
        ];
    }

    private static function degres(?float $valeur): string
    {
        return $valeur === null ? '?' : round($valeur).' °C';
    }
}
