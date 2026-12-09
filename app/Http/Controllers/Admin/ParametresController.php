<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Equite\RegleEquite;
use App\Domain\Parametres;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Écran Admin → Règles de réservation : fermetures de l'appartement (US-605) et limitation des réservations (US-310, US-311), en saison
 * seulement (décisions de Pascal du 1er déc. 2026). Chaque changement est journalisé avec
 * l'ancienne et la nouvelle valeur (US-604-P1, par Parametres::modifier).
 */
final class ParametresController
{
    /** Champ du formulaire → clé du paramètre. */
    public const LIMITATION = [
        'delai_maximal' => 'equite.delai_maximal_jours',
        'seuil' => 'equite.seuil_reservations',
        'seuil_entre_vacances' => 'equite.seuil_entre_vacances',
        'delai_reduit' => 'equite.delai_reduit_jours',
    ];

    /** 3 ans au plus : une valeur plus grande est sûrement une faute de frappe. */
    private const MAXIMUM = 1095;

    public function index(Parametres $parametres, \App\Domain\Fermetures\ServiceFermetures $fermetures): View
    {
        $aujourdhui = DateTimeImmutable::createFromInterface(now('Europe/Paris')->startOfDay());
        $saison = $parametres->saisonDe($aujourdhui);
        if ($aujourdhui->format('Y-m-d') > $saison->fin->format('Y-m-d')) {
            $saison = $parametres->saisonDe($aujourdhui->modify('+1 year')); // saison terminée : on montre la suivante
        }

        return view('admin.parametres', [
            'regle' => $parametres->regleEquite(),
            'entreVacances' => \App\Domain\Equite\Saison::entreVacances($saison->libelle),
            'saison' => $saison,
            'aujourdhui' => $aujourdhui,
            // Fermetures de l'appartement (US-605-P3) : à venir avec le nombre de conflits, puis les passées.
            'fermeturesAVenir' => \App\Models\Fermeture::query()->with('auteur:id,prenom,nom')
                ->where('fin', '>=', $aujourdhui->format('Y-m-d'))->orderBy('debut')->get(),
            'fermeturesPassees' => \App\Models\Fermeture::query()
                ->where('fin', '<', $aujourdhui->format('Y-m-d'))->orderByDesc('debut')->limit(20)->get(),
            'conflitsFermeture' => $fermetures->conflits(),
        ] + self::assistants(request()));
    }

    /** Périodes de l'écran Statistiques des assistants : libellé → nombre de jours. */
    public const PERIODES_ASSISTANTS = ['14j' => 14, '30j' => 30, '4m' => 122, '2a' => 730];

    /**
     * Section « Assistants IA » (décisions de Pascal du 9 déc. 2026) : réglages, protections fixes
     * (expliquées, non modifiables ici), statistiques et accès autorisés.
     *
     * @return array<string, mixed>
     */
    private static function assistants(Request $request): array
    {
        $periode = (string) $request->query('periode_ia', '14j');
        $periode = array_key_exists($periode, self::PERIODES_ASSISTANTS) ? $periode : '14j';

        return [
            'assistants' => \App\Domain\Assistants\ReglagesAssistants::lire(app(Parametres::class)),
            'periodeIa' => $periode,
            'statsIa' => app(\App\Domain\Assistants\StatsAssistants::class)->periode(self::PERIODES_ASSISTANTS[$periode]),
            'accesIa' => \App\Models\AccesAssistant::query()->enCours()->with('user:id,prenom,nom', 'client:id,nom,domaine')
                ->orderByDesc('utilise_le')->get(),
            'actionsIaDuJour' => \Illuminate\Support\Facades\DB::table('assistants_stats_jour')
                ->where('jour', now('Europe/Paris')->format('Y-m-d'))->groupBy('user_id')
                ->selectRaw('user_id, SUM(actions) AS actions')->pluck('actions', 'user_id')->map(fn ($n) => (int) $n)->all(),
        ];
    }

    /** Réglages des assistants IA : chaque changement est journalisé (Parametres::modifier). */
    public function reglerAssistants(Request $request, Parametres $parametres): RedirectResponse
    {
        $regles = ['mode' => ['required', 'in:'.implode(',', array_keys(\App\Domain\Assistants\ReglagesAssistants::MODES))], 'exclusives' => ['required', 'in:0,1']];
        foreach (array_keys(\App\Domain\Assistants\ReglagesAssistants::NOMBRES) as $champ) {
            $regles[$champ] = ['required', 'integer', 'min:0', 'max:'.self::MAXIMUM];
        }
        $valide = $request->validate($regles, [
            'mode.*' => 'Choisissez ce que les assistants peuvent faire.',
            'exclusives.*' => 'Choisissez si les réservations exclusives sont autorisées.',
            '*.required' => 'Indiquez un nombre (0 pour aucune limite en plus).',
            '*.integer' => 'Indiquez un nombre entier de 0 à '.self::MAXIMUM.'.',
            '*.min' => 'Indiquez un nombre entier de 0 à '.self::MAXIMUM.'.',
            '*.max' => 'Indiquez un nombre entier de 0 à '.self::MAXIMUM.'.',
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $valeurs = ['assistants.mode' => (string) $valide['mode'], 'assistants.exclusives' => (string) $valide['exclusives']];
        foreach (\App\Domain\Assistants\ReglagesAssistants::NOMBRES as $champ => $cle) {
            $valeurs[$cle] = (string) (int) $valide[$champ];
        }
        // Remettre « Lire et réserver » efface l'avis du disjoncteur.
        if ($valeurs['assistants.mode'] === \App\Domain\Assistants\ReglagesAssistants::RESERVATION) {
            $valeurs['assistants.disjoncte_le'] = '';
        }
        $changes = 0;
        foreach ($valeurs as $cle => $valeur) {
            if ($parametres->lire($cle) !== $valeur) {
                $parametres->modifier($cle, $valeur, $admin);
                $changes++;
            }
        }

        return redirect()->to(route('admin.parametres').'#assistants')
            ->with('status', $changes > 0 ? 'Réglages des assistants enregistrés.' : 'Aucun changement.');
    }

    public function limitation(Request $request, Parametres $parametres): RedirectResponse
    {
        $regles = [];
        foreach (array_keys(self::LIMITATION) as $champ) {
            $regles[$champ] = ['required', 'integer', 'min:0', 'max:'.self::MAXIMUM];
        }
        $valide = $request->validate($regles, [
            '*.required' => 'Indiquez un nombre (0 pour couper la règle).',
            '*.integer' => 'Indiquez un nombre entier de 0 à '.self::MAXIMUM.'.',
            '*.min' => 'Indiquez un nombre entier de 0 à '.self::MAXIMUM.'.',
            '*.max' => 'Indiquez un nombre entier de 0 à '.self::MAXIMUM.'.',
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $changes = 0;
        foreach (self::LIMITATION as $champ => $cle) {
            $valeur = (string) (int) $valide[$champ];
            if ($parametres->lire($cle) !== $valeur) {
                $parametres->modifier($cle, $valeur, $admin);
                $changes++;
            }
        }

        return redirect()->route('admin.parametres')
            ->with('status', $changes > 0 ? 'Réglages enregistrés.' : 'Aucun changement.');
    }

    /** Texte « En clair » de l'écran, d'après les réglages enregistrés. */
    public static function enClair(RegleEquite $regle, DateTimeImmutable $aujourdhui, string $saison): string
    {
        $phrases = [];
        if ($regle->delaiMaximalJours > 0) {
            $phrases[] = "aujourd'hui, on peut réserver en saison jusqu'au "
                .RegleEquite::dateLongue($aujourdhui->modify("+{$regle->delaiMaximalJours} days"));
        } else {
            $phrases[] = "pas de délai maximal : on peut réserver toute la saison dès qu'elle est ouverte";
        }
        if ($regle->regleMultipleActive()) {
            $phrases[] = 'chacun fait '.RegleEquite::sejours($regle->seuilReservations)." librement dans la saison {$saison}, puis "
                ."ne réserve plus qu'au plus {$regle->delaiReduitJours} jours à l'avance, donc aujourd'hui jusqu'au "
                .RegleEquite::dateLongue($aujourdhui->modify("+{$regle->delaiReduitJours} days"));
        } else {
            $phrases[] = 'pas de limite pour les membres qui réservent souvent';
        }
        if ($regle->regleEntreVacancesActive()) {
            $phrases[] = 'entre les vacances de Noël et de février, '.RegleEquite::sejours($regle->seuilEntreVacances).' librement, '
                ."puis {$regle->delaiReduitJours} jours à l'avance au plus";
        }
        if ($regle->regleMultipleActive() || $regle->regleEntreVacancesActive()) {
            $phrases[] = "dans les {$regle->delaiReduitJours} derniers jours, tout le monde peut réserver";
        }

        return ucfirst(implode(' ; ', $phrases)).'. Hors saison, pas de limite.';
    }
}
