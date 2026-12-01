<?php

use App\Domain\Parametres;
use App\Models\Journal;
use App\Models\User;

/** Écran Admin → Règles de réservation : limitation des réservations (US-310, US-311). */
beforeEach(function () {
    $this->travelTo('2026-12-01 10:00:00');
});

function corpsLimitation(array $autres = []): array
{
    return $autres + ['delai_maximal' => 0, 'seuil' => 2, 'seuil_entre_vacances' => 1, 'delai_reduit' => 14];
}

it('montre les réglages et leur explication à un admin, et pas à un membre', function () {
    $this->actingAs(User::factory()->create())->get('/admin/parametres')->assertForbidden();

    $this->actingAs(unAdmin())->get('/admin/parametres')->assertOk()
        ->assertSee('Limitation des réservations')
        ->assertSee('Comment ça marche ?')
        ->assertSee('Entre les vacances de Noël et de février')
        ->assertSee('Pas de délai maximal');
    $this->get('/admin')->assertSee('Règles de réservation');
});

it('US-604-P1 enregistre les réglages et trace chaque changement avec l\'avant et l\'après', function () {
    $this->actingAs(unAdmin())->put('/admin/parametres/limitation', corpsLimitation())
        ->assertSessionHasNoErrors()->assertRedirect('/admin/parametres');

    $regle = app(Parametres::class)->regleEquite();
    expect([$regle->delaiMaximalJours, $regle->seuilReservations, $regle->seuilEntreVacances, $regle->delaiReduitJours])->toBe([0, 2, 1, 14])
        ->and(Journal::where('action', 'parametre.modifie')->count())->toBe(3);   // le délai maximal valait déjà 0

    $this->get('/admin/parametres')->assertSee('chacun fait 2 séjours librement dans la saison 2026-2027');
    $this->get('/admin/journal')->assertOk()->assertSee('Seuil de séjours entre Noël et février');
});

it('ne trace rien quand rien ne change', function () {
    $this->actingAs(unAdmin())->put('/admin/parametres/limitation', corpsLimitation(['seuil' => 0, 'seuil_entre_vacances' => 0, 'delai_reduit' => 0]))
        ->assertSessionHas('status', 'Aucun changement.');

    expect(Journal::where('action', 'parametre.modifie')->count())->toBe(0);
});

it('refuse une valeur négative ou non entière', function (string $champ, mixed $valeur) {
    $this->actingAs(unAdmin())->put('/admin/parametres/limitation', corpsLimitation([$champ => $valeur]))
        ->assertSessionHasErrors($champ);
})->with([['seuil', -1], ['delai_reduit', 'deux'], ['delai_maximal', 5000]]);

it('refuse la modification des réglages à un membre', function () {
    $this->actingAs(User::factory()->create())->put('/admin/parametres/limitation', corpsLimitation())->assertForbidden();
});
