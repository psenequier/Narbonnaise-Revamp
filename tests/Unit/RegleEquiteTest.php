<?php

use App\Domain\Equite\RegleEquite;

beforeEach(function () {
    $this->aujourdhui = new DateTimeImmutable('2026-12-01');
    $this->saison = '2026-2027';
});

it('US-311-N1 refuse J+15 au membre qui a 6 séjours dans la saison quand X = 5 et Y = 14', function () {
    $verdict = (new RegleEquite(0, 5, 14))->verifier($this->aujourdhui, $this->aujourdhui->modify('+15 days'), 6, $this->saison);

    expect($verdict->accepte)->toBeFalse()
        ->and($verdict->motif)->toContain('6 séjours dans la saison 2026-2027')   // nombre compté
        ->and($verdict->motif)->toContain('mercredi 2 décembre 2026');            // date à partir de laquelle c'est possible
});

it('US-311-N2 accepte J+14 mais pas J+15 dans le même cas', function () {
    $regle = new RegleEquite(0, 5, 14);

    expect($regle->verifier($this->aujourdhui, $this->aujourdhui->modify('+14 days'), 6, $this->saison)->accepte)->toBeTrue()
        ->and($regle->verifier($this->aujourdhui, $this->aujourdhui->modify('+15 days'), 6, $this->saison)->accepte)->toBeFalse();
});

it('US-311-P1 laisse réserver à J+60 le membre qui a moins de X séjours (après X séjours seulement)', function () {
    $regle = new RegleEquite(0, 5, 14);

    // Choix de Pascal du 1er déc. 2026 : X séjours libres, le suivant est limité.
    expect($regle->verifier($this->aujourdhui, $this->aujourdhui->modify('+60 days'), 4, $this->saison)->accepte)->toBeTrue()
        ->and($regle->verifier($this->aujourdhui, $this->aujourdhui->modify('+60 days'), 5, $this->saison)->accepte)->toBeFalse();
});

it('US-311-P2 désactive la règle quand X ou Y vaut 0', function (int $x, int $y) {
    $regle = new RegleEquite(0, $x, $y);

    expect($regle->regleMultipleActive())->toBeFalse()
        ->and($regle->verifier($this->aujourdhui, $this->aujourdhui->modify('+120 days'), 99, $this->saison)->accepte)->toBeTrue();
})->with([[0, 14], [5, 0], [0, 0]]);

it('US-310-P1 accepte une réservation à J+90 avec un délai de 90 jours', function () {
    expect((new RegleEquite(90))->verifier($this->aujourdhui, $this->aujourdhui->modify('+90 days'), 0, $this->saison)->accepte)->toBeTrue();
});

it('US-310-N1 refuse J+91 avec un délai de 90 jours, avec la règle et la date possible', function () {
    $verdict = (new RegleEquite(90))->verifier($this->aujourdhui, $this->aujourdhui->modify('+91 days'), 0, $this->saison);

    expect($verdict->accepte)->toBeFalse()
        ->and($verdict->motif)->toContain('plus de 90 jours à l\'avance')
        ->and($verdict->motif)->toContain('mercredi 2 décembre 2026');
});

it('US-310-P2 n\'applique aucun délai quand il vaut 0', function () {
    expect((new RegleEquite(0))->verifier($this->aujourdhui, $this->aujourdhui->modify('+130 days'), 0, $this->saison)->accepte)->toBeTrue();
});

it('ne limite rien hors saison', function () {
    expect((new RegleEquite(30, 1, 14, 1))->verifier($this->aujourdhui, $this->aujourdhui->modify('+300 days'), 99)->accepte)->toBeTrue();
});

it('US-301-N3 refuse une date passée, même hors saison', function () {
    expect((new RegleEquite)->verifier($this->aujourdhui, $this->aujourdhui->modify('-1 day'), 0)->accepte)->toBeFalse();
});

it('compare des jours civils quel que soit le fuseau des deux dates', function () {
    $regle = new RegleEquite;
    $aujourdhuiParis = new DateTimeImmutable('2026-11-02 00:30', new DateTimeZone('Europe/Paris'));
    $hierUtc = new DateTimeImmutable('2026-11-01', new DateTimeZone('UTC'));

    expect($regle->verifier($aujourdhuiParis, $hierUtc, 0)->accepte)->toBeFalse()
        ->and($regle->verifier($aujourdhuiParis, new DateTimeImmutable('2026-11-02', new DateTimeZone('UTC')), 0)->accepte)->toBeTrue();
});

it('limite après le seuil propre à la période entre Noël et février', function () {
    $regle = new RegleEquite(0, 0, 14, 1);
    $loin = new DateTimeImmutable('2027-01-23');

    expect($regle->regleEntreVacancesActive())->toBeTrue()
        ->and($regle->verifierEntreVacances($this->aujourdhui, $loin, 0)->accepte)->toBeTrue()
        ->and($regle->verifierEntreVacances($this->aujourdhui, $loin, 1)->accepte)->toBeFalse()
        ->and($regle->verifierEntreVacances($this->aujourdhui, $loin, 1)->motif)->toContain('entre les vacances de Noël et de février')
        ->and($regle->verifierEntreVacances($this->aujourdhui, $this->aujourdhui->modify('+14 days'), 1)->accepte)->toBeTrue();
});

it('écrit les dates en toutes lettres, avec « 1er »', function () {
    expect(RegleEquite::dateLongue(new DateTimeImmutable('2027-03-01')))->toBe('lundi 1er mars 2027')
        ->and(RegleEquite::dateLongue(new DateTimeImmutable('2027-01-03')))->toBe('dimanche 3 janvier 2027');
});
