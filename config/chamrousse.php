<?php

// Réglages propres au site. Les valeurs réelles vivent dans le .env de
// production (partage/.env), jamais dans le dépôt public.
return [
    // « Nom:#couleur,Nom:#couleur,… » ; vide = noms fictifs (développement, CI).
    'lignees' => env('LIGNEES', ''),
    // Autres mots qui désignent une lignée dans les libellés GRR : « mot:Nom de la lignée,… ».
    'lignees_alias' => env('LIGNEES_ALIAS', ''),

    // Reprise de GRR (ADR 014) : préfixe des tables GRR dans la même base (« NAR_ » en production).
    'grr_prefixe' => env('GRR_PREFIXE', 'grr_'),

    // Ajustements appliqués à chaque import, par login GRR : « login:admin,login:membre,login:desactive ».
    // Exemple d'usage : promouvoir un membre admin, désactiver un compte partagé.
    'grr_ajustements' => env('GRR_AJUSTEMENTS', ''),

    // « ouverte » : le bouton « Lancer la reprise » est disponible pour les admins.
    // À passer à « fermee » après la bascule : un nouvel import écraserait les noms et rôles modifiés depuis.
    'grr_reprise' => env('GRR_REPRISE', 'ouverte'),

    // Annonce de la bascule (US-806) : date de la mise à jour majeure de GRR, en clair
    // (« 2019 », « mars 2019 »). Vide : l'annonce la mentionne sans date.
    'grr_mise_a_jour_majeure' => env('GRR_MISE_A_JOUR_MAJEURE', ''),

    // Bascule (US-805) : sauvegarde complète et export GRR, chiffrés en AES-256 avec ce mot de passe
    // (le même que les sauvegardes quotidiennes). Vide ou trop court : la bascule s'arrête.
    'export_mot_de_passe' => env('BACKUP_ARCHIVE_PASSWORD', ''),
    // US-910 : e-mail aux admins à chaque panne (exception, planificateur arrêté, sauvegarde en échec).
    // Coupé dans les tests (phpunit.xml) ; un test le rallume pour vérifier l'alerte.
    'alertes_panne' => (bool) env('ALERTES_PANNE', true),

    // US-711 (ADR 019) : adresses des comptes qui voient les statistiques par lignée, séparées
    // par des virgules. Vide : personne. Jamais d'adresse réelle dans le dépôt.
    'statistiques_lignees' => env('STATISTIQUES_LIGNEES', ''),

    // Dossier des archives, hors du dossier publié ; vide = storage/app/exports.
    'dossier_exports' => env('EXPORTS_DOSSIER', ''),

    // T10 : minute à laquelle OVH lance la tâche planifiée (« 17 * * * * » dans l'espace client,
    // vu le 30 nov. 2026 ; OVH la choisit, on ne peut pas la régler). Toutes les tâches de
    // routes/console.php sont calées sur cette minute. À changer si la tâche OVH est recréée.
    'planificateur_minute' => (int) env('PLANIFICATEUR_MINUTE', 17),

    // Place sur l'hébergement (décision du 1er déc. 2026) : offre OVH Starter, 1 Go de fichiers et
    // une base de 250 Mo (ADR 001). Une alerte part aux admins au-delà du seuil (en %).
    'quota_fichiers_mo' => (int) env('QUOTA_FICHIERS_MO', 1024),
    'quota_base_mo' => (int) env('QUOTA_BASE_MO', 250),
    'seuil_alerte_espace' => (int) env('SEUIL_ALERTE_ESPACE', 80),
    // Dossier mesuré ; vide : la racine de l'hébergement quand le site tourne dans
    // <racine>/narbonnaise-v2/actuelle, sinon le dossier du site.
    'racine_hebergement' => env('RACINE_HEBERGEMENT', ''),
];
