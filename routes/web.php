<?php

use App\Http\Controllers\Admin\EmailsController;
use App\Http\Controllers\Admin\JournalController;
use App\Http\Controllers\Admin\RepriseController;
use App\Http\Controllers\Admin\UtilisateursController;
use App\Http\Controllers\Admin\VacancesController;
use App\Http\Controllers\CalendrierController;
use App\Http\Controllers\ConfirmationEmailController;
use App\Http\Controllers\GoogleController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MigrationDeploiementController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\SanteController;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

Route::get('/sante', SanteController::class)->name('sante');

// Hors du groupe « web » : la route est appelée avant les migrations, quand les tables des
// sessions et du cache (pilotes « database ») n'existent pas encore (500 vu le 14 nov. 2026).
// Pas de limitation de débit non plus (elle passe par le cache) : le jeton à usage unique de
// 256 bits et le fichier verrou, absent hors déploiement (404), suffisent.
Route::post('/_deploiement/migrer', MigrationDeploiementController::class)
    ->withoutMiddleware(['web', VerifyCsrfToken::class]);

// Activation d'un compte invité (US-104) : le lien porte un jeton à usage unique.
Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('/invitation/{user}/{jeton}', [InvitationController::class, 'formulaire'])->name('invitation.formulaire');
    Route::post('/invitation/{user}/{jeton}', [InvitationController::class, 'activer'])->name('invitation.activer');
});

// Connexion Google (US-102) : le retour sert aussi à la liaison depuis le profil (US-107).
Route::get('/auth/google/redirection', [GoogleController::class, 'redirection'])->middleware(['guest', 'throttle:10,1'])->name('google.redirection');
Route::get('/auth/google/retour', [GoogleController::class, 'retour'])->middleware('throttle:10,1')->name('google.retour');

// Abonnement d'agenda (US-206) : le jeton secret du lien tient lieu de connexion. Hors du groupe
// « web » : un agenda relit le flux souvent, sans cookie ; on ne crée donc pas de session à chaque fois.
Route::get('/agenda/{jeton}.ics', [\App\Http\Controllers\AgendaController::class, 'flux'])
    ->withoutMiddleware(['web'])->middleware('throttle:60,1')->name('agenda.flux');

// Tout le reste exige une connexion : le site est privé.
Route::middleware(['auth', 'verified'])->group(function () {
    // Accueil : vue saison pendant la saison de la station, vue mois sinon (US-202-P6, P7).
    Route::get('/', [CalendrierController::class, 'accueil'])->name('calendrier');
    Route::get('/calendrier/{mois?}', [CalendrierController::class, 'mois'])->name('calendrier.mois');
    Route::get('/saison/{saison?}', [CalendrierController::class, 'saison'])->name('saison');
    Route::get('/jour/{date}', [CalendrierController::class, 'jour'])->name('jour');

    Route::get('/reserver', [ReservationController::class, 'formulaire'])->name('reservations.formulaire');
    Route::post('/reservations', [ReservationController::class, 'enregistrer'])->middleware('throttle:30,1')->name('reservations.enregistrer');
    Route::get('/mes-reservations', [ReservationController::class, 'mes'])->name('reservations.mes');
    Route::get('/reservations/{reservation}/modifier', [ReservationController::class, 'modifier'])->name('reservations.modifier');
    Route::put('/reservations/{reservation}', [ReservationController::class, 'mettreAJour'])->middleware('throttle:30,1')->name('reservations.mettre-a-jour');
    Route::delete('/reservations/{reservation}', [ReservationController::class, 'annuler'])->name('reservations.annuler');
    Route::get('/profil', [ProfilController::class, 'afficher'])->name('profil');
    Route::put('/profil/preferences', [ProfilController::class, 'preferences'])->name('profil.preferences');
    Route::post('/profil/agenda', [\App\Http\Controllers\AgendaController::class, 'regenerer'])->middleware('throttle:5,10')->name('profil.agenda.regenerer');
    Route::post('/profil/suppression', [ProfilController::class, 'demanderSuppression'])->middleware('throttle:3,60')->name('profil.suppression');
    Route::get('/profil/email/{user}/{empreinte}', ConfirmationEmailController::class)->middleware('signed')->name('profil.email.confirmer');
    Route::get('/profil/google/lier', [GoogleController::class, 'lier'])->name('profil.google.lier');
    Route::delete('/profil/google', [GoogleController::class, 'delier'])->name('profil.google.delier');
    Route::get('/statistiques', \App\Http\Controllers\StatistiquesController::class)->name('statistiques');
    Route::get('/meteo', \App\Http\Controllers\MeteoController::class)->name('meteo');
    Route::get('/webcams', [\App\Http\Controllers\WebcamsController::class, 'index'])->name('webcams');
    Route::get('/webcams/{cle}/image', [\App\Http\Controllers\WebcamsController::class, 'image'])->where('cle', '[a-z-]+')->name('webcams.image');

    Route::middleware('can:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::view('/', 'admin.accueil')->name('accueil');
        Route::get('/vacances', [VacancesController::class, 'index'])->name('vacances');
        Route::get('/lignees/modifier', [\App\Http\Controllers\Admin\LigneesController::class, 'index'])->name('lignees');
        Route::put('/lignees/{lignee}', [\App\Http\Controllers\Admin\LigneesController::class, 'modifier'])->whereNumber('lignee')->name('lignees.modifier');
        Route::post('/plages', [VacancesController::class, 'attribuer'])->name('plages.attribuer');
        Route::put('/plages/{plage}', [VacancesController::class, 'modifier'])->name('plages.modifier');
        Route::delete('/plages/{plage}', [VacancesController::class, 'retirer'])->name('plages.retirer');
        Route::put('/periodes/{periode}', [VacancesController::class, 'corriger'])->name('periodes.corriger');
        Route::post('/vacances/relire', [VacancesController::class, 'relire'])->middleware('throttle:5,10')->name('vacances.relire');
        Route::post('/vacances/saisir', [VacancesController::class, 'saisir'])->name('vacances.saisir');
        Route::delete('/vacances/annees/{annee}', [VacancesController::class, 'supprimer'])->whereNumber('annee')->name('vacances.supprimer');
        Route::post('/vacances/annees/{annee}/masquer', [VacancesController::class, 'masquer'])->whereNumber('annee')->name('vacances.masquer');
        Route::post('/conflits/{reservation}', [VacancesController::class, 'arbitrer'])->name('conflits.arbitrer');

        Route::get('/utilisateurs', [UtilisateursController::class, 'index'])->name('utilisateurs');
        Route::post('/utilisateurs', [UtilisateursController::class, 'creer'])->name('utilisateurs.creer');
        Route::get('/utilisateurs/{user}', [UtilisateursController::class, 'fiche'])->name('utilisateurs.fiche');
        Route::post('/utilisateurs/{user}/invitation', [UtilisateursController::class, 'renvoyerInvitation'])->name('utilisateurs.invitation');
        Route::post('/utilisateurs/{user}/desactiver', [UtilisateursController::class, 'desactiver'])->name('utilisateurs.desactiver');
        Route::post('/utilisateurs/{user}/reactiver', [UtilisateursController::class, 'reactiver'])->name('utilisateurs.reactiver');
        Route::put('/utilisateurs/{user}/role', [UtilisateursController::class, 'role'])->name('utilisateurs.role');
        Route::put('/utilisateurs/{user}/lignee', [UtilisateursController::class, 'lignee'])->name('utilisateurs.lignee');
        Route::post('/utilisateurs/{user}/supprimer', [UtilisateursController::class, 'supprimer'])->name('utilisateurs.supprimer');
        Route::post('/utilisateurs/{user}/reinitialisation', [UtilisateursController::class, 'reinitialisation'])->name('utilisateurs.reinitialisation');

        // Paramètres : limitation des réservations (US-310, US-311).
        Route::get('/parametres', [\App\Http\Controllers\Admin\ParametresController::class, 'index'])->name('parametres');
        Route::put('/parametres/limitation', [\App\Http\Controllers\Admin\ParametresController::class, 'limitation'])->name('parametres.limitation');
        Route::put('/parametres/assistants', [\App\Http\Controllers\Admin\ParametresController::class, 'reglerAssistants'])->name('parametres.assistants');
        Route::delete('/assistants/{acces}', [\App\Http\Controllers\Admin\AssistantsAdminController::class, 'retirer'])->whereNumber('acces')->name('assistants.retirer');
        Route::delete('/assistants', [\App\Http\Controllers\Admin\AssistantsAdminController::class, 'retirerTout'])->name('assistants.retirer-tout');
        // Fermetures de l'appartement (US-605).
        Route::post('/fermetures', [\App\Http\Controllers\Admin\FermeturesController::class, 'creer'])->name('fermetures.creer');
        Route::delete('/fermetures/{fermeture}', [\App\Http\Controllers\Admin\FermeturesController::class, 'retirer'])->whereNumber('fermeture')->name('fermetures.retirer');

        // Espace occupé sur l'hébergement (décision du 1er déc. 2026).
        Route::get('/espace', [\App\Http\Controllers\Admin\EspaceController::class, 'index'])->name('espace');
        Route::post('/espace/mesurer', [\App\Http\Controllers\Admin\EspaceController::class, 'mesurer'])->middleware('throttle:5,10')->name('espace.mesurer');

        // E-mails : redirection pendant les essais, e-mail de test, derniers envois.
        Route::get('/emails', [EmailsController::class, 'index'])->name('emails');
        Route::put('/emails/redirection', [EmailsController::class, 'redirection'])->name('emails.redirection');
        Route::post('/emails/test', [EmailsController::class, 'test'])->middleware('throttle:5,10')->name('emails.test');

        // Journal : lecture seule (US-604-N1).
        Route::get('/journal', JournalController::class)->name('journal');

        Route::get('/reprise', [RepriseController::class, 'index'])->name('reprise');
        Route::post('/reprise/lancer', [RepriseController::class, 'lancer'])->middleware('throttle:5,10')->name('reprise.lancer');
        Route::post('/reprise/propositions/{proposition}', [RepriseController::class, 'valider'])->whereNumber('proposition')->name('reprise.valider');
        Route::get('/reprise/archives/{fichier}', [RepriseController::class, 'archive'])->where('fichier', '[a-z0-9-]+\\.zip')->name('reprise.archive');
        Route::post('/reprise/annonce', [RepriseController::class, 'annoncer'])->name('reprise.annoncer');
        Route::put('/reprise/annonce/texte', [RepriseController::class, 'texteAnnonce'])->name('reprise.annonce-texte');
        Route::post('/reprise/mise-en-service', [RepriseController::class, 'mettreEnService'])->name('reprise.mise-en-service');
        // Vacances et attributions, utilisateurs, paramètres, journal : lot MVP 2.
    });
});
