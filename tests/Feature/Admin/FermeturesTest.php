<?php

use App\Domain\Reservations\ReservationRefusee;
use App\Domain\Reservations\ServiceReservation;
use App\Mail\MessageSite;
use App\Models\Fermeture;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Fermetures de l'appartement (US-605), décisions de Pascal du 1er déc. 2026 : jours entiers,
 * pas de date passée, pas pendant les vacances, confirmation quand des réservations sont touchées.
 */
beforeEach(function () {
    Mail::fake();
    $this->travelTo('2026-12-01 10:00:00');
    creerCreneaux('2026-12-01', '2027-05-31');
    $this->admin = unAdmin(['prenom' => 'Ada', 'nom' => 'Admin', 'email' => 'admin@example.test']);
    $this->membre = User::factory()->create(['prenom' => 'Claire', 'nom' => 'Durand', 'email' => 'membre@example.test']);
});

function fermer(array $corps = []): Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->admin)->post('/admin/fermetures', $corps + ['debut' => '2027-04-19', 'fin' => '2027-04-23', 'motif' => 'Travaux de peinture']);
}

it('US-605-P1 ferme les créneaux avec un motif visible dans le calendrier et le détail du jour', function () {
    fermer()->assertSessionHasNoErrors()->assertRedirect('/admin/parametres')->assertSessionHas('status', 'Fermeture enregistrée.');

    $f = Fermeture::sole();
    expect($f->motif)->toBe('Travaux de peinture')->and($f->saisie_par)->toBe($this->admin->id)
        ->and(Journal::where('action', 'fermeture.creee')->where('objet_id', $f->id)->exists())->toBeTrue();

    $this->actingAs($this->membre)->get('/jour/2027-04-21')->assertOk()
        ->assertSee('L&#039;appartement est fermé : Travaux de peinture.', false)
        ->assertSee('Du lundi 19 avril 2027 au vendredi 23 avril 2027');
    $this->get('/calendrier/2027-04')->assertOk()->assertSee('Fermé · Travaux de peinture');
    $this->actingAs($this->admin)->get('/admin/journal')->assertSee('Fermeture de l&#039;appartement', false);
});

it('US-605-P2 demande confirmation, puis passe les réservations touchées « En conflit » et alerte les admins', function () {
    $resa = reserverPour($this->membre, ['2027-04-21-N', '2027-04-22-J'], options: ['nombre_personnes' => 4]);

    fermer()->assertSessionHas('fermeture_a_confirmer');
    expect(Fermeture::count())->toBe(0);
    $this->get('/admin/parametres')->assertSee('Claire Durand, du')->assertSee('Fermer quand même');

    fermer(['confirmer' => '1'])->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Fermeture enregistrée : 1 réservation est en conflit, les admins ont été prévenus par e-mail.');

    expect($resa->fresh()->en_conflit_le)->not->toBeNull();
    $alerte = Mail::sent(MessageSite::class, fn ($m) => $m->gabarit === 'admin.conflits_fermeture')->sole();
    expect($alerte->hasTo('admin@example.test'))->toBeTrue()->and($alerte->render())->toContain('Claire')->toContain('Travaux de peinture');
    $this->actingAs($this->membre)->get('/jour/2027-04-21')->assertSee('En conflit avec la fermeture : un admin va vous contacter');
    expect(app(App\Domain\Calendrier\ControleCoherence::class)->anomalies())->toBe([]);
});

it('US-605-P3 liste les fermetures avec le nombre de conflits ; « Retirer » rouvre les dates, lève le conflit et le trace', function () {
    $resa = reserverPour($this->membre, ['2027-04-21-N']);
    fermer(['confirmer' => '1']);
    fermer(['debut' => '2027-06-26', 'fin' => '2027-06-26', 'motif' => 'Assemblée générale de la SCI']);
    $f = Fermeture::where('motif', 'Travaux de peinture')->sole();

    $this->actingAs($this->admin)->get('/admin/parametres')->assertOk()
        ->assertSee('Du lundi 19 avril 2027 au vendredi 23 avril 2027')
        ->assertSee('1 réservation en conflit')
        ->assertSee('Le samedi 26 juin 2027')
        ->assertSee('Aucun conflit')
        ->assertSee('data-conflit="'.$resa->id.'"', false);

    $this->delete("/admin/fermetures/{$f->id}")->assertRedirect('/admin/parametres')->assertSessionHas('status', fn ($s) => str_contains($s, '1 conflit levé'));

    expect(Fermeture::count())->toBe(1)->and($resa->fresh()->en_conflit_le)->toBeNull()
        ->and(Journal::where('action', 'fermeture.retiree')->where('objet_id', $f->id)->exists())->toBeTrue()
        ->and(Journal::where('action', 'reservation.conflit_leve')->where('objet_id', $resa->id)->exists())->toBeTrue();
    app(ServiceReservation::class)->reserver(User::factory()->create(), [new App\Domain\Calendrier\Creneau(new DateTimeImmutable('2027-04-20'), App\Domain\Calendrier\TypeCreneau::Nuit)], 'ouverte', null, new DateTimeImmutable('2026-12-01 10:00:00'));
});

it('US-605-N1 refuse une réservation sur un créneau fermé, avec le motif', function () {
    fermer();

    expect(fn () => app(ServiceReservation::class)->reserver($this->membre, [new App\Domain\Calendrier\Creneau(new DateTimeImmutable('2027-04-20'), App\Domain\Calendrier\TypeCreneau::Jour)], 'ouverte', null, new DateTimeImmutable('2026-12-01 10:00:00')))
        ->toThrow(ReservationRefusee::class, 'Travaux de peinture');
});

it('US-605-N2 refuse une fermeture sans motif, ou qui finit avant de commencer', function (array $corps, string $erreur) {
    fermer($corps)->assertSessionHasErrors($erreur);

    expect(Fermeture::count())->toBe(0);
})->with([
    'sans motif' => [['motif' => ''], 'motif'],
    'motif blanc' => [['motif' => '   '], 'motif'],
    'fin avant début' => [['debut' => '2027-04-23', 'fin' => '2027-04-19'], 'fermeture'],
]);

it('US-605-N3 n\'annule aucune réservation automatiquement', function () {
    $resa = reserverPour($this->membre, ['2027-04-21-N']);

    fermer(['confirmer' => '1']);

    expect($resa->fresh()->annulee_le)->toBeNull();
});

it('refuse des dates passées, les vacances attribuées et une autre fermeture qui chevauche', function (array $corps, string $message) {
    mettreVacances('2027-02-13', '2027-02-28');
    Fermeture::create(['debut' => '2027-05-10', 'fin' => '2027-05-12', 'motif' => 'Location', 'saisie_par' => $this->admin->id]);

    fermer($corps)->assertSessionHasErrors(['fermeture' => $message]);

    expect(Fermeture::count())->toBe(1);
})->with([
    'passé' => [['debut' => '2026-11-30', 'fin' => '2026-12-02'], 'On ne ferme pas des dates passées.'],
    'vacances' => [['debut' => '2027-02-27', 'fin' => '2027-03-02'], 'Ces dates touchent les vacances de Noël ou de février, attribuées aux lignées : changez plutôt l\'attribution dans l\'écran Vacances.'],
    'chevauchement' => [['debut' => '2027-05-12', 'fin' => '2027-05-14'], 'Ces dates touchent déjà la fermeture du lundi 10 mai 2027 au mercredi 12 mai 2027 (« Location »).'],
]);

it('prévient le membre quand un admin maintient sa réservation malgré la fermeture', function () {
    $resa = reserverPour($this->membre, ['2027-04-21-N']);
    fermer(['confirmer' => '1']);
    Mail::fake();

    $this->actingAs($this->admin)->post("/admin/conflits/{$resa->id}", ['decision' => 'maintenir', 'motif' => 'Les peintres ne viennent pas le soir'])
        ->assertSessionHasNoErrors();

    expect($resa->fresh()->conflit_maintenu_le)->not->toBeNull();
    $mail = Mail::sent(MessageSite::class, fn ($m) => $m->gabarit === 'reservation.action_admin' && $m->hasTo('membre@example.test'))->sole();
    expect($mail->render())->toContain('malgré la fermeture de l')->toContain('Les peintres ne viennent pas le soir');
    $this->actingAs($this->membre)->get('/jour/2027-04-21')->assertSee('Maintenue malgré la fermeture');
});

it('refuse l\'écran et les actions des fermetures à un membre', function () {
    $f = Fermeture::create(['debut' => '2027-05-10', 'fin' => '2027-05-12', 'motif' => 'Location', 'saisie_par' => $this->admin->id]);

    $this->actingAs($this->membre)->post('/admin/fermetures', ['debut' => '2027-04-19', 'fin' => '2027-04-23', 'motif' => 'Travaux'])->assertForbidden();
    $this->actingAs($this->membre)->delete("/admin/fermetures/{$f->id}")->assertForbidden();

    expect(Fermeture::count())->toBe(1);
});
