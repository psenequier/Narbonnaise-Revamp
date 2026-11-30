<?php

/*
 * Tâche planifiée OVH (T10) : le formulaire « Tâches planifiées - Cron » n'accepte qu'un
 * chemin de script, sans argument (vu le 30 nov. 2026). Ce fichier lance donc
 * « artisan schedule:run », une fois par heure, avec la version de PHP choisie dans OVH.
 * Commande à saisir chez OVH : narbonnaise-v2/actuelle/planificateur.php
 * Hors de public/ : jamais servi par le web.
 */

$_SERVER['argv'] = [__DIR__.'/artisan', 'schedule:run'];
$_SERVER['argc'] = 2;

require __DIR__.'/artisan';
