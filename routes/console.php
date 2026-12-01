<?php

use App\Domain\Surveillance\AlertesPanne;
use Illuminate\Support\Facades\Schedule;

// Une seule cron OVH, horaire : planificateur.php, qui lance schedule:run (ADR 005).
// Chaque tâche est idempotente : un passage manqué est rattrapé au suivant.
// Attention : OVH désactive la cron après 10 échecs consécutifs. N'inscrire
// ici qu'une commande qui existe et qui est couverte par un test.
//
// OVH lance la cron une fois par heure, à une minute qu'il choisit (config
// chamrousse.planificateur_minute). Une tâche n'est lancée que si sa minute est
// celle-là : toutes les heures sont donc données avec cette minute, par $a.
$minute = max(0, min(59, (int) config('chamrousse.planificateur_minute')));
$a = fn (int $heure): string => sprintf('%02d:%02d', $heure, $minute);

// US-910-P2 : chaque passage est noté ; la page de santé et les visites alertent après 2 h de silence.
Schedule::call(fn () => AlertesPanne::battement())->name('battement')->hourlyAt($minute);

// US-909 : sauvegarde chiffrée de la base, 30 jours gardés (config/backup.php) ;
// un échec prévient les admins (écouteurs dans AppServiceProvider).
Schedule::command('backup:run --only-db')->dailyAt($a(3));
Schedule::command('backup:clean')->dailyAt($a(4));
Schedule::command('backup:monitor')->dailyAt($a(5));

Schedule::command('emails:envoyer --max=150')->hourlyAt($minute)->withoutOverlapping(55);
Schedule::command('creneaux:verifier')->dailyAt($a(4));

Schedule::command('vacances:verifier')->monthlyOn(1, $a(4))->timezone('Europe/Paris');
Schedule::command('attributions:rappeler')->dailyAt($a(8))->timezone('Europe/Paris');
// US-507 : rappel 3 jours avant le séjour, à 8 h 17 (décision du 1er déc. 2026).
Schedule::command('sejours:rappeler')->dailyAt($a(8))->timezone('Europe/Paris');

// Place sur l'hébergement (décision du 1er déc. 2026) : journal tournant sur 4 mois (ses adresses IP
// partent avec lui), e-mails partis après 3 mois, en échec après 6 mois, cache périmé.
Schedule::command('stockage:menage')->dailyAt($a(4));
Schedule::command('stockage:mesurer')->dailyAt($a(5));
