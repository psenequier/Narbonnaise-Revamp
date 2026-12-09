<?php

declare(strict_types=1);

namespace App\Domain\Assistants;

use Illuminate\Support\Facades\DB;

/**
 * Résumé quotidien des demandes des assistants (écran Statistiques des assistants) : une ligne par
 * jour, membre et outil, gardée 2 ans (décision de Pascal du 9 déc. 2026) ; le journal détaillé,
 * lui, tourne sur 4 mois. Une seule requête par demande : quelques milliers de lignes sur 2 ans.
 */
final class StatsAssistants
{
    /** Ligne des demandes faites sans membre identifié (faux jetons). */
    public const SANS_MEMBRE = 0;

    public function compter(int $membre, string $outil, int $demandes = 0, int $actions = 0, int $refus = 0, int $blocages = 0, int $dureeMs = 0): void
    {
        // Requête fixe, paramètres liés : une ligne créée ou complétée (clé unique jour, membre, outil).
        $sql = 'INSERT INTO assistants_stats_jour (jour, user_id, outil, demandes, actions, refus, blocages, duree_ms) '
            .'VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE demandes = demandes + VALUES(demandes), '
            .'actions = actions + VALUES(actions), refus = refus + VALUES(refus), blocages = blocages + VALUES(blocages), '
            .'duree_ms = duree_ms + VALUES(duree_ms)';
        DB::statement($sql, [
            now('Europe/Paris')->format('Y-m-d'), $membre, mb_substr($outil, 0, 40), $demandes, $actions, $refus, $blocages, $dureeMs,
        ]);
    }

    /** Actions acceptées du membre aujourd'hui (heure de Paris), pour la limite par jour. */
    public function actionsDuJour(int $membre): int
    {
        return (int) DB::table('assistants_stats_jour')
            ->where('jour', now('Europe/Paris')->format('Y-m-d'))
            ->where('user_id', $membre)
            ->sum('actions');
    }

    /**
     * Chiffres d'une période pour l'écran admin.
     *
     * @return array{totaux: array{demandes: int, actions: int, refus: int, blocages: int}, duree_moyenne_ms: int, membres_actifs: int, par_tranche: list<array{tranche: string, demandes: int}>, par_outil: array<int, array{outil: string, demandes: int, refus: int, blocages: int, duree_moyenne_ms: int}>, par_membre: array<int, array{membre: string, demandes: int, actions: int, refus: int, blocages: int}>, mensuel: bool}
     */
    public function periode(int $jours): array
    {
        $debut = now('Europe/Paris')->subDays($jours - 1)->format('Y-m-d');
        $lignes = DB::table('assistants_stats_jour')->where('jour', '>=', $debut)->get();
        $somme = fn ($groupe, string $c) => (int) $groupe->sum($c);

        $totaux = [
            'demandes' => $somme($lignes, 'demandes'), 'actions' => $somme($lignes, 'actions'),
            'refus' => $somme($lignes, 'refus'), 'blocages' => $somme($lignes, 'blocages'),
        ];
        $mensuel = $jours > 120;
        $parTranche = [];
        for ($d = now('Europe/Paris')->subDays($jours - 1)->startOfDay(); $d->format('Y-m-d') <= now('Europe/Paris')->format('Y-m-d'); $d = $mensuel ? $d->addMonthNoOverflow()->startOfMonth() : $d->addDay()) {
            $parTranche[$d->format($mensuel ? 'Y-m' : 'Y-m-d')] = 0;
        }
        foreach ($lignes as $l) {
            $cle = substr((string) $l->jour, 0, $mensuel ? 7 : 10);
            if (array_key_exists($cle, $parTranche)) {
                $parTranche[$cle] += (int) $l->demandes;
            }
        }

        $parOutil = $lignes->where('user_id', '!=', self::SANS_MEMBRE)->groupBy('outil')->map(fn ($g, $outil) => [
            'outil' => (string) $outil,
            'demandes' => $somme($g, 'demandes'),
            'refus' => $somme($g, 'refus'),
            'blocages' => $somme($g, 'blocages'),
            'duree_moyenne_ms' => $somme($g, 'demandes') > 0 ? intdiv($somme($g, 'duree_ms'), $somme($g, 'demandes')) : 0,
        ])->sortByDesc('demandes')->values()->all();

        $noms = DB::table('users')->whereIn('id', $lignes->pluck('user_id')->unique()->all())->get(['id', 'prenom', 'nom'])->keyBy('id');
        $parMembre = $lignes->groupBy('user_id')->map(fn ($g, $id) => [
            'membre' => (int) $id === self::SANS_MEMBRE ? 'Sans compte (faux jetons, disjoncteur)' : (trim(($noms[$id]->prenom ?? '').' '.($noms[$id]->nom ?? '')) ?: 'Compte supprimé'),
            'demandes' => $somme($g, 'demandes'),
            'actions' => $somme($g, 'actions'),
            'refus' => $somme($g, 'refus'),
            'blocages' => $somme($g, 'blocages'),
        ])->sortByDesc('demandes')->values()->all();

        return [
            'totaux' => $totaux,
            'duree_moyenne_ms' => $totaux['demandes'] > 0 ? intdiv($somme($lignes, 'duree_ms'), $totaux['demandes']) : 0,
            'membres_actifs' => $lignes->where('user_id', '!=', self::SANS_MEMBRE)->where('demandes', '>', 0)->pluck('user_id')->unique()->count(),
            'par_tranche' => array_map(fn ($t, $n) => ['tranche' => (string) $t, 'demandes' => $n], array_keys($parTranche), array_values($parTranche)),
            'par_outil' => $parOutil,
            'par_membre' => $parMembre,
            'mensuel' => $mensuel,
        ];
    }

    /** Ménage : lignes de plus de 2 ans. */
    public function purger(): int
    {
        return DB::table('assistants_stats_jour')
            ->where('jour', '<', now('Europe/Paris')->subDays((int) config('assistants.stats_jours', 730))->format('Y-m-d'))
            ->delete();
    }
}
