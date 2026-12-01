<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Surveillance\AlertesPanne;
use App\Domain\Surveillance\EspaceOccupe;
use Illuminate\Console\Command;

/**
 * Chaque nuit, mesure la place prise par la base et les fichiers ; au-delà du seuil (80 % par
 * défaut) du quota de l'offre OVH, prévient les admins (décision de Pascal du 1er déc. 2026).
 */
final class MesurerStockage extends Command
{
    protected $signature = 'stockage:mesurer';

    protected $description = 'Mesure la place occupée sur l\'hébergement et alerte au-delà du seuil';

    public function handle(EspaceOccupe $espace, AlertesPanne $alertes): int
    {
        $m = $espace->mesurer();
        $seuil = (int) config('chamrousse.seuil_alerte_espace');

        foreach ([
            'base de données' => [$m['base_mo'], $m['quota_base_mo']],
            'fichiers' => [$m['fichiers_mo'], $m['quota_fichiers_mo']],
        ] as $quoi => [$mo, $quota]) {
            $pourcent = EspaceOccupe::pourcentage($mo, $quota);
            $this->info("{$quoi} : {$mo} Mo sur {$quota} Mo ({$pourcent} %)");
            if ($quota > 0 && $pourcent >= $seuil) {
                $alertes->espace("{$quoi} remplie à {$pourcent} %", [
                    "Occupé : {$mo} Mo sur {$quota} Mo.",
                    'Détail : Admin → Espace occupé.',
                    'Pistes : supprimer GRR (www-grr et ses tables) en fin de saison, vider les anciennes versions du site, raccourcir les durées de conservation.',
                ]);
            }
        }

        return self::SUCCESS;
    }
}
