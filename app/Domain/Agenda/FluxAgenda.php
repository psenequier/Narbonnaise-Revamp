<?php

declare(strict_types=1);

namespace App\Domain\Agenda;

use App\Domain\Emails\Ics;
use App\Models\Journal;
use App\Models\Reservation;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Abonnement d'agenda personnel (US-206), décisions de Pascal du 1er déc. 2026 : un calendrier à
 * part « La Narbonnaise », en lecture seule, du mois passé aux 12 prochains mois. Mes séjours
 * avec le nombre de personnes ; ceux des autres « Occupé » sans nom, sans nombre ni commentaire
 * (US-206-N1) ; les vacances attribuées (lignée) et les fermetures (motif).
 *
 * Le jeton est gardé chiffré (pour réafficher le lien dans le profil) et par son empreinte
 * SHA-256 (pour retrouver le membre sans déchiffrer). Un séjour s'affiche en journées entières,
 * de l'arrivée au départ : une nuit finit le lendemain matin.
 */
final class FluxAgenda
{
    public const NOM = 'La Narbonnaise';

    /** Couleur forêt de la charte Alpage. */
    public const COULEUR = '#1F4D3A';

    /** Jeton du membre, créé à la première demande. */
    public function jeton(User $membre): string
    {
        if (is_string($membre->agenda_jeton) && $membre->agenda_jeton !== '') {
            return $membre->agenda_jeton;
        }

        return $this->nouveauJeton($membre);
    }

    /** US-206-P2, N2 : un nouveau jeton ; l'ancien lien cesse de fonctionner. */
    public function regenerer(User $membre): string
    {
        $jeton = $this->nouveauJeton($membre);
        Journal::ecrire('agenda.lien_regenere', $membre);

        return $jeton;
    }

    /** Membre actif du jeton, ou null (US-206-N2 : lien remplacé ou compte désactivé). */
    public function membre(string $jeton): ?User
    {
        if (strlen($jeton) !== 40 || ! ctype_alnum($jeton)) {
            return null;
        }

        return User::query()->where('agenda_empreinte', hash('sha256', $jeton))->where('actif', true)->first();
    }

    /** Le fichier iCalendar du membre. */
    public function contenu(User $membre, DateTimeImmutable $aujourdhui): string
    {
        $du = $aujourdhui->modify('first day of last month')->format('Y-m-d');
        $au = $aujourdhui->modify('+12 months')->format('Y-m-d');
        $site = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $evenements = [];

        $reservations = Reservation::query()->actives()
            ->whereHas('creneaux', fn ($q) => $q->whereBetween('date', [$du, $au]))
            ->with('creneaux')->orderBy('id')->get();
        foreach ($reservations as $r) {
            $premier = $r->creneaux->first();
            $dernier = $r->creneaux->last();
            if ($premier === null || $dernier === null) {
                continue;
            }
            $debut = $premier->date->format('Y-m-d');
            $evenement = [
                'uid' => "reservation-{$r->id}@{$site}",
                'debut' => $debut,
                'fin' => self::finExclusive($dernier->date->format('Y-m-d'), $dernier->type),
                'url' => route('jour', $debut),
            ];
            if ($r->user_id === $membre->id) {
                $evenements[] = $evenement + [
                    'titre' => 'Mon séjour'.($r->nombre_personnes !== null ? ' · '.$r->nombre_personnes.' pers.' : ''),
                    'description' => implode("\n", array_filter([
                        self::creneaux($r),
                        'Réservation '.($r->mode === 'exclusive' ? 'exclusive' : 'ouverte'),
                        $r->commentaire !== null && trim($r->commentaire) !== '' ? '« '.trim($r->commentaire).' »' : null,
                    ])),
                ];
            } else {
                // US-206-N1 : ni nom, ni e-mail, ni nombre de personnes, ni commentaire.
                $evenements[] = $evenement + [
                    'titre' => $r->mode === 'exclusive' ? '🔒 Occupé (exclusive)' : 'Occupé (ouverte)',
                    'description' => 'Réservation '.($r->mode === 'exclusive' ? 'exclusive' : 'ouverte'),
                ];
            }
        }

        $plages = DB::table('plages as p')
            ->join('lignees as l', 'l.id', '=', 'p.lignee_id')
            ->join('periodes_vacances as v', 'v.id', '=', 'p.periode_id')
            ->where('p.debut', '<=', $au)->where('p.fin', '>=', $du)
            ->orderBy('p.debut')
            ->get(['p.id', 'p.debut', 'p.fin', 'p.fin_type', 'l.nom as lignee', 'v.nom as periode']);
        foreach ($plages as $p) {
            $vacances = $p->periode === 'noel' ? 'Vacances de Noël' : 'Vacances de février';
            $evenements[] = [
                'uid' => "plage-{$p->id}@{$site}",
                'debut' => substr((string) $p->debut, 0, 10),
                'fin' => self::finExclusive(substr((string) $p->fin, 0, 10), (string) $p->fin_type),
                'titre' => "{$vacances} : lignée {$p->lignee}",
                'description' => 'Vacances attribuées à la lignée '.$p->lignee,
            ];
        }

        $fermetures = DB::table('fermetures')->where('debut', '<=', $au)->where('fin', '>=', $du)->orderBy('debut')
            ->get(['id', 'debut', 'fin', 'motif']);
        foreach ($fermetures as $f) {
            $evenements[] = [
                'uid' => "fermeture-{$f->id}@{$site}",
                'debut' => substr((string) $f->debut, 0, 10),
                'fin' => (new DateTimeImmutable(substr((string) $f->fin, 0, 10)))->modify('+1 day')->format('Y-m-d'),
                'titre' => 'Fermé : '.$f->motif,
                'description' => 'L\'appartement est fermé : '.$f->motif,
            ];
        }

        return Ics::calendrier(self::NOM, self::COULEUR, $evenements);
    }

    /** Lendemain du dernier jour affiché : une nuit finit le lendemain matin. */
    public static function finExclusive(string $dernierJour, string $type): string
    {
        return (new DateTimeImmutable($dernierJour))->modify($type === 'N' ? '+2 days' : '+1 day')->format('Y-m-d');
    }

    /** « Nuits du 12/02 et du 13/02, journée du 13/02 ». */
    public static function creneaux(Reservation $r): string
    {
        $nuits = [];
        $journees = [];
        foreach ($r->creneaux as $c) {
            if ($c->type === 'N') {
                $nuits[] = $c->date->format('d/m');
            } else {
                $journees[] = $c->date->format('d/m');
            }
        }
        $parties = [];
        if ($nuits !== []) {
            $parties[] = (count($nuits) > 1 ? 'Nuits du ' : 'Nuit du ').implode(', du ', $nuits);
        }
        if ($journees !== []) {
            $parties[] = (count($journees) > 1 ? 'journées du ' : 'journée du ').implode(', du ', $journees);
        }

        return ucfirst(implode(', ', $parties));
    }

    private function nouveauJeton(User $membre): string
    {
        $jeton = Str::random(40);
        $membre->forceFill(['agenda_jeton' => $jeton, 'agenda_empreinte' => hash('sha256', $jeton)])->save();

        return $jeton;
    }
}
