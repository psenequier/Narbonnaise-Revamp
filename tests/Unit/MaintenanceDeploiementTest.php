<?php

declare(strict_types=1);

require_once __DIR__.'/../../bootstrap/maintenance.php';

it('laisse passer la route de migration pendant la maintenance, avec ou sans reprise', function () {
    $down = (string) tempnam(sys_get_temp_dir(), 'down');
    expect(chamrousse_bloque_par_maintenance($down, '/_deploiement/migrer'))->toBeFalse()
        ->and(chamrousse_bloque_par_maintenance($down, '/_deploiement/migrer?reprise=1'))->toBeFalse();
    unlink($down);
});

it('bloque toute autre page pendant la maintenance', function () {
    $down = (string) tempnam(sys_get_temp_dir(), 'down');
    expect(chamrousse_bloque_par_maintenance($down, '/login'))->toBeTrue()
        ->and(chamrousse_bloque_par_maintenance($down, '/_deploiement/migrer/autre'))->toBeTrue()
        ->and(chamrousse_bloque_par_maintenance($down, '/?x=/_deploiement/migrer'))->toBeTrue();
    unlink($down);
});

it('ne bloque rien hors maintenance', function () {
    $absent = sys_get_temp_dir().'/aucun-fichier-down-'.bin2hex(random_bytes(4));
    expect(chamrousse_bloque_par_maintenance($absent, '/login'))->toBeFalse();
});

it('affiche la page de maintenance avec la cabine partie du temps déjà écoulé', function () {
    $down = (string) tempnam(sys_get_temp_dir(), 'down');
    $debut = (new DateTimeImmutable('2026-12-01 21:42:00', new DateTimeZone('Europe/Paris')))->getTimestamp();
    touch($down, $debut);

    $page = chamrousse_page_maintenance($down, $debut + 30);

    expect($page)->toContain('Le site remonte la pente')
        ->and($page)->toContain('--depart:-30s')
        ->and($page)->toContain('--p:0.250')
        ->and($page)->toContain('Arrivée prévue vers 21 h 44')
        ->and($page)->not->toContain('{{');
    unlink($down);
});

it('annonce une arrivée imminente quand la durée prévue est dépassée, sans aller au-delà du câble', function () {
    $down = (string) tempnam(sys_get_temp_dir(), 'down');
    touch($down, 1_000_000);

    $page = chamrousse_page_maintenance($down, 1_000_000 + 600);

    expect($page)->toContain('Arrivée d\'un instant à l\'autre')
        ->and($page)->toContain('--depart:-120s')
        ->and($page)->toContain('--p:1.000');
    unlink($down);
});
