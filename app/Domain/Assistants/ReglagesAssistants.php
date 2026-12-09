<?php

declare(strict_types=1);

namespace App\Domain\Assistants;

use App\Domain\Parametres;

/**
 * Réglages des assistants IA modifiables dans Admin → Règles de réservation (décisions de Pascal
 * du 9 déc. 2026). Ils s'ajoutent aux règles du site, qui restent appliquées par ServiceReservation.
 * 0 = pas de limite en plus.
 */
final class ReglagesAssistants
{
    public const RESERVATION = 'reservation';

    public const LECTURE = 'lecture';

    public const COUPE = 'coupe';

    public const MODES = [
        self::RESERVATION => 'Lire et réserver (au nom du membre)',
        self::LECTURE => 'Lecture seule',
        self::COUPE => 'Coupé',
    ];

    /** Champ du formulaire → clé du paramètre (nombres). */
    public const NOMBRES = [
        'actions_par_jour' => 'assistants.actions_par_jour',
        'nuits_max' => 'assistants.nuits_max',
        'jours_avance_max' => 'assistants.jours_avance_max',
        'disjoncteur_par_heure' => 'assistants.disjoncteur_par_heure',
    ];

    public function __construct(
        public readonly string $mode,
        public readonly int $actionsParJour,
        public readonly int $nuitsMax,
        public readonly int $joursAvanceMax,
        public readonly bool $exclusives,
        public readonly int $disjoncteurParHeure,
        public readonly ?string $disjoncteLe,
    ) {}

    public static function lire(Parametres $parametres): self
    {
        $mode = $parametres->lire('assistants.mode');

        return new self(
            array_key_exists($mode, self::MODES) ? $mode : self::RESERVATION,
            $parametres->entier('assistants.actions_par_jour'),
            $parametres->entier('assistants.nuits_max'),
            $parametres->entier('assistants.jours_avance_max'),
            $parametres->lire('assistants.exclusives') !== '0',
            $parametres->entier('assistants.disjoncteur_par_heure'),
            $parametres->lire('assistants.disjoncte_le') ?: null,
        );
    }

    /** Texte « En clair » de l'écran. */
    public function enClair(): string
    {
        if ($this->mode === self::COUPE) {
            return 'Les assistants sont coupés : ils ne lisent ni ne réservent plus rien.';
        }
        if ($this->mode === self::LECTURE) {
            return 'Les assistants lisent le calendrier, les disponibilités, les statistiques et les réservations du membre, mais ne réservent, ne modifient ni n\'annulent rien.';
        }
        $phrases = ['un assistant peut réserver, modifier ou annuler au nom d\'un membre, avec les mêmes règles que le site'];
        $phrases[] = $this->actionsParJour > 0 ? "{$this->actionsParJour} fois par jour au plus" : 'sans limite par jour';
        if ($this->nuitsMax > 0) {
            $phrases[] = "{$this->nuitsMax} nuits au plus par réservation";
        }
        if ($this->joursAvanceMax > 0) {
            $phrases[] = "jusqu'à {$this->joursAvanceMax} jours à l'avance";
        }
        if (! $this->exclusives) {
            $phrases[] = 'en réservation ouverte seulement';
        }
        $texte = ucfirst(implode(', ', $phrases)).'.';
        if ($this->disjoncteurParHeure > 0) {
            $texte .= " Si l'ensemble des assistants dépasse {$this->disjoncteurParHeure} actions en une heure, tout passe en lecture seule et les admins sont prévenus par e-mail.";
        }

        return $texte;
    }
}
