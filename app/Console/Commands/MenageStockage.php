<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ménage de nuit pour limiter la place prise sur l'hébergement (décisions de Pascal du
 * 1er déc. 2026) :
 * - journal des actions tournant : les lignes de plus de 4 mois sont effacées (elles emportent
 *   leur adresse IP : l'ancienne purge des IP à 12 mois n'a plus d'objet) ;
 * - boîte d'envoi : e-mails partis effacés après 3 mois, e-mails en échec après 6 mois ;
 * - cache en base périmé et jetons de réinitialisation de mot de passe expirés ;
 * - résumé quotidien des demandes des assistants IA : gardé 2 ans (décision du 9 déc. 2026).
 *
 * Requêtes directes : le modèle Journal refuse toute suppression (aucune route ne le modifie).
 */
final class MenageStockage extends Command
{
    public const JOURNAL_MOIS = 4;

    public const EMAILS_PARTIS_MOIS = 3;

    public const EMAILS_EN_ECHEC_MOIS = 6;

    protected $signature = 'stockage:menage';

    protected $description = 'Efface le journal de plus de 4 mois, les vieux e-mails, le cache périmé et les statistiques des assistants de plus de 2 ans';

    public function handle(): int
    {
        $journal = DB::table('journal')->where('cree_le', '<', now()->subMonths(self::JOURNAL_MOIS))->delete();

        $partis = DB::table('emails_sortants')
            ->whereNotNull('envoye_le')
            ->where('envoye_le', '<', now()->subMonths(self::EMAILS_PARTIS_MOIS))
            ->delete();
        $enEchec = DB::table('emails_sortants')
            ->whereNull('envoye_le')
            ->where('created_at', '<', now()->subMonths(self::EMAILS_EN_ECHEC_MOIS))
            ->delete();

        $cache = DB::table('cache')->where('expiration', '<', now()->getTimestamp())->delete()
            + DB::table('cache_locks')->where('expiration', '<', now()->getTimestamp())->delete();

        $assistants = app(\App\Domain\Assistants\StatsAssistants::class)->purger();

        $this->call('auth:clear-resets');

        $this->info("Journal : {$journal} ligne(s) effacée(s). E-mails : {$partis} partis, {$enEchec} en échec. Cache : {$cache} entrée(s). "
            ."Statistiques des assistants : {$assistants} jour(s).");

        return self::SUCCESS;
    }
}
