<?php

declare(strict_types=1);

namespace App\Domain\Reservations;

use App\Domain\Calendrier\Creneau as CreneauDemande;
use App\Domain\Parametres;
use App\Models\Creneau;
use App\Models\Journal;
use App\Models\Reservation;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Réservation en cinq étapes, dans une seule transaction (RFC, règles métier) :
 * 1. verrouiller les créneaux demandés (SELECT … FOR UPDATE, ADR 006) ;
 * 2. refuser ceux d'une période de vacances, attribuée ou non, et ceux d'une fermeture ;
 * 3. vérifier la limitation des réservations (en saison seulement) ;
 * 4. refuser tout créneau déjà réservé, même par une réservation ouverte (décision du 5 nov. 2026) ;
 * 5. enregistrer, journaliser ; l'e-mail part après la réponse.
 *
 * La modification suit les mêmes étapes en ignorant la réservation modifiée.
 */
final class ServiceReservation
{
    public const PERSONNES_MAX = 50;

    public function __construct(private readonly Parametres $parametres) {}

    /**
     * @param  list<CreneauDemande>  $demandes
     */
    public function reserver(
        User $membre,
        array $demandes,
        string $mode,
        ?string $commentaire,
        DateTimeImmutable $maintenant,
        ?int $nombrePersonnes = null,
        ?string $invites = null,
    ): Reservation {
        $demandes = $this->normaliser($demandes, $mode, $nombrePersonnes);

        return DB::transaction(function () use ($membre, $demandes, $mode, $commentaire, $maintenant, $nombrePersonnes, $invites) {
            $creneaux = $this->verrouiller($demandes);
            $this->verifier($membre, $creneaux, $mode, $maintenant, null);

            $reservation = new Reservation([
                'mode' => $mode, 'commentaire' => $commentaire,
                'nombre_personnes' => $nombrePersonnes, 'invites' => $invites,
            ]);
            $reservation->user_id = $membre->id;
            $reservation->save();
            $reservation->creneaux()->attach($creneaux->pluck('id'));

            Journal::ecrire('reservation.creee', $reservation, [
                'creneaux' => array_map(fn (CreneauDemande $d) => $d->cle(), $demandes),
                'mode' => $mode,
                'nombre_personnes' => $nombrePersonnes,
            ]);

            return $reservation;
        }, attempts: 3); // un interblocage MySQL est rejoué, pas montré au membre
    }

    /**
     * US-305 : seul le réservant modifie sa réservation (le contrôle d'accès
     * est fait par la policy avant l'appel). Tout ou rien : un refus laisse
     * la réservation d'origine intacte.
     *
     * @param  list<CreneauDemande>  $demandes
     */
    public function modifier(
        Reservation $reservation,
        array $demandes,
        string $mode,
        ?string $commentaire,
        DateTimeImmutable $maintenant,
        ?int $nombrePersonnes = null,
        ?string $invites = null,
        ?string $motifAdmin = null,
    ): Reservation {
        $demandes = $this->normaliser($demandes, $mode, $nombrePersonnes);

        return DB::transaction(function () use ($reservation, $demandes, $mode, $commentaire, $maintenant, $nombrePersonnes, $invites, $motifAdmin) {
            /** @var Reservation $verrouillee */
            $verrouillee = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $this->exigerModifiable($verrouillee, $maintenant, $motifAdmin !== null);

            $creneaux = $this->verrouiller($demandes);
            /** @var User $membre */
            $membre = $verrouillee->user()->firstOrFail();
            // Un admin qui corrige la réservation d'un membre n'est pas limité (US-310-P3).
            $this->verifier($membre, $creneaux, $mode, $maintenant, $verrouillee, parAdmin: $motifAdmin !== null);

            $avant = $this->instantane($verrouillee);
            $verrouillee->fill([
                'mode' => $mode, 'commentaire' => $commentaire,
                'nombre_personnes' => $nombrePersonnes, 'invites' => $invites,
            ])->save();
            $verrouillee->creneaux()->sync($creneaux->pluck('id'));

            Journal::ecrire('reservation.modifiee', $verrouillee, array_filter([
                'avant' => $avant, 'apres' => $this->instantane($verrouillee), 'motif_admin' => $motifAdmin,
            ], fn ($v) => $v !== null));

            return $verrouillee;
        }, attempts: 3);
    }

    /** US-306 : à l'annulation, les créneaux redeviennent libres. */
    public function annuler(Reservation $reservation, DateTimeImmutable $maintenant, ?string $motifAdmin = null): void
    {
        DB::transaction(function () use ($reservation, $maintenant, $motifAdmin) {
            /** @var Reservation $verrouillee */
            $verrouillee = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $this->exigerModifiable($verrouillee, $maintenant, $motifAdmin !== null);

            $verrouillee->annulee_le = \Illuminate\Support\Carbon::instance($maintenant);
            $verrouillee->save();

            Journal::ecrire('reservation.annulee', $verrouillee, array_filter([
                'avant' => $this->instantane($verrouillee), 'motif_admin' => $motifAdmin,
            ], fn ($v) => $v !== null));
        }, attempts: 3);
    }

    /** Une réservation est « passée » quand son dernier créneau est avant aujourd'hui. */
    public function estPassee(Reservation $reservation, DateTimeImmutable $maintenant): bool
    {
        $dernier = $reservation->creneaux()->reorder()->orderByDesc('date')->first();

        return $dernier === null || $dernier->date->format('Y-m-d') < $maintenant->format('Y-m-d');
    }

    /**
     * @param  list<CreneauDemande>  $demandes
     * @return list<CreneauDemande>
     */
    private function normaliser(array $demandes, string $mode, ?int $nombrePersonnes): array
    {
        if ($demandes === []) {
            throw new ReservationRefusee('Choisissez au moins un créneau.');
        }
        if (! in_array($mode, ['ouverte', 'exclusive'], true)) {
            throw new ReservationRefusee('Mode de réservation inconnu.');
        }
        if ($nombrePersonnes !== null && ($nombrePersonnes < 1 || $nombrePersonnes > self::PERSONNES_MAX)) {
            throw new ReservationRefusee('Le nombre de personnes doit être compris entre 1 et '.self::PERSONNES_MAX.'.');
        }

        $uniques = [];
        foreach ($demandes as $d) {
            $uniques[$d->cle()] = $d;
        }
        ksort($uniques);

        return array_values($uniques);
    }

    /**
     * Limitation des réservations : délai maximal et membres qui réservent souvent, comptés
     * par saison (séjours non annulés du membre dont un créneau tombe dans la saison).
     *
     * @param  Collection<int, Creneau>  $creneaux
     */
    private function verifierLimitation(User $membre, Collection $creneaux, DateTimeImmutable $maintenant, ?Reservation $exclue, bool $parAdmin): void
    {
        $regle = $this->parametres->regleEquite();
        // Une date passée est refusée à tous, admins compris, même hors saison (US-301-N3).
        $verdict = $regle->verifier($maintenant, DateTimeImmutable::createFromInterface($creneaux->firstOrFail()->date), 0);
        if (! $verdict->accepte) {
            throw new ReservationRefusee((string) $verdict->motif);
        }
        if ($parAdmin) {
            return;
        }

        // Premier créneau demandé qui tombe dans la saison de ski de son année.
        $saison = null;
        $premierEnSaison = null;
        foreach ($creneaux as $c) {
            $jour = DateTimeImmutable::createFromInterface($c->date);
            $s = $this->parametres->saisonDe($jour);
            if ($s->contient($jour)) {
                [$saison, $premierEnSaison] = [$s, $jour];
                break;
            }
        }

        if ($saison === null || $premierEnSaison === null) {
            return; // hors saison : pas de limite
        }

        $sejours = 0;
        if ($regle->regleMultipleActive()) {
            $sejours = Reservation::query()
                ->actives()
                ->where('user_id', $membre->id)
                ->when($exclue, fn ($q, Reservation $e) => $q->whereKeyNot($e->id))
                ->whereHas('creneaux', fn ($q) => $q->whereBetween('date', [
                    $saison->debut->format('Y-m-d'), $saison->fin->format('Y-m-d'),
                ]))
                ->count();
        }

        // Le délai se compte jusqu'au premier créneau demandé qui tombe dans la saison.
        $verdict = $regle->verifier($maintenant, $premierEnSaison, $sejours, $saison->libelle);
        if (! $verdict->accepte) {
            throw new ReservationRefusee((string) $verdict->motif);
        }

        // Entre les vacances de Noël et de février : seuil propre, compté sur cette période.
        $entre = $regle->regleEntreVacancesActive() ? \App\Domain\Equite\Saison::entreVacances($saison->libelle) : null;
        if ($entre === null) {
            return;
        }
        $premierEntre = $creneaux->first(fn (Creneau $c) => $c->date->format('Y-m-d') >= $entre[0] && $c->date->format('Y-m-d') <= $entre[1]);
        if ($premierEntre === null) {
            return;
        }
        $sejoursEntre = Reservation::query()
            ->actives()
            ->where('user_id', $membre->id)
            ->when($exclue, fn ($q, Reservation $e) => $q->whereKeyNot($e->id))
            ->whereHas('creneaux', fn ($q) => $q->whereBetween('date', $entre))
            ->count();
        $verdict = $regle->verifierEntreVacances($maintenant, DateTimeImmutable::createFromInterface($premierEntre->date), $sejoursEntre);
        if (! $verdict->accepte) {
            throw new ReservationRefusee((string) $verdict->motif);
        }
    }

    /** Un admin peut corriger une réservation passée (US-305-N3 ne vise que les membres). */
    private function exigerModifiable(Reservation $reservation, DateTimeImmutable $maintenant, bool $parAdmin = false): void
    {
        if ($reservation->annulee_le !== null) {
            throw new ReservationRefusee('Cette réservation est déjà annulée.');
        }
        if (! $parAdmin && $this->estPassee($reservation, $maintenant)) {
            throw new ReservationRefusee('Cette réservation est passée : elle ne peut plus être modifiée.');
        }
    }

    /** @param Collection<int, Creneau> $creneaux */
    private function verifier(User $membre, Collection $creneaux, string $mode, DateTimeImmutable $maintenant, ?Reservation $exclue, bool $parAdmin = false): void
    {
        // 2. Vacances et fermetures
        if ($creneaux->contains(fn (Creneau $c) => $c->periode_id !== null)) {
            throw new ReservationRefusee('Les vacances de Noël et de février ne se réservent pas : elles sont attribuées par les admins.');
        }
        $premier = $creneaux->firstOrFail();
        $dernier = $creneaux->reverse()->firstOrFail();
        $fermee = \App\Models\Fermeture::query()
            ->where('debut', '<=', $dernier->date->format('Y-m-d'))
            ->where('fin', '>=', $premier->date->format('Y-m-d'))
            ->orderBy('debut')
            ->first();
        if ($fermee !== null) {
            // US-605-N1 : le motif et les dates de la fermeture sont donnés au membre.
            throw new ReservationRefusee("L'appartement est fermé sur une partie de ces dates ({$fermee->periode()} : {$fermee->motif}).");
        }

        // 3. Limitation des réservations (US-310, US-311), pour les dates de la saison seulement.
        //    Un admin y est soumis pour lui-même : pas de passe-droit (décision du 1er déc. 2026).
        $this->verifierLimitation($membre, $creneaux, $maintenant, $exclue, $parAdmin);

        // 4. Conflits
        $existantes = DB::table('reservation_creneau as rc')
            ->join('reservations as r', 'r.id', '=', 'rc.reservation_id')
            ->whereIn('rc.creneau_id', $creneaux->pluck('id'))
            ->whereNull('r.annulee_le')
            ->when($exclue, fn ($q, Reservation $e) => $q->where('r.id', '!=', $e->id))
            ->get(['r.mode', 'r.user_id']);
        // Un créneau déjà réservé ne se réserve plus, que la réservation soit ouverte ou exclusive.
        if ($existantes->contains('user_id', $membre->id)) {
            throw new ReservationRefusee('Vous avez déjà réservé un de ces créneaux.');
        }
        if ($existantes->isNotEmpty()) {
            throw new ReservationRefusee('Un de ces créneaux est déjà réservé : choisissez des créneaux libres.');
        }
    }

    /** @return array<string, mixed> */
    private function instantane(Reservation $r): array
    {
        return [
            'mode' => $r->mode,
            'nombre_personnes' => $r->nombre_personnes,
            'creneaux' => $r->creneaux()->get()->map(fn (Creneau $c) => $c->date->format('Y-m-d').'-'.$c->type)->all(),
        ];
    }

    /**
     * @param  list<CreneauDemande>  $demandes
     * @return Collection<int, Creneau>
     */
    private function verrouiller(array $demandes): Collection
    {
        $creneaux = Creneau::query()
            ->where(function ($q) use ($demandes) {
                foreach ($demandes as $d) {
                    $q->orWhere(fn ($w) => $w->whereDate('date', $d->date->format('Y-m-d'))->where('type', $d->type->value));
                }
            })
            ->orderBy('date')->orderBy('type')
            ->lockForUpdate()
            ->get();

        // Un créneau absent = année scolaire pas encore ouverte.
        if ($creneaux->count() !== count($demandes)) {
            throw new ReservationRefusee('Ces dates ne sont pas encore ouvertes à la réservation.');
        }

        return $creneaux;
    }
}
