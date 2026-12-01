<?php

use Illuminate\Support\Facades\Route;

/*
 * Matrice d'autorisation (RFC, A01 OWASP 2025) : toute route de l'application
 * exige une connexion, sauf cette liste blanche. Une route ajoutée sans
 * middleware « auth » fait échouer ce test (la branche témoin le vérifie).
 */
const ROUTES_PUBLIQUES = [
    'login', 'logout', 'forgot-password', 'reset-password', 'reset-password/{token}',
    'sante', '_deploiement/migrer', 'up',
    'invitation/{user}/{jeton}', 'auth/google/redirection', 'auth/google/retour',
    'livewire/update', 'livewire/upload-file', 'livewire/preview-file/{filename}',
    'livewire/livewire.js', 'livewire/livewire.min.js.map', 'livewire/livewire.min.js',
    'livewire/livewire.csp.min.js.map', 'livewire/livewire.csp.min.js',
    'storage/{path}',
    // Épique 10 : découverte, enregistrement et jetons OAuth des assistants IA (ADR 020) ;
    // /mcp exige le jeton d'un assistant (middleware « auth.assistant »).
    '.well-known/oauth-protected-resource/{chemin?}', '.well-known/oauth-authorization-server', 'oauth/enregistrer', 'oauth/jeton',
    // US-206 : flux d'agenda en lecture seule, protégé par le jeton secret du lien (404 sinon).
    'agenda/{jeton}.ics',
];

it('US-901-N2 exige une connexion sur toute route hors liste blanche', function () {
    $ouvertes = collect(Route::getRoutes()->getRoutes())
        ->reject(fn ($r) => in_array($r->uri(), ROUTES_PUBLIQUES, true) || str_starts_with($r->uri(), 'livewire'))
        ->reject(fn ($r) => collect($r->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'auth')))
        ->map(fn ($r) => implode('|', $r->methods()).' '.$r->uri())
        ->values()
        ->all();

    expect($ouvertes)->toBe([]);
});

it('US-901-P3 réserve l\'espace admin aux admins', function () {
    $sansGarde = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'admin'))
        ->reject(fn ($r) => in_array('can:admin', $r->gatherMiddleware(), true))
        ->map(fn ($r) => $r->uri())
        ->values()
        ->all();

    expect($sansGarde)->toBe([]);
});
