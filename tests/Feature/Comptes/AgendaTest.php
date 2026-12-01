<?php

use App\Domain\Agenda\FluxAgenda;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Abonnement d'agenda personnel (US-206), décisions de Pascal du 1er déc. 2026 : calendrier à
 * part « La Narbonnaise », mes séjours avec le nombre de personnes, ceux des autres sans nom,
 * vacances attribuées et fermetures.
 */
beforeEach(function () {
    $this->travelTo('2026-12-01 10:00:00');
    creerCreneaux('2026-12-01', '2028-01-31');
    $this->claire = User::factory()->create(['prenom' => 'Claire', 'nom' => 'Durand', 'email' => 'claire@example.test']);
    $this->marc = User::factory()->create(['prenom' => 'Marc', 'nom' => 'Lambert', 'email' => 'marc@example.test']);
});

function fluxDe(User $membre): string
{
    return '/agenda/'.app(FluxAgenda::class)->jeton($membre).'.ics';
}

it('US-206-P1 renvoie un iCal valide des 12 prochains mois, dans un calendrier « La Narbonnaise »', function () {
    reserverPour($this->claire, ['2027-02-12-N', '2027-02-13-J', '2027-02-13-N'], options: ['nombre_personnes' => 4, 'commentaire' => 'Skis de rando']);
    reserverPour($this->marc, ['2027-03-06-J'], 'exclusive');
    mettreVacances('2027-02-20', '2027-02-21', 'Lignée Bleue');
    DB::table('plages')->insert(['periode_id' => periode('noel')->id, 'lignee_id' => DB::table('lignees')->value('id'), 'debut' => '2027-02-20', 'debut_type' => 'J',
        'fin' => '2027-02-21', 'fin_type' => 'N', 'saisie_par' => $this->marc->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fermetures')->insert(['debut' => '2027-04-19', 'fin' => '2027-04-23', 'motif' => 'Travaux', 'saisie_par' => $this->marc->id]);

    $reponse = $this->get(fluxDe($this->claire))->assertOk();
    $ics = (string) $reponse->getContent();

    expect($reponse->headers->get('Content-Type'))->toStartWith('text/calendar')
        ->and($ics)->toStartWith("BEGIN:VCALENDAR\r\n")->toEndWith("END:VCALENDAR\r\n")
        ->toContain('X-WR-CALNAME:La Narbonnaise')->toContain('X-APPLE-CALENDAR-COLOR:#1F4D3A')
        // Mon séjour : arrivée le 12, départ le 14 au matin (fin exclusive le 15).
        ->toContain("DTSTART;VALUE=DATE:20270212\r\nDTEND;VALUE=DATE:20270215\r\nSUMMARY:Mon séjour · 4 pers.")
        ->toContain('Skis de rando')
        ->toContain("DTSTART;VALUE=DATE:20270306\r\nDTEND;VALUE=DATE:20270307\r\nSUMMARY:🔒 Occupé (exclusive)")
        ->toContain('SUMMARY:Vacances de Noël : lignée Lignée Bleue')
        ->toContain("DTSTART;VALUE=DATE:20270419\r\nDTEND;VALUE=DATE:20270424\r\nSUMMARY:Fermé : Travaux")
        ->toContain('REFRESH-INTERVAL;VALUE=DURATION:PT1H');
});

it('US-206-N1 ne donne ni nom, ni e-mail, ni nombre de personnes, ni commentaire des autres', function () {
    reserverPour($this->marc, ['2027-03-06-N'], options: ['nombre_personnes' => 5, 'commentaire' => 'Anniversaire']);

    $ics = (string) $this->get(fluxDe($this->claire))->assertOk()->getContent();

    expect($ics)->toContain('SUMMARY:Occupé (ouverte)')
        ->not->toContain('Marc')->not->toContain('Lambert')->not->toContain('marc@example.test')
        ->not->toContain('5 pers')->not->toContain('Anniversaire');
});

it('US-206-P2 donne un nouveau lien après régénération depuis le profil ; US-206-N2 l\'ancien renvoie 404', function () {
    $ancien = fluxDe($this->claire);

    $this->actingAs($this->claire)->post('/profil/agenda')->assertRedirect('/profil#agenda');
    $nouveau = fluxDe($this->claire->fresh());

    expect($nouveau)->not->toBe($ancien)
        ->and(Journal::where('action', 'agenda.lien_regenere')->where('user_id', $this->claire->id)->exists())->toBeTrue();
    auth()->logout();
    $this->get($ancien)->assertNotFound();
    $this->get($nouveau)->assertOk();
});

it('US-206-N2 renvoie 404 pour le lien d\'un compte désactivé ou un lien inventé', function () {
    $lien = fluxDe($this->claire);
    $this->claire->forceFill(['actif' => false])->save();

    $this->get($lien)->assertNotFound();
    $this->get('/agenda/'.str_repeat('a', 40).'.ics')->assertNotFound();
    $this->get('/agenda/court.ics')->assertNotFound();
});

it('US-206-N3 refuse toute méthode autre que GET', function (string $methode) {
    $this->call($methode, fluxDe($this->claire))->assertStatus(405);
})->with(['POST', 'PUT', 'PATCH', 'DELETE']);

it('montre dans le profil les boutons Google Agenda et iPhone ou Mac, et l\'aide pour le Mac', function () {
    $jeton = app(FluxAgenda::class)->jeton($this->claire);

    $this->actingAs($this->claire)->get('/profil')->assertOk()
        ->assertSee('Ajouter à Google Agenda')
        ->assertSee('https://calendar.google.com/calendar/r?cid='.rawurlencode('webcal://'), false)
        ->assertSee('href="webcal://', false)
        ->assertSee($jeton)
        ->assertSee('Fichier → Nouvel abonnement à un calendrier');
    expect($this->claire->fresh()->agenda_jeton)->toBe($jeton)
        ->and(DB::table('users')->where('id', $this->claire->id)->value('agenda_jeton'))->not->toBe($jeton);   // chiffré en base
});
