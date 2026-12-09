<?php

declare(strict_types=1);

namespace App\Domain\Assistants;

use App\Domain\Calendrier\Creneau;
use App\Domain\Calendrier\TypeCreneau;
use App\Domain\Emails\BoiteEnvoi;
use App\Domain\Parametres;
use App\Models\AccesAssistant;
use App\Models\Journal;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limites propres aux assistants IA (décisions de Pascal du 9 déc. 2026), en plus des règles du
 * site : réglages de l'écran admin (ReglagesAssistants) et protections fixes (config/assistants.php).
 * Chaque refus est un message clair que l'assistant peut redire au membre : ce qui bloque,
 * pourquoi, quand réessayer et quoi faire à la place.
 *
 * Les compteurs courts (minute, pause, disjoncteur) sont dans le cache de la base (pas de Redis sur
 * l'hébergement) ; la limite par jour lit le résumé quotidien (StatsAssistants), plus fiable.
 */
final class GardeAssistants
{
    public function __construct(
        private readonly Parametres $parametres,
        private readonly StatsAssistants $stats,
        private readonly BoiteEnvoi $boite,
    ) {}

    public function reglages(): ReglagesAssistants
    {
        return ReglagesAssistants::lire($this->parametres);
    }

    /**
     * Toute demande d'un membre : 30 par minute pour lui, 120 par minute pour toutes les IA ensemble.
     *
     * @return string|null le message de refus
     */
    public function avantDemande(AccesAssistant $acces): ?string
    {
        $global = 'assistants-global';
        if (RateLimiter::tooManyAttempts($global, (int) config('assistants.global_par_minute', 120))) {
            $this->limiteAtteinte('global', $acces->user_id, 'toutes les IA ensemble');

            return 'Le site reçoit trop de demandes d\'assistants en ce moment. Réessayez dans '
                .self::delai(RateLimiter::availableIn($global)).'. Le site reste utilisable directement : '.self::site().'.';
        }
        $membre = 'assistant-appels:'.$acces->user_id;
        if (RateLimiter::tooManyAttempts($membre, (int) config('assistants.appels_par_minute', 30))) {
            $this->limiteAtteinte('demandes', $acces->user_id, 'demandes par minute');

            return 'Trop de demandes en peu de temps ('.config('assistants.appels_par_minute', 30).' par minute au plus). '
                .'Réessayez dans '.self::delai(RateLimiter::availableIn($membre)).'.';
        }
        RateLimiter::hit($global, 60);
        RateLimiter::hit($membre, 60);

        return null;
    }

    /** Mode « Coupé » : plus aucun outil, lecture comprise. */
    public function coupe(): ?string
    {
        return $this->reglages()->mode === ReglagesAssistants::COUPE
            ? 'Les assistants IA sont désactivés par les administrateurs du site. Consultez et réservez directement sur le site : '.self::site().'.'
            : null;
    }

    /**
     * Avant de réserver, modifier ou annuler : interrupteur, pause après des refus en série, rafale,
     * limite par jour et disjoncteur.
     *
     * @return string|null le message de refus
     */
    public function avantAction(User $membre): ?string
    {
        $reglages = $this->reglages();
        if ($reglages->mode !== ReglagesAssistants::RESERVATION) {
            return $reglages->disjoncteLe !== null
                ? 'Les réservations par assistant sont suspendues par sécurité : il y a eu trop d\'actions en peu de temps. '
                    .'Un administrateur a été prévenu et les rétablira. En attendant, réservez, modifiez ou annulez directement sur le site : '.self::site().'.'
                : 'Les administrateurs ont mis les assistants en lecture seule : l\'assistant peut consulter le calendrier, mais pas réserver, '
                    .'modifier ni annuler. Faites-le directement sur le site : '.self::site().'.';
        }

        $pause = Cache::get('assistant-pause:'.$membre->id);
        if (is_int($pause) && $pause > now()->getTimestamp()) {
            return 'Plusieurs demandes ont été refusées coup sur coup : les actions par assistant sont en pause pour vous pendant encore '
                .self::delai($pause - now()->getTimestamp()).'. Vérifiez les dates et les règles, ou faites-le directement sur le site : '.self::site().'.';
        }

        $rafale = 'assistant-actions:'.$membre->id;
        if (RateLimiter::tooManyAttempts($rafale, (int) config('assistants.actions_par_minute', 5))) {
            $this->limiteAtteinte('actions', $membre->id, 'actions par minute');

            return 'Trop d\'actions en peu de temps ('.config('assistants.actions_par_minute', 5).' par minute au plus). '
                .'Réessayez dans '.self::delai(RateLimiter::availableIn($rafale)).'.';
        }

        if ($reglages->actionsParJour > 0 && $this->stats->actionsDuJour($membre->id) >= $reglages->actionsParJour) {
            $this->limiteAtteinte('jour', $membre->id, 'actions par jour');

            return "Vous avez fait {$reglages->actionsParJour} actions par assistant aujourd'hui (réserver, modifier et annuler comptent ensemble) : "
                .'c\'est le maximum. Réessayez demain, ou faites-le directement sur le site : '.self::site().'.';
        }

        if ($reglages->disjoncteurParHeure > 0) {
            $cle = 'assistants-disjoncteur';
            if (RateLimiter::tooManyAttempts($cle, $reglages->disjoncteurParHeure)) {
                $this->disjoncter($reglages->disjoncteurParHeure);

                return $this->avantAction($membre);
            }
        }
        RateLimiter::hit($rafale, 60);

        return null;
    }

    /**
     * Limites sur la demande elle-même : nuits, délai à l'avance, réservation exclusive.
     *
     * @param  list<Creneau>  $creneaux  vide : créneaux inchangés
     * @param  string|null  $mode  null : mode inchangé
     *
     * @throws ErreurOutil
     */
    public function verifierReservation(array $creneaux, ?string $mode, DateTimeImmutable $aujourdhui): void
    {
        $reglages = $this->reglages();
        $nuits = count(array_filter($creneaux, fn (Creneau $c) => $c->type === TypeCreneau::Nuit));
        if ($reglages->nuitsMax > 0 && $nuits > $reglages->nuitsMax) {
            throw new ErreurOutil("Une réservation par assistant est limitée à {$reglages->nuitsMax} nuits (vous en demandez {$nuits}). "
                .'Faites une réservation plus courte, ou réservez directement sur le site pour un séjour plus long : '.self::site().'.');
        }
        if ($reglages->joursAvanceMax > 0 && $creneaux !== []) {
            $premier = min(array_map(fn (Creneau $c) => $c->date->format('Y-m-d'), $creneaux));
            $limite = $aujourdhui->modify("+{$reglages->joursAvanceMax} days")->format('Y-m-d');
            if ($premier > $limite) {
                throw new ErreurOutil("Un assistant ne réserve pas plus de {$reglages->joursAvanceMax} jours à l'avance "
                    .'(au plus tard pour le '.\App\Domain\Equite\RegleEquite::dateLongue(new DateTimeImmutable($limite)).'). '
                    .'Réessayez plus tard, ou réservez directement sur le site : '.self::site().'.');
            }
        }
        if (! $reglages->exclusives && $mode === 'exclusive') {
            throw new ErreurOutil('Une réservation exclusive ne se fait pas par assistant. Choisissez le mode « ouverte », '
                .'ou réservez en exclusif directement sur le site : '.self::site().'.');
        }
    }

    /** Action acceptée : comptée pour la limite par jour et pour le disjoncteur. */
    public function actionFaite(User $membre, string $outil): void
    {
        $this->stats->compter($membre->id, $outil, actions: 1);
        if ($this->reglages()->disjoncteurParHeure > 0) {
            RateLimiter::hit('assistants-disjoncteur', 3600);
        }
    }

    /** Refus d'une action (règle du site ou limite) : au-delà de N en X minutes, pause des actions du membre. */
    public function actionRefusee(User $membre, string $outil, string $motif): void
    {
        Journal::ecrire('assistant.refus', $membre, ['outil' => $outil, 'motif' => mb_substr($motif, 0, 300)]);
        $cle = 'assistant-refus:'.$membre->id;
        RateLimiter::hit($cle, (int) config('assistants.refus_fenetre_minutes', 10) * 60);
        if (RateLimiter::attempts($cle) >= (int) config('assistants.refus_max', 5)) {
            $minutes = (int) config('assistants.pause_minutes', 15);
            Cache::put('assistant-pause:'.$membre->id, now()->addMinutes($minutes)->getTimestamp(), $minutes * 60);
            RateLimiter::clear($cle);
            $this->limiteAtteinte('pause', $membre->id, "pause de {$minutes} minutes après des refus en série");
        }
    }

    /**
     * Faux jetons : au-delà de N en une minute, l'adresse IP est bloquée (une ligne au journal par blocage).
     */
    public function jetonInvalide(string $ip): void
    {
        $cle = 'assistant-faux-jetons:'.$ip;
        RateLimiter::hit($cle, 60);
        if (RateLimiter::attempts($cle) >= (int) config('assistants.jetons_invalides_max', 20)) {
            $minutes = (int) config('assistants.blocage_ip_minutes', 15);
            Cache::put('assistant-ip-bloquee:'.$ip, now()->addMinutes($minutes)->getTimestamp(), $minutes * 60);
            RateLimiter::clear($cle);
            Journal::ecrire('assistant.ip_bloquee', null, ['minutes' => $minutes]);
            $this->stats->compter(StatsAssistants::SANS_MEMBRE, 'connexion', blocages: 1);
        }
    }

    /** @return int|null secondes restantes de blocage de cette adresse IP, sinon null */
    public function ipBloquee(string $ip): ?int
    {
        $jusqua = Cache::get('assistant-ip-bloquee:'.$ip);

        return is_int($jusqua) && $jusqua > now()->getTimestamp() ? $jusqua - now()->getTimestamp() : null;
    }

    /** @return int|null secondes avant de réessayer si l'adresse IP dépasse sa limite par minute */
    public function ipTropDemandes(string $ip): ?int
    {
        $cle = 'assistant-ip:'.$ip;
        if (RateLimiter::tooManyAttempts($cle, (int) config('assistants.ip_par_minute', 120))) {
            return RateLimiter::availableIn($cle);
        }
        RateLimiter::hit($cle, 60);

        return null;
    }

    /**
     * Disjoncteur : passage en lecture seule pour tous, une ligne au journal et un e-mail aux admins.
     * Seul un admin remet « Lire et réserver » (pas de remise en marche automatique).
     */
    private function disjoncter(int $seuil): void
    {
        $le = now('Europe/Paris')->format('Y-m-d H:i');
        foreach (['assistants.mode' => ReglagesAssistants::LECTURE, 'assistants.disjoncte_le' => $le] as $cle => $valeur) {
            DB::table('parametres')->updateOrInsert(['cle' => $cle], ['valeur' => $valeur, 'updated_at' => now(), 'created_at' => now()]);
        }
        $this->parametres->oublier();
        RateLimiter::clear('assistants-disjoncteur');

        $parMembre = DB::table('assistants_stats_jour')->join('users', 'users.id', '=', 'assistants_stats_jour.user_id')
            ->where('jour', now('Europe/Paris')->format('Y-m-d'))->where('actions', '>', 0)
            ->groupBy('users.id', 'users.prenom', 'users.nom')
            ->selectRaw('users.prenom, users.nom, SUM(actions) AS actions')->get();
        Journal::ecrire('assistant.disjoncteur', null, ['seuil' => $seuil]);
        $this->stats->compter(StatsAssistants::SANS_MEMBRE, 'disjoncteur', blocages: 1);

        $admins = BoiteEnvoi::adressesAdmins();
        if ($admins !== []) {
            $this->boite->deposer('admin.assistants_disjoncteur', $admins, [], [
                'seuil' => $seuil,
                'le' => $le,
                'membres' => $parMembre->map(fn ($m) => trim($m->prenom.' '.$m->nom).' : '.$m->actions.' action(s) aujourd\'hui')->all(),
                'lien' => route('admin.parametres').'#assistants',
            ]);
            $this->boite->envoyer();
        }
    }

    /** Une ligne au journal par épisode (pas une par demande refusée), et un blocage au résumé du jour. */
    private function limiteAtteinte(string $type, int $membre, string $libelle): void
    {
        if (Cache::add("assistant-limite:{$type}:{$membre}", 1, 60)) {
            Journal::ecrire('assistant.limite', null, ['limite' => $libelle]);
            $this->stats->compter($membre, 'limite', blocages: 1);
        }
    }

    private static function delai(int $secondes): string
    {
        $secondes = max(1, $secondes);
        if ($secondes < 60) {
            return $secondes.' seconde'.($secondes > 1 ? 's' : '');
        }
        $minutes = (int) ceil($secondes / 60);

        return $minutes.' minute'.($minutes > 1 ? 's' : '');
    }

    private static function site(): string
    {
        return rtrim((string) config('app.url'), '/').'/';
    }
}
