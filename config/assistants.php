<?php

// Assistant IA connecté par le protocole MCP (épique 10, ADR 020).
// Les durées sont des réglages du serveur (partage/.env), avec ces valeurs par défaut.
return [
    // Jeton d'accès : 1 heure (US-1001-P4).
    'jeton_minutes' => (int) env('MCP_JETON_MINUTES', 60),
    // Un accès expire 14 mois après le clic sur « Autoriser », qu'il serve ou non
    // (décision de Pascal du 7 nov. 2026 : pas d'expiration après une période sans utilisation).
    'duree_max_mois' => (int) env('MCP_DUREE_MAX_MOIS', 14),
    // Protections automatiques, fixées sur le serveur (décision de Pascal du 9 déc. 2026 :
    // expliquées dans Admin → Règles de réservation, mais pas modifiables à l'écran).
    // Par membre : demandes (lectures comprises) et actions par minute (US-1003-N3, US-1004-N4, US-1007).
    'appels_par_minute' => (int) env('MCP_APPELS_PAR_MINUTE', 30),
    'actions_par_minute' => (int) env('MCP_ACTIONS_PAR_MINUTE', 5),
    // Toutes les IA ensemble, et par adresse IP (avant même l'identification).
    'global_par_minute' => (int) env('MCP_GLOBAL_PAR_MINUTE', 120),
    'ip_par_minute' => (int) env('MCP_IP_PAR_MINUTE', 120),
    // Faux jetons : au-delà de ce nombre en une minute, l'adresse IP est bloquée.
    'jetons_invalides_max' => (int) env('MCP_JETONS_INVALIDES_MAX', 20),
    'blocage_ip_minutes' => (int) env('MCP_BLOCAGE_IP_MINUTES', 15),
    // Refus en série : N refus d'actions en X minutes mettent les actions du membre en pause.
    'refus_max' => (int) env('MCP_REFUS_MAX', 5),
    'refus_fenetre_minutes' => (int) env('MCP_REFUS_FENETRE_MINUTES', 10),
    'pause_minutes' => (int) env('MCP_PAUSE_MINUTES', 15),
    // Durée maximale d'une demande (requêtes SQL comprises).
    'duree_max_secondes' => (int) env('MCP_DUREE_MAX_SECONDES', 10),
    // Réponses des lectures gardées en cache ; toute modification des données les renouvelle.
    'cache_lectures_secondes' => (int) env('MCP_CACHE_LECTURES_SECONDES', 300),
    'cache_statistiques_secondes' => (int) env('MCP_CACHE_STATISTIQUES_SECONDES', 86400),
    // Résumé quotidien des demandes (écran Statistiques des assistants) : gardé 2 ans.
    'stats_jours' => 730,
    // Un code d'autorisation ne sert qu'une fois, dans les 10 minutes.
    'code_minutes' => 10,
    // Période maximale demandée à l'outil « calendrier » (US-1003-N2).
    'jours_max' => 400,
];
