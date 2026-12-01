<?php

use App\Mail\MessageSite;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Rappel 3 jours avant le séjour (US-507), décisions de Pascal du 1er déc. 2026 : 8 h 17,
 * préférence cochée par défaut, aucun rappel pour une réservation faite le jour même.
 */
beforeEach(function () {
    Mail::fake();
    $this->travelTo('2027-02-01 10:00:00');
    creerCreneaux('2027-02-01', '2027-03-31');
    $this->claire = User::factory()->create(['prenom' => 'Claire', 'email' => 'claire@example.test']);
    // Séjour du vendredi 12 au dimanche 14 février (nuits du 12 et du 13, journée du 13).
    $this->sejour = reserverPour($this->claire, ['2027-02-12-N', '2027-02-13-J', '2027-02-13-N'], options: ['nombre_personnes' => 4, 'commentaire' => 'Skis de rando']);
    // Météo connue (mise en cache comme le fait MeteoRecoin), sans appel extérieur.
    Cache::forever('meteo.recoin', ['le' => strtotime('2027-02-09 07:00:00'), 'actuel' => [], 'jours' => [
        ['date' => '2027-02-12', 'code' => 73, 'max' => -1.0, 'min' => -6.0, 'neige' => 15.0],
        ['date' => '2027-02-13', 'code' => 2, 'max' => -2.0, 'min' => -8.0, 'neige' => 2.0],
        ['date' => '2027-02-14', 'code' => 0, 'max' => 0.0, 'min' => -9.0, 'neige' => 0.0],
        ['date' => '2027-02-15', 'code' => 0, 'max' => 1.0, 'min' => -7.0, 'neige' => 0.0],
    ]]);
    Cache::forever('meteo.recoin.frais', 1);   // pas de relecture pendant le test (les dates bougent)
    $this->travelTo('2027-02-09 07:17:00');   // mardi 9 février, 8 h 17 à Paris
});

function rappels(): Illuminate\Support\Collection
{
    return Mail::sent(MessageSite::class, fn ($m) => $m->gabarit === 'reservation.rappel');
}

it('US-507-P1 envoie un rappel unique 3 jours avant, avec les créneaux et la météo prévue', function () {
    Artisan::call('sejours:rappeler');

    $mail = rappels()->sole();
    $html = $mail->render();
    expect($mail->hasTo('claire@example.test'))->toBeTrue()
        ->and($mail->envelope()->subject)->toBe('Votre séjour commence vendredi 12 février')
        ->and($html)->toContain('Bonjour Claire')
        ->toContain('Du vendredi 12 février 2027 au dimanche 14 février 2027')
        ->toContain('Nuits du 12/02, du 13/02, journée du 13/02')
        ->toContain('4 personnes')->toContain('Skis de rando')
        ->toContain('Éclaircies')->toContain('-8 °C / -2 °C')->toContain('15 cm')
        ->not->toContain('Lun. 15')
        ->toContain(route('meteo'))->toContain(route('webcams'))->toContain(route('jour', '2027-02-12'))
        ->and($this->sejour->fresh()->rappel_envoye_le)->not->toBeNull();
});

it('US-507-N1 n\'envoie rien pour une réservation annulée ou si la préférence est coupée', function () {
    $this->claire->forceFill(['recoit_rappel_sejour' => false])->save();
    $marc = User::factory()->create();
    $this->travelTo('2027-02-01 10:00:00');
    $annulee = reserverPour($marc, ['2027-02-12-J']);
    app(App\Domain\Reservations\ServiceReservation::class)->annuler($annulee, new DateTimeImmutable('2027-02-01 10:00:00'));
    $this->travelTo('2027-02-09 07:17:00');

    Artisan::call('sejours:rappeler');

    expect(rappels())->toHaveCount(0);
});

it('US-507-N2 n\'envoie pas de second rappel, même si la tâche tourne plusieurs fois', function () {
    Artisan::call('sejours:rappeler');
    Artisan::call('sejours:rappeler');
    $this->travelTo('2027-02-09 15:17:00');
    Artisan::call('sejours:rappeler');

    expect(rappels())->toHaveCount(1);
});

it('n\'envoie rien pour une réservation faite le jour même, ni pour un séjour qui commence plus tard', function () {
    $this->sejour->forceFill(['created_at' => now()->subHour()])->save();   // faite ce matin
    $this->travelTo('2027-02-01 10:00:00');
    reserverPour(User::factory()->create(), ['2027-02-14-J']);               // commence à 5 jours
    $this->travelTo('2027-02-09 07:17:00');

    Artisan::call('sejours:rappeler');

    expect(rappels())->toHaveCount(0);
});

it('donne la case du rappel dans le profil, cochée par défaut', function () {
    $this->actingAs($this->claire->fresh())->get('/profil')->assertSee('name="recoit_rappel_sejour" value="1" checked', false);

    $this->put('/profil/preferences', [])->assertRedirect();

    expect($this->claire->fresh()->recoit_rappel_sejour)->toBeFalse();
});

it('planifie le rappel chaque jour à 8 h 17, heure de Paris', function () {
    $tache = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'sejours:rappeler'));

    expect($tache)->not->toBeNull()->and($tache->expression)->toBe('17 8 * * *')->and($tache->timezone)->toBe('Europe/Paris');
});
