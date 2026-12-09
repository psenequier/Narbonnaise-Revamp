<?php

declare(strict_types=1);

namespace App\Domain\Assistants;

use Illuminate\Support\Facades\Cache;

/**
 * Réponses des outils de lecture gardées en cache (décision de Pascal du 9 déc. 2026) : une IA qui
 * boucle ne coûte presque rien à l'hébergement. Toute modification des données (réservation,
 * vacances, fermeture, paramètre… : tout ce qui passe par le journal) change la « version » et
 * renouvelle donc les réponses ; les statistiques peuvent ainsi rester en cache jusque-là.
 */
final class CacheLectures
{
    private const VERSION = 'assistants.version_donnees';

    public static function donneesModifiees(): void
    {
        Cache::forever(self::VERSION, bin2hex(random_bytes(6)));
    }

    /**
     * @param  array<mixed>  $arguments
     * @param  \Closure(): array<string, mixed>  $calcul
     * @return array<string, mixed>
     */
    public static function lire(string $outil, array $arguments, int $membre, \Closure $calcul): array
    {
        $secondes = $outil === 'statistiques'
            ? (int) config('assistants.cache_statistiques_secondes', 86400)
            : (int) config('assistants.cache_lectures_secondes', 300);
        if ($secondes <= 0) {
            return $calcul();
        }
        $version = Cache::get(self::VERSION);
        // Le jour fait partie de la clé : « aujourd'hui » change les réponses (créneaux à venir, saison en cours).
        $cle = 'assistants.lecture:'.$outil.':'.$membre.':'.(is_string($version) ? $version : '0').':'
            .now('Europe/Paris')->format('Y-m-d').':'.hash('sha256', json_encode($arguments, JSON_THROW_ON_ERROR));

        $reponse = Cache::remember($cle, $secondes, $calcul);

        return is_array($reponse) ? $reponse : $calcul();
    }
}
