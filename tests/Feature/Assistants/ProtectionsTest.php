<?php

use App\Domain\Affichage\LectureJournal;
use App\Mail\MessageSite;
use App\Models\Journal;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/*
 * Sécurisation des assistants IA (décisions de Pascal du 9 déc. 2026) :
 * US-1005 réglages admin, US-1006 limites propres aux assistants, US-1007 protections automatiques,
 * US-1008 confirmation hors assistant, US-1009 suivi par les admins.
 */

beforeEach(function () {
    $this->travelTo('2026-11-02 10:00:00');
    Notification::fake();
    creerCreneaux('2026-11-01', '2027-03-31');
    $this->alice = User::factory()->create(['prenom' => 'Alice', 'nom' => 'Martin']);
    $this->admin = User::factory()->admin()->create(['prenom' => 'Ada', 'nom' => 'Admin']);
    $this->jeton = connecterAssistant($this->alice, reservation: true)['access_token'];
});

function reserverIa(string $jeton, array $creneaux, string $mode = 'ouverte'): array
{
    return outilMcp($jeton, 'reserver', ['creneaux' => $creneaux, 'mode' => $mode, 'nombre_personnes' => 2]);
}

function reglerIa(array $valeurs): \Illuminate\Testing\TestResponse
{
    return test()->put('/admin/parametres/assistants', $valeurs + [
        'mode' => 'reservation', 'actions_par_jour' => 3, 'nuits_max' => 7, 'jours_avance_max' => 60,
        'exclusives' => '1', 'disjoncteur_par_heure' => 10,
    ]);
}

// ---- US-1005 · Régler les assistants (Admin → Règles de réservation) ----

it('US-1005-P1 enregistre les réglages des assistants, les journalise et les explique en clair', function () {
    $this->actingAs($this->admin)->get('/admin/parametres')->assertOk()
        ->assertSee('Assistants IA')->assertSee('Protections automatiques des assistants')
        ->assertSee('3 fois par jour au plus, 7 nuits au plus par réservation, jusqu&#039;à 60 jours à l&#039;avance', false);

    reglerIa(['actions_par_jour' => 5, 'nuits_max' => 0, 'exclusives' => '0'])->assertRedirect()->assertSessionHasNoErrors();

    expect(DB::table('parametres')->where('cle', 'assistants.actions_par_jour')->value('valeur'))->toBe('5')
        ->and(Journal::where('action', 'parametre.modifie')->get()->pluck('details.cle')->all())
        ->toContain('assistants.actions_par_jour', 'assistants.nuits_max', 'assistants.exclusives');
    $this->actingAs($this->admin)->get('/admin/parametres')->assertSee('5 fois par jour au plus')->assertSee('en réservation ouverte seulement');
});

it('US-1005-P2 en lecture seule, l\'assistant consulte mais ne réserve pas, avec un message clair', function () {
    $this->actingAs($this->admin);
    reglerIa(['mode' => 'lecture'])->assertSessionHasNoErrors();

    expect(outilMcp($this->jeton, 'calendrier', ['du' => '2026-11-14', 'au' => '2026-11-15'])['isError'])->toBeFalse();
    $refus = reserverIa($this->jeton, ['2026-11-14-N']);
    expect($refus['isError'])->toBeTrue()
        ->and($refus['content'][0]['text'])->toContain('lecture seule')->toContain(rtrim((string) config('app.url'), '/').'/')
        ->and(Reservation::count())->toBe(0);
});

it('US-1005-P3 coupé, aucun outil ne répond, avec un message clair', function () {
    $this->actingAs($this->admin);
    reglerIa(['mode' => 'coupe'])->assertSessionHasNoErrors();

    $refus = outilMcp($this->jeton, 'calendrier', ['du' => '2026-11-14', 'au' => '2026-11-15']);
    expect($refus['isError'])->toBeTrue()->and($refus)->not->toHaveKey('structuredContent')
        ->and($refus['content'][0]['text'])->toStartWith('Les assistants IA sont désactivés par les administrateurs du site.');
});

it('US-1005-N1 refuse une valeur invalide et réserve l\'écran aux admins', function () {
    $this->actingAs($this->admin);
    reglerIa(['actions_par_jour' => -1, 'mode' => 'tout'])->assertSessionHasErrors(['actions_par_jour', 'mode']);
    expect(DB::table('parametres')->where('cle', 'like', 'assistants.%')->count())->toBe(0);

    $this->actingAs($this->alice);
    reglerIa(['mode' => 'coupe'])->assertForbidden();
});

// ---- US-1006 · Limites propres aux assistants ----

it('US-1006-P1 limite les actions par membre et par jour, puis les rouvre le lendemain', function () {
    foreach (['2026-11-14-N', '2026-11-15-N', '2026-11-16-N'] as $cle) {
        expect(reserverIa($this->jeton, [$cle])['isError'])->toBeFalse();
    }
    $refus = reserverIa($this->jeton, ['2026-11-17-N']);
    expect($refus['isError'])->toBeTrue()
        ->and($refus['content'][0]['text'])->toStartWith('Vous avez fait 3 actions par assistant aujourd\'hui')
        ->and(Reservation::count())->toBe(3)
        ->and(Journal::where('action', 'assistant.limite')->count())->toBe(1);

    $this->travelTo('2026-11-03 09:00:00');
    $jeton = connecterAssistant($this->alice, reservation: true)['access_token'];
    expect(reserverIa($jeton, ['2026-11-17-N'])['isError'])->toBeFalse();
});

it('US-1006-P2 limite le nombre de nuits d\'une réservation par assistant', function () {
    $nuits = array_map(fn ($j) => sprintf('2026-11-%02d-N', $j), range(10, 17));
    $refus = reserverIa($this->jeton, $nuits);

    expect($refus['isError'])->toBeTrue()
        ->and($refus['content'][0]['text'])->toStartWith('Une réservation par assistant est limitée à 7 nuits (vous en demandez 8).')
        ->and(reserverIa($this->jeton, array_slice($nuits, 0, 7))['isError'])->toBeFalse();
});

it('US-1006-P3 limite le délai à l\'avance d\'une réservation par assistant', function () {
    $refus = reserverIa($this->jeton, ['2027-01-09-N']);

    expect($refus['isError'])->toBeTrue()
        ->and($refus['content'][0]['text'])->toStartWith('Un assistant ne réserve pas plus de 60 jours à l\'avance (au plus tard pour le vendredi 1er janvier 2027).')
        ->and(reserverIa($this->jeton, ['2026-12-31-N'])['isError'])->toBeFalse();
});

it('US-1006-P4 peut réserver les réservations exclusives au site', function () {
    $this->actingAs($this->admin);
    reglerIa(['exclusives' => '0']);

    $refus = reserverIa($this->jeton, ['2026-11-14-N'], 'exclusive');
    expect($refus['isError'])->toBeTrue()->and($refus['content'][0]['text'])->toStartWith('Une réservation exclusive ne se fait pas par assistant.')
        ->and(reserverIa($this->jeton, ['2026-11-14-N'], 'ouverte')['isError'])->toBeFalse();
});

it('US-1006-P5 le disjoncteur passe les assistants en lecture seule et prévient les admins une fois', function () {
    $this->actingAs($this->admin);
    reglerIa(['disjoncteur_par_heure' => 2, 'actions_par_jour' => 0]);
    $bruno = User::factory()->create(['prenom' => 'Bruno']);
    $jetonBruno = connecterAssistant($bruno, reservation: true)['access_token'];

    expect(reserverIa($this->jeton, ['2026-11-14-N'])['isError'])->toBeFalse()
        ->and(reserverIa($jetonBruno, ['2026-11-15-N'])['isError'])->toBeFalse();
    $refus = reserverIa($this->jeton, ['2026-11-16-N']);
    $encore = reserverIa($jetonBruno, ['2026-11-17-N']);

    expect($refus['isError'])->toBeTrue()->and($refus['content'][0]['text'])->toStartWith('Les réservations par assistant sont suspendues par sécurité')
        ->and($encore['isError'])->toBeTrue()
        ->and(DB::table('parametres')->where('cle', 'assistants.mode')->value('valeur'))->toBe('lecture')
        ->and(Journal::where('action', 'assistant.disjoncteur')->count())->toBe(1)
        ->and(DB::table('emails_sortants')->where('gabarit', 'admin.assistants_disjoncteur')->count())->toBe(1)
        ->and(outilMcp($this->jeton, 'mes_reservations')['isError'])->toBeFalse();
    $this->actingAs($this->admin)->get('/admin/parametres')->assertSee('Disjoncteur déclenché le');

    // Un admin remet « Lire et réserver » : l'avis disparaît.
    reglerIa(['disjoncteur_par_heure' => 2, 'actions_par_jour' => 0]);
    expect(DB::table('parametres')->where('cle', 'assistants.disjoncte_le')->value('valeur'))->toBe('')
        ->and(reserverIa($this->jeton, ['2026-11-16-N'])['isError'])->toBeFalse();
});

it('US-1006-N1 ne vise que ce qui change et 0 coupe une limite', function () {
    // Séjour de 10 nuits fait sur le site : l'assistant peut en changer le nombre de personnes.
    $long = reserverPour($this->alice, array_map(fn ($j) => sprintf('2026-11-%02d-N', $j), range(10, 19)));
    expect(outilMcp($this->jeton, 'modifier', ['reservation_id' => $long->id, 'nombre_personnes' => 5])['isError'])->toBeFalse();

    $this->actingAs($this->admin);
    reglerIa(['nuits_max' => 0, 'jours_avance_max' => 0]);
    expect(reserverIa($this->jeton, array_map(fn ($j) => sprintf('2027-03-%02d-N', $j), range(1, 9)))['isError'])->toBeFalse();
});

// ---- US-1007 · Protections automatiques ----

it('US-1007-P1 limite les demandes de toutes les IA ensemble', function () {
    config(['assistants.global_par_minute' => 3]);
    $bruno = User::factory()->create();
    $jetonBruno = connecterAssistant($bruno)['access_token'];

    appelMcp($this->jeton, 'ping')->assertJsonPath('result', []);
    appelMcp($jetonBruno, 'ping')->assertJsonPath('result', []);
    appelMcp($this->jeton, 'ping')->assertJsonPath('result', []);
    appelMcp($jetonBruno, 'ping')->assertJsonMissingPath('result')
        ->assertJson(fn ($j) => $j->where('error.message', fn ($m) => str_starts_with($m, 'Le site reçoit trop de demandes d\'assistants en ce moment.'))->etc());
});

it('US-1007-P2 limite les demandes par adresse IP, avant même l\'identification', function () {
    config(['assistants.ip_par_minute' => 2]);
    appelMcp('faux', 'ping')->assertUnauthorized();
    appelMcp($this->jeton, 'ping')->assertOk();
    appelMcp($this->jeton, 'ping')->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('error', 'too_many_requests');
});

it('US-1007-P3 bloque une adresse IP après des faux jetons en série, avec une ligne au journal', function () {
    config(['assistants.jetons_invalides_max' => 3]);
    foreach (range(1, 3) as $i) {
        appelMcp('faux-'.$i, 'ping')->assertUnauthorized();
    }
    appelMcp($this->jeton, 'ping')->assertStatus(429)->assertJsonPath('error', 'too_many_requests');
    expect(Journal::where('action', 'assistant.ip_bloquee')->count())->toBe(1);

    $this->travel(16)->minutes();
    appelMcp($this->jeton, 'ping')->assertOk();
});

it('US-1007-P4 met les actions en pause après des refus en série', function () {
    config(['assistants.refus_max' => 2]);
    $autre = User::factory()->create();
    reserverPour($autre, ['2026-11-14-N']);

    reserverIa($this->jeton, ['2026-11-14-N']);
    reserverIa($this->jeton, ['2026-11-14-N']);
    $pause = reserverIa($this->jeton, ['2026-11-20-N']);

    expect($pause['isError'])->toBeTrue()
        ->and($pause['content'][0]['text'])->toStartWith('Plusieurs demandes ont été refusées coup sur coup')
        ->and(Journal::where('action', 'assistant.refus')->count())->toBe(2)
        ->and(outilMcp($this->jeton, 'mes_reservations')['isError'])->toBeFalse();
    $this->travel(16)->minutes();
    expect(reserverIa(connecterAssistant($this->alice, reservation: true)['access_token'], ['2026-11-20-N'])['isError'])->toBeFalse();
});

it('US-1007-P5 garde les lectures en cache jusqu\'à la prochaine modification des données', function () {
    $requetes = 0;
    $premier = outilMcp($this->jeton, 'statistiques');
    DB::listen(function ($q) use (&$requetes) {
        if (str_contains($q->sql, 'v_occupation')) {
            $requetes++;
        }
    });
    expect(outilMcp($this->jeton, 'statistiques'))->toBe($premier)->and($requetes)->toBe(0);

    reserverPour(User::factory()->create(), ['2026-11-14-N']);
    outilMcp($this->jeton, 'statistiques');
    expect($requetes)->toBeGreaterThan(0);
});

// ---- US-1008 · Confirmation hors assistant ----

it('US-1008-P1 l\'e-mail d\'une action faite par l\'assistant le dit, avec le lien pour annuler', function () {
    reserverIa($this->jeton, ['2026-11-14-N']);
    $donnees = json_decode((string) DB::table('emails_sortants')->where('gabarit', 'reservation.confirmation')->value('donnees'), true);
    $html = (new MessageSite('reservation.confirmation', $donnees))->render();

    expect($html)->toContain('par votre assistant IA')->toContain(route('reservations.modifier', Reservation::sole()));

    $this->actingAs($this->alice)->post('/reservations', [
        'debut' => '2026-11-20', 'fin' => '2026-11-20', 'creneaux' => ['2026-11-20-N'], 'mode' => 'ouverte', 'nombre_personnes' => 1,
    ])->assertSessionHasNoErrors();
    $site = json_decode((string) DB::table('emails_sortants')->where('gabarit', 'reservation.confirmation')->orderByDesc('id')->value('donnees'), true);
    expect((new MessageSite('reservation.confirmation', $site))->render())->not->toContain('par votre assistant IA');
});

it('US-1008-P2 une annulation demandée par l\'assistant attend le clic du membre', function () {
    $r = reserverPour($this->alice, ['2026-11-14-N']);
    $resultat = outilMcp($this->jeton, 'annuler', ['reservation_id' => $r->id]);

    expect($resultat['structuredContent'])->toMatchArray(['reservation_id' => $r->id, 'annulee' => false])
        ->and($resultat['content'][0]['text'])->toContain('Annulation pas encore faite')
        ->and($r->fresh()?->annulee_le)->toBeNull()
        ->and(Journal::where('action', 'assistant.annulation_demandee')->where('objet_id', $r->id)->count())->toBe(1);
    $donnees = json_decode((string) DB::table('emails_sortants')->where('gabarit', 'reservation.annulation_demandee')->value('donnees'), true);
    expect((new MessageSite('reservation.annulation_demandee', $donnees))->render())
        ->toContain('Confirmer l\'annulation sur le site')->toContain(route('reservations.modifier', $r));
});

// ---- US-1009 · Suivi par les admins ----

it('US-1009-P1 montre les statistiques des assistants par outil et par membre, jusqu\'à 2 ans', function () {
    reserverIa($this->jeton, ['2026-11-14-N']);
    outilMcp($this->jeton, 'calendrier', ['du' => '2026-11-14', 'au' => '2026-11-15']);
    outilMcp($this->jeton, 'calendrier', ['du' => '2026-11-14', 'au' => '2026-11-15']);

    expect(DB::table('assistants_stats_jour')->where('outil', 'calendrier')->value('demandes'))->toBe(2)
        ->and(DB::table('assistants_stats_jour')->where('outil', 'reserver')->value('actions'))->toBe(1);
    $this->actingAs($this->admin)->get('/admin/parametres?periode_ia=2a')->assertOk()
        ->assertSee('Statistiques des assistants')->assertSee('Demandes par mois')->assertSee('calendrier')->assertSee('Alice Martin');
});

it('US-1009-P2 liste les accès et permet à un admin de les retirer', function () {
    $bruno = User::factory()->create(['prenom' => 'Bruno', 'nom' => 'Durand']);
    $jetonBruno = connecterAssistant($bruno)['access_token'];
    $this->actingAs($this->admin)->get('/admin/parametres')->assertSee('Alice Martin')->assertSee('Bruno Durand');

    $acces = \App\Models\AccesAssistant::where('user_id', $this->alice->id)->sole();
    $this->delete('/admin/assistants/'.$acces->id)->assertRedirect();
    appelMcp($this->jeton, 'ping')->assertUnauthorized();
    appelMcp($jetonBruno, 'ping')->assertOk();

    $this->actingAs($this->admin)->delete('/admin/assistants')->assertRedirect();
    appelMcp($jetonBruno, 'ping')->assertUnauthorized();
    expect(Journal::where('action', 'assistant.retire')->count())->toBe(2);

    $this->actingAs($this->alice)->delete('/admin/assistants')->assertForbidden();
});

it('US-1009-P3 le ménage de nuit efface le résumé des assistants de plus de 2 ans', function () {
    DB::table('assistants_stats_jour')->insert([
        ['jour' => '2024-10-01', 'user_id' => $this->alice->id, 'outil' => 'calendrier', 'demandes' => 3],
        ['jour' => '2024-12-01', 'user_id' => $this->alice->id, 'outil' => 'calendrier', 'demandes' => 4],
    ]);
    Artisan::call('stockage:menage');

    expect(DB::table('assistants_stats_jour')->pluck('jour')->map(fn ($j) => substr((string) $j, 0, 10))->all())->toBe(['2024-12-01']);
});

it('US-1009-P4 chaque nouvelle action des assistants a un libellé au journal', function () {
    foreach (['assistant.refus', 'assistant.limite', 'assistant.ip_bloquee', 'assistant.disjoncteur', 'assistant.annulation_demandee'] as $action) {
        expect(LectureJournal::ACTIONS)->toHaveKey($action);
    }
});
