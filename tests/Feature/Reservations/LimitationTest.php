<?php

use App\Domain\Calendrier\Creneau as Demande;
use App\Domain\Calendrier\TypeCreneau;
use App\Domain\Parametres;
use App\Domain\Reservations\ReservationRefusee;
use App\Domain\Reservations\ServiceReservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Limitation des réservations (US-310, US-311) en saison seulement, comptée par saison,
 * avec une règle propre à la période entre les vacances de Noël et de février
 * (décisions de Pascal du 1er déc. 2026).
 */
function nuit(string $date): array
{
    return [new Demande(new DateTimeImmutable($date), TypeCreneau::Nuit)];
}

function regler(array $valeurs): void
{
    foreach ($valeurs as $cle => $valeur) {
        DB::table('parametres')->updateOrInsert(['cle' => "equite.{$cle}"], ['valeur' => (string) $valeur, 'created_at' => now(), 'updated_at' => now()]);
    }
    app(Parametres::class)->oublier();
}

beforeEach(function () {
    $this->travelTo('2026-12-01 10:00:00');
    $this->maintenant = new DateTimeImmutable('2026-12-01 10:00:00');
    creerCreneaux('2026-12-01', '2027-05-31');
    mettreVacances('2026-12-19', '2027-01-03');   // Noël
    mettreVacances('2027-02-13', '2027-02-28');   // février
    DB::table('parametres')->insert([
        ['cle' => 'station.ouverture.2026-2027', 'valeur' => '2026-12-05', 'created_at' => now(), 'updated_at' => now()],
        ['cle' => 'station.fermeture.2026-2027', 'valeur' => '2027-04-11', 'created_at' => now(), 'updated_at' => now()],
    ]);
    $this->service = app(ServiceReservation::class);
    $this->alice = User::factory()->create();
    $this->bruno = User::factory()->create();
});

it('US-310-N2 refuse une modification qui déplace une réservation au-delà du délai', function () {
    regler(['delai_maximal_jours' => 30]);
    $r = $this->service->reserver($this->alice, nuit('2026-12-12'), 'ouverte', null, $this->maintenant);

    expect(fn () => $this->service->modifier($r, nuit('2027-03-06'), 'ouverte', null, $this->maintenant))
        ->toThrow(ReservationRefusee::class, 'plus de 30 jours à l\'avance');
});

it('US-310-P3 ne limite pas un admin qui corrige la réservation d\'un membre', function () {
    regler(['delai_maximal_jours' => 30]);
    $r = $this->service->reserver($this->alice, nuit('2026-12-12'), 'ouverte', null, $this->maintenant);

    $modifiee = $this->service->modifier($r, nuit('2027-03-06'), 'ouverte', null, $this->maintenant, motifAdmin: 'Demande de la famille');

    expect($modifiee->creneaux()->value('date')->format('Y-m-d'))->toBe('2027-03-06');
});

it('soumet un admin à la règle pour ses propres réservations : pas de passe-droit', function () {
    regler(['delai_maximal_jours' => 30]);

    expect(fn () => $this->service->reserver(unAdmin(), nuit('2027-03-06'), 'ouverte', null, $this->maintenant))
        ->toThrow(ReservationRefusee::class, 'réservable à partir du');
});

it('ne limite rien hors saison', function () {
    regler(['delai_maximal_jours' => 30, 'seuil_reservations' => 1, 'delai_reduit_jours' => 14]);
    $this->service->reserver($this->alice, nuit('2027-05-08'), 'ouverte', null, $this->maintenant);

    $this->service->reserver($this->alice, nuit('2027-05-15'), 'ouverte', null, $this->maintenant);
})->throwsNoExceptions();

it('US-311-N1 limite le membre après X séjours dans la saison, avec le nombre compté et la date possible', function () {
    regler(['seuil_reservations' => 2, 'delai_reduit_jours' => 14]);
    $this->service->reserver($this->alice, nuit('2027-03-06'), 'ouverte', null, $this->maintenant);
    $this->service->reserver($this->alice, nuit('2027-03-13'), 'ouverte', null, $this->maintenant);

    expect(fn () => $this->service->reserver($this->alice, nuit('2027-03-20'), 'ouverte', null, $this->maintenant))
        ->toThrow(ReservationRefusee::class, '2 séjours dans la saison 2026-2027');
    // Un autre membre réserve librement ; Alice garde les 14 derniers jours.
    $this->service->reserver($this->bruno, nuit('2027-03-20'), 'ouverte', null, $this->maintenant);
    $this->service->reserver($this->alice, nuit('2026-12-12'), 'ouverte', null, $this->maintenant);
});

it('US-311-P3 ne compte ni les séjours annulés ni ceux hors saison', function () {
    regler(['seuil_reservations' => 1, 'delai_reduit_jours' => 14]);
    $annulee = $this->service->reserver($this->alice, nuit('2027-03-06'), 'ouverte', null, $this->maintenant);
    $this->service->annuler($annulee, $this->maintenant);
    $this->service->reserver($this->alice, nuit('2027-05-08'), 'ouverte', null, $this->maintenant);

    $this->service->reserver($this->alice, nuit('2027-03-13'), 'ouverte', null, $this->maintenant);
})->throwsNoExceptions();

it('ne compte pas la réservation modifiée contre elle-même', function () {
    regler(['seuil_reservations' => 1, 'delai_reduit_jours' => 14]);
    $r = $this->service->reserver($this->alice, nuit('2027-03-06'), 'ouverte', null, $this->maintenant);

    $this->service->modifier($r, nuit('2027-03-13'), 'ouverte', null, $this->maintenant);
})->throwsNoExceptions();

it('limite après 1 séjour entre les vacances de Noël et de février, sans toucher au reste de la saison', function () {
    regler(['seuil_entre_vacances' => 1, 'delai_reduit_jours' => 14]);
    $this->service->reserver($this->alice, nuit('2027-01-16'), 'exclusive', null, $this->maintenant);

    expect(fn () => $this->service->reserver($this->alice, nuit('2027-01-23'), 'exclusive', null, $this->maintenant))
        ->toThrow(ReservationRefusee::class, 'entre les vacances de Noël et de février');
    $this->service->reserver($this->bruno, nuit('2027-01-23'), 'exclusive', null, $this->maintenant);
    $this->service->reserver($this->alice, nuit('2027-03-06'), 'exclusive', null, $this->maintenant);
});
