<?php

use App\Mail\MessageSite;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Place sur l'hébergement (décisions de Pascal du 1er déc. 2026). */
beforeEach(function () {
    $this->travelTo('2026-12-02 04:17:00');
});

function planifiee(string $commande): bool
{
    return collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->contains(fn ($e) => str_contains((string) $e->command, $commande));
}

it('garde le journal des actions 4 mois, adresses IP comprises', function () {
    DB::table('journal')->insert([
        ['action' => 'connexion', 'ip' => '192.0.2.1', 'cree_le' => now()->subMonths(4)->subDay()],
        ['action' => 'connexion', 'ip' => '192.0.2.2', 'cree_le' => now()->subMonths(4)->addDay()],
    ]);

    $this->artisan('stockage:menage')->assertSuccessful();

    expect(DB::table('journal')->pluck('ip')->all())->toBe(['192.0.2.2']);
});

it('efface les e-mails partis après 3 mois et ceux en échec après 6 mois', function () {
    $email = fn (?string $envoye, string $cree) => [
        'gabarit' => 'admin.test', 'destinataires' => '[]', 'donnees' => '{}',
        'envoye_le' => $envoye, 'created_at' => $cree, 'updated_at' => $cree,
    ];
    DB::table('emails_sortants')->insert([
        $email(now()->subMonths(3)->subDay()->toDateTimeString(), now()->subMonths(3)->subDay()->toDateTimeString()),  // parti, trop vieux
        $email(now()->subMonths(2)->toDateTimeString(), now()->subMonths(2)->toDateTimeString()),                       // parti, gardé
        $email(null, now()->subMonths(6)->subDay()->toDateTimeString()),                                                 // en échec, trop vieux
        $email(null, now()->subMonths(5)->toDateTimeString()),                                                           // en échec, gardé
    ]);

    $this->artisan('stockage:menage')->assertSuccessful();

    expect(DB::table('emails_sortants')->count())->toBe(2);
});

it('efface le cache périmé et garde le reste', function () {
    DB::table('cache')->insert([
        ['key' => 'perime', 'value' => 's:1:"x";', 'expiration' => now()->subMinute()->getTimestamp()],
        ['key' => 'valable', 'value' => 's:1:"x";', 'expiration' => now()->addHour()->getTimestamp()],
    ]);

    $this->artisan('stockage:menage')->assertSuccessful();

    expect(DB::table('cache')->pluck('key')->all())->toBe(['valable']);
});

it('lance le ménage et la mesure chaque nuit, sans l\'ancienne purge des adresses IP', function () {
    expect(planifiee('stockage:menage'))->toBeTrue()
        ->and(planifiee('stockage:mesurer'))->toBeTrue()
        ->and(planifiee('journal:purger-ip'))->toBeFalse();
});

it('recopie le login (adresse e-mail) de l\'auteur dans le journal et l\'affiche', function () {
    $admin = unAdmin(['prenom' => 'Paule', 'nom' => 'Admin', 'email' => 'paule@example.test']);
    $this->actingAs($admin);
    Journal::ecrire('email.test');
    $membre = User::factory()->create(['email' => 'marc@example.test']);
    Journal::ecrire('connexion', null, [], $membre->id);

    expect(Journal::where('action', 'email.test')->value('auteur_login'))->toBe('paule@example.test')
        ->and(Journal::where('action', 'connexion')->value('auteur_login'))->toBe('marc@example.test');
    $this->get('/admin/journal')->assertOk()->assertSee('par Paule Admin (paule@example.test)');
});

it('mesure la place occupée et l\'affiche aux admins', function () {
    $dossier = sys_get_temp_dir().'/hebergement-'.bin2hex(random_bytes(4));
    mkdir($dossier.'/www-grr', 0777, true);
    file_put_contents($dossier.'/www-grr/gros.bin', str_repeat('x', 2 * 1048576));
    config(['chamrousse.racine_hebergement' => $dossier]);

    $this->actingAs(User::factory()->create())->get('/admin/espace')->assertForbidden();
    $this->actingAs(unAdmin())->get('/admin/espace')->assertOk()->assertSee('Pas encore de mesure');
    $this->post('/admin/espace/mesurer')->assertRedirect('/admin/espace');

    $this->get('/admin/espace')->assertOk()
        ->assertSee('Base de données')
        ->assertSee('www-grr')
        ->assertSee('2,0 Mo');
    expect(Journal::where('action', 'stockage.mesure')->exists())->toBeTrue();
    $this->get('/admin')->assertSee('Espace occupé');

    unlink($dossier.'/www-grr/gros.bin');
    rmdir($dossier.'/www-grr');
    rmdir($dossier);
});

it('prévient les admins au-delà de 80 % d\'un quota, une fois par jour', function () {
    Mail::fake();
    config(['chamrousse.alertes_panne' => true, 'chamrousse.quota_base_mo' => 0]);
    unAdmin(['email' => 'admin@example.test']);
    $dossier = sys_get_temp_dir().'/hebergement-'.bin2hex(random_bytes(4));
    mkdir($dossier);
    file_put_contents($dossier.'/gros.bin', str_repeat('x', 1048576));
    config(['chamrousse.racine_hebergement' => $dossier, 'chamrousse.quota_fichiers_mo' => 1]);

    $this->artisan('stockage:mesurer')->assertSuccessful();
    $this->artisan('stockage:mesurer')->assertSuccessful();

    $alertes = Mail::sent(MessageSite::class, fn ($m) => $m->gabarit === 'admin.panne');
    expect($alertes)->toHaveCount(1)
        ->and($alertes->first()->hasTo('admin@example.test'))->toBeTrue();

    unlink($dossier.'/gros.bin');
    rmdir($dossier);
});
