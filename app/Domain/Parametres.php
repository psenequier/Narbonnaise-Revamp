<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Equite\RegleEquite;
use App\Domain\Equite\Saison;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Paramètres modifiables par les admins (écran Règles de réservation).
 * Valeurs par défaut : limitation des réservations désactivée (0).
 */
final class Parametres
{
    public const DEFAUTS = [
        'equite.delai_maximal_jours' => '0',
        'equite.seuil_reservations' => '0',
        'equite.delai_reduit_jours' => '0',
        // Seuil propre à la période entre les vacances de Noël et de février (décision du 1er déc. 2026).
        'equite.seuil_entre_vacances' => '0',
        'source.calendrier_scolaire' => 'https://data.education.gouv.fr/api/explore/v2.1/catalog/datasets/fr-en-calendrier-scolaire/records',
        'source.open_meteo' => 'https://api.open-meteo.com/v1/forecast',
        'station.latitude' => '45.1232',
        'station.longitude' => '5.8773',
        'station.altitude' => '1650',
        'station.bulletin_neige' => 'https://www.chamrousse.com/ouverture-alpin-piste-remontee.html',
        'station.webcams' => 'https://www.chamrousse.com/webcams.html',
        // Bulletin d'avalanche de Météo-France (US-708, US-709) : massif 8 = Belledonne.
        'source.meteofrance_bra' => 'https://public-api.meteofrance.fr/public/DPBRA/v1/massif/BRA',
        'station.massif_bra' => '8',
        'station.bulletin_avalanche' => 'https://meteofrance.com/meteo-montagne/alpes-du-nord/risques-avalanche',
        // Dates d'ouverture et de fermeture du domaine, par saison (modifiables dans Règles de réservation).
        'station.ouverture.2026-2027' => '2026-12-05',
        'station.fermeture.2026-2027' => '2027-04-11',
        // Texte de l'annonce de la bascule écrit par un admin (vide : texte d'origine). {date}, {duree}.
        'bascule.annonce_texte' => '',
        // Redirection de tous les e-mails vers une seule adresse pendant les essais (écran E-mails).
        // Absente de la base : MAIL_REDIRIGER_VERS de partage/.env ; « aucune » : pas de redirection.
        'emails.redirection' => '',
        // Assistants IA (décisions de Pascal du 9 déc. 2026) : limites qui s'ajoutent aux règles du site.
        // Mode : « reservation » (lire et réserver), « lecture » (lecture seule) ou « coupe ». 0 = pas de limite en plus.
        'assistants.mode' => 'reservation',
        'assistants.actions_par_jour' => '3',
        'assistants.nuits_max' => '7',
        'assistants.jours_avance_max' => '60',
        'assistants.exclusives' => '1',
        'assistants.disjoncteur_par_heure' => '10',
        // Date et heure (Paris) du dernier passage automatique en lecture seule par le disjoncteur ; vide sinon.
        'assistants.disjoncte_le' => '',
    ];

    public function lire(string $cle): string
    {
        /** @var array<string, string> $valeurs */
        $valeurs = Cache::remember('parametres', 3600, fn () => DB::table('parametres')->pluck('valeur', 'cle')->all());

        return $valeurs[$cle] ?? self::DEFAUTS[$cle] ?? throw new \InvalidArgumentException("Paramètre inconnu : {$cle}");
    }

    /** Paramètre facultatif : null s'il n'existe ni en base ni par défaut. */
    public function facultatif(string $cle): ?string
    {
        try {
            return $this->lire($cle);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public function entier(string $cle): int
    {
        return max(0, (int) $this->lire($cle));
    }

    public function regleEquite(): RegleEquite
    {
        return new RegleEquite(
            $this->entier('equite.delai_maximal_jours'),
            $this->entier('equite.seuil_reservations'),
            $this->entier('equite.delai_reduit_jours'),
            $this->entier('equite.seuil_entre_vacances'),
        );
    }

    /**
     * Saison de ski dont l'année contient cette date (de septembre à août), avec ses dates
     * d'ouverture et de fermeture ; sans dates saisies, du 1er décembre au 30 avril.
     */
    public function saisonDe(\DateTimeImmutable $jour): Saison
    {
        $a = Saison::anneeDe($jour);
        $libelle = $a.'-'.($a + 1);
        $ouverture = $this->facultatif("station.ouverture.{$libelle}") ?: "{$a}-12-01";
        $fermeture = $this->facultatif("station.fermeture.{$libelle}") ?: ($a + 1).'-04-30';

        return new Saison($libelle, new \DateTimeImmutable($ouverture), new \DateTimeImmutable($fermeture));
    }

    /** Changement d'un paramètre par un admin, tracé avec les valeurs avant et après (US-604-P1). */
    public function modifier(string $cle, string $valeur, \App\Models\User $admin): void
    {
        $avant = $this->lire($cle);
        DB::table('parametres')->updateOrInsert(
            ['cle' => $cle],
            ['valeur' => $valeur, 'modifie_par' => $admin->id, 'updated_at' => now(), 'created_at' => now()],
        );
        $this->oublier();
        \App\Models\Journal::ecrire('parametre.modifie', null, ['cle' => $cle, 'avant' => $avant, 'apres' => $valeur]);
    }

    public function oublier(): void
    {
        Cache::forget('parametres');
    }
}
