# Passation — état du projet au 30 novembre 2026

Note de reprise pour une nouvelle session (Claude Code ou autre). Les règles permanentes sont
dans `CLAUDE.md` ; ce fichier dit où on en est. À mettre à jour à chaque étape importante.
Les documents de référence (PRD, RFC, ADR 001 à 024, user stories, plan) sont dans `contexte/`
(privé) ; ils ont été remis à jour d'après le code le 30 novembre 2026.

## Où on en est au 30 novembre 2026

- **Bascule définitive faite le 30 novembre 2026 au soir**, sur décision de Pascal, 12 jours avant
  le week-end du 12-13 décembre prévu, sans seconde répétition. `www` est un lien vers
  `narbonnaise-v2/actuelle/public` ; GRR est gardé intact dans `www-grr` jusqu'à la fin de la
  saison. Variables : `SITE_SERVI=oui`, `REPRISE_GRR=non` ; `partage/.env` : `GRR_REPRISE=fermee`.
  Redirection des e-mails coupée, message « Jour J » envoyé (Admin → Reprise).
- **Chaque fusion sur `main` déploie en production**, après approbation de l'environnement
  `production` (voir `deploiement/BASCULE.md` et la section « Déployer » du README).
- **Tâche planifiée OVH** (T10) créée le 30 nov. : `narbonnaise-v2/actuelle/planificateur.php`,
  PHP 8.5, « 17 * * * * ». Toutes les tâches de `routes/console.php` sont calées sur la minute 17
  (`PLANIFICATEUR_MINUTE`). Premier passage à constater le 1er décembre (`/sante`).
- **E-mails** par la fonction `mail()` de PHP (`MAIL_MAILER=php_mail`, PR #64) : en SMTP, OVH les
  perdait. Suivi dans Admin → E-mails et dans OVH → Hébergements → Scripts e-mail.
- **Depuis le 15 novembre** : répétition réussie (15 nov.), écran Admin → E-mails, annonce
  modifiable, repères Jour / Nuit (PR #63) ; champ « Invités extérieurs » retiré (PR #65) ;
  masquage d'une saison pas encore commencée (PR #66, US-410) ; limite de connexion par e-mail
  (PR #67, US-101-N5) ; session MySQL en UTC (PR #68) ; `planificateur.php` (PR #69, #70) ;
  liaison Google masquée tant qu'elle n'est pas configurée (PR #72) ; découverte OAuth de `/mcp`
  débloquée, connecteur claude.ai testé en lecture (PR #74) ; plus de déploiement pour une fusion
  de doc, de tests ou d'outillage seuls (PR #73).
- **Recette des admins abandonnée** (décision de Pascal du 30 nov. : « on est en prod »).

### Reste à faire

1. Constater deux passages de la tâche planifiée (T03, T10).
2. Lot 2 sans écran : paramètres (US-606 à US-608 : sources, dates de saison) ; les valeurs par
   défaut du code s'appliquent en attendant. La limitation des réservations et les fermetures ont
   leur écran depuis le 1er décembre (Admin → Règles de réservation, voir plus bas).
3. Parcours navigateur de l'US-906 (seul `tests/Browser/SanteTest.php` existe).
4. Essayer une réservation par l'assistant IA : la lecture marche en production depuis la PR #74
   (`/.well-known` laissé passer par `public/.htaccess`).
5. US-206 (abonnement iCal) et US-507 (rappel avant séjour) codés le 1er décembre (voir plus bas) ; bulletin d'avalanche à vérifier en
   saison (mi-décembre).
6. Fin de saison : supprimer `www-grr` et les tables GRR (`grr:supprimer-tables --confirmer`).

## Place sur l'hébergement (1er décembre 2026)

Mesure du 1er décembre (lecture seule, SFTP) : environ 370 Mo de fichiers sur 1 Go, dont 132 Mo
de vieilles versions dans `releases/` et 141 Mo pour GRR (`www-grr`) ; nos données font 2 Mo.
Décisions de Pascal :
- **journal des actions tournant sur 4 mois** pour toutes les actions (`stockage:menage`, chaque
  nuit) ; il remplace la purge des adresses IP à 12 mois. Écart à l'ADR 015 et à l'US-604
  (« ajout seul ») : aucune route ne modifie le journal, seule la purge efface ;
- **login de l'auteur** (son adresse e-mail) recopié dans chaque entrée (`auteur_login`) et
  affiché ; effacé avec le compte (US-110) ;
- e-mails partis effacés après 3 mois, en échec après 6 mois ; cache périmé et jetons de
  réinitialisation expirés effacés chaque nuit ;
- écran **Admin → Espace occupé** (base et fichiers face au quota Starter : 250 Mo et 1 Go),
  mesure chaque nuit (`stockage:mesurer`), alerte aux admins au-delà de 80 % ;
- `deployer.sh` ne garde plus que `actuelle/` et `precedente/` : les restes de `releases/`
  partent à la corbeille après un déploiement réussi ;
- à la main : supprimer `partage/env-avant-bascule-20261130` et les exports des répétitions ;
  GRR (`www-grr` et ses tables) en fin de saison (tâche du 26 avril 2027).

## Limitation des réservations (1er décembre 2026)

Décisions de Pascal du 1er décembre 2026, écran Admin → Règles de réservation :
- les règles ne visent que les dates **de la saison** (ouverture → fermeture de la station,
  paramètres `station.ouverture/fermeture.AAAA-AAAA`, sinon 1er décembre → 30 avril), hors
  vacances attribuées ; hors saison, aucune limite ;
- on compte les **séjours de la saison concernée** (réservations non annulées dont un créneau
  tombe dans la saison, passées et à venir), et non plus les réservations des 12 derniers mois ;
- « **après X séjours** » : X séjours libres, puis délai réduit Y (écart à la lettre
  d'US-311-P1) ; règle propre **entre les vacances de Noël et de février** (`equite.seuil_entre_vacances`),
  même délai Y ;
- les admins y sont soumis pour eux-mêmes ; pas quand ils corrigent la réservation d'un membre ;
- valeurs à 0 dans le code ; réglages conseillés à saisir par Pascal : 0 / 2 / 1 / 14.

## Fermetures de l'appartement (1er décembre 2026)

US-605, décisions de Pascal du 1er décembre 2026, carte de l'écran Admin → Règles de réservation
(`ServiceFermetures`, `FermeturesController`) :
- jours entiers (journées et nuits) ; motif obligatoire, visible par tous les membres (calendrier,
  infobulle, détail du jour, message de refus d'une réservation) ;
- refusées : dates passées, dates touchant les vacances de Noël ou de février, chevauchement d'une
  autre fermeture, plus d'un an ; pas de modification (on retire et on recrée) ;
- réservations touchées : confirmation d'abord, puis « En conflit » (même une réservation déjà
  maintenue malgré les vacances), e-mail aux admins ; arbitrage Maintenir / Annuler comme pour les
  vacances, le membre est prévenu à l'arbitrage seulement ; aucune annulation automatique ;
- « Retirer » rouvre les dates et lève les conflits qui ne venaient que de cette fermeture ;
  création, retrait et levée de conflit sont au journal.

## Agenda et rappel avant séjour (1er décembre 2026)

Décisions de Pascal du 1er décembre 2026 :
- **US-206** : Profil → « Voir le calendrier dans mon agenda » (Google Agenda, iPhone ou Mac,
  lien à copier, régénération). Flux `/agenda/{jeton}.ics`, hors du groupe « web » (pas de
  session), GET seulement, 404 pour un lien remplacé ou un compte désactivé. Calendrier à part
  « La Narbonnaise » (couleur forêt pour Apple), du mois passé aux 12 prochains mois : mes
  séjours avec le nombre de personnes, ceux des autres « Occupé » sans nom, vacances attribuées
  (plages) et fermetures. Jeton chiffré en base (`users.agenda_jeton`) et son empreinte SHA-256.
- **US-507** : `sejours:rappeler` à 8 h 17 (heure de Paris), 3 jours avant le premier créneau ;
  préférence `recoit_rappel_sejour` cochée par défaut ; rien pour une réservation annulée ou
  faite le jour même ; un seul rappel (`reservations.rappel_envoye_le`) ; météo Open-Meteo du
  Recoin (7 jours) en cache.

## Critères d'acceptation

324 critères sur 447 ont un test (`composer criteres`). US-410 et US-609 ont été ajoutées le
30 novembre d'après le code (tests existants renommés avec leur identifiant).

## Fait et fusionné dans `main`

| PR | Contenu |
|---|---|
| #8 | Jalon 0 : socle, CI verte, actions épinglées, critères exportés, branche témoin |
| #10 | Connexion : Fortify, verrouillage, double authentification des admins, Google, profil |
| #11 | Créneaux, calendrier, réservation (verrou et test de concurrence), modification, annulation |
| #12 | CI : installation de Playwright robuste |
| #13 | Boîte d'envoi (150 par heure), gabarits d'e-mails, fichiers .ics |
| #14 | Vacances : source officielle (anti-SSRF), ouverture d'année, plages, conflits, rappels |
| #15 | Utilisateurs : invitations, désactivation, rôles, réinitialisation |
| #16 | Reprise GRR : comptes, réservations, attributions à valider, contrôle par année |
| #18 | Reprise : ajustements par login (`GRR_AJUSTEMENTS`), noms propres, abonnements e-mail |
| #19 | US-806 : annonce de la bascule et messages du jour J |
| #20 | US-805 : sauvegarde et export GRR chiffrés avant migration, arrêt si le contrôle échoue, garde de suppression des tables GRR |
| #21 | Site local de test : `docker compose up`, données fictives |
| #22 à #70 | Voir `git log` ; résumé dans « Où on en est » ci-dessus et dans les sections datées plus bas |

La PR #17 (`lot/bascule`, d'une autre session) a été fermée sans fusion : son contenu utile
est dans #18, #19 et #20.

## Fusionné le 6 novembre : PR #26 (calendrier), #27 (Symfony), #24 et #28 (Dependabot)

Charte Alpage en cours sur la branche `lot/charte-alpage`.

### Détail de la PR #26

Revue du site local avec Pascal les 5 et 6 novembre 2026. Les maquettes, le PRD, l'ADR 017 et les
user stories à jour sont dans `contexte/` (privé). Changements :

- **Vue mois** (maquette Main) : chaque créneau affiche le réservant (prénom et initiale), le
  nombre de personnes et le début du commentaire ; infobulle au survol ; le numéro du jour ouvre
  le détail. Flèches et « Aujourd'hui » à droite, à côté du choix Mois/Saison : elles ne bougent
  plus avec la longueur du nom du mois. L'encart « jour » à droite de la grille est supprimé.
- **Vue saison** (maquette Saison) : frise par mois, barres J/N par réservation.
- **Vue par défaut** : saison entre l'ouverture et la fermeture de la station (paramètres
  admin, sinon 1er décembre → 30 avril), mois le reste de l'année (US-202-P6, P7).
- **Sélection par clics** et pop-up de réservation (`resources/js/calendrier.js`, script maison
  plutôt qu'Alpine, formulaire classique plutôt que Livewire : écarts à l'ADR 017 signalés à
  Pascal). Après « Réserver », on reste sur la vue ; en cas de refus, la pop-up se rouvre.
- **Mes réservations dans la pop-up** (6 nov.) : un clic sur un créneau d'une de mes réservations
  ouvre la pop-up en édition (type, personnes, commentaire ; lien vers la page de
  modification pour changer les dates). Bouton « Annuler la réservation », comme dans « Mes
  réservations », dans la pop-up et sur l'écran de modification, sur la même ligne que les autres
  boutons (confirmation visible sans défiler). Les créneaux des autres restent refusés.
- **Téléphone** (6 nov.) : pas de vue saison (choix masqué, `/saison` renvoie vers le mois) ; les
  créneaux de la liste se touchent comme sur ordinateur (un toucher, puis la fin de période, puis la
  pop-up ; ma réservation s'ouvre en édition) ; un toucher sur la réservation d'un autre montre sa
  bulle de détail ; barre de sélection compacte collée en bas de l'écran.
- **Écrans Réserver et Modifier** : chaque créneau affiche le réservant, le nombre et le début du
  commentaire (sur ordinateur), avec la même infobulle que le calendrier.
- **Un créneau, une réservation** (décision du 5 nov.) : un créneau déjà réservé, même ouvert, ne
  se réserve plus, côté navigateur et serveur. « Me joindre » est retiré. Critères retirés :
  US-204-P2, US-301-P2, US-304, US-305-N4, US-502 ; ajouté : US-301-N9. US-308-P1 est à réécrire
  dans les specs (le test vérifie maintenant qu'une seule réservation est créée).
- **Commentaire** visible de tous, 200 caractères au plus. Champ « Invités extérieurs » retiré le 15 nov. 2026 (colonne `invites` gardée, plus affichée).
- **Charte n° 3 « Alpage »** (6 nov., remplace « Sorbet », PR suivante) : forêt `#1F4D3A`,
  ciel `#A8D3E6` pour les réservations ouvertes, lichen `#23302A` pour les exclusives, Nunito Sans
  servie par le site ; branches prairie ●, rhododendron ■, génépi ▲ (texte lichen dessus) ;
  cases du mois en 12,5 px (écart à la charte, 16 px minimum, voulu par Pascal). Logo
  « Chamrousse », favicons (SVG, ICO, PNG) et bandeau animé de la charte Alpage. Depuis le 7 nov., une couleur par type de
  réservation, par criticité croissante : ouverte ciel, exclusive génépi `#F2D06B`, attribuée
  lichen, quelle que soit la lignée (plus de couleur par lignée ni de `/lignees.css`).



## Critères d'acceptation (état du 6 novembre)

219 critères MVP sur 296 ont un test (`composer criteres`). Il manque surtout :
- **épique 9** (technique et sécurité) : US-901 à US-911, environ 54 critères. Beaucoup sont
  assurés par la CI (Larastan, Semgrep, Gitleaks, ZAP) sans test portant leur identifiant ;
- **US-906** (6) : parcours dans un vrai navigateur, ordinateur et iPhone — **prioritaire** ;
- US-804 (5) et US-805 (3 : P2, P3, N3) : vérifiables seulement en production, pendant les
  répétitions (liste dans `deploiement/BASCULE.md`) ;
- quelques-uns en calendrier et réservation (US-201, 202, 203, 303, 304, 306), US-101, 403, 601.

## Prochaines étapes, dans l'ordre (état du 6 novembre, voir plus haut pour la suite)

1. **T09 — premier déploiement en mode préparation**, avec Pascal (il a les accès) :
   accès SFTP OVH, clé de déploiement dédiée, secrets GitHub `SFTP_HOTE`, `SFTP_UTILISATEUR`,
   `SFTP_CLE`, `SFTP_EMPREINTE_HOTE`, `SITE_URL` ; variables `DOSSIER_DISTANT`,
   `DEPLOIEMENT_ACTIF=oui`, `SITE_SERVI=non`, `REPRISE_GRR=non` ; `partage/.env` sur le serveur
   (dont `GRR_PREFIXE`, `GRR_AJUSTEMENTS`, `LIGNEES`, `BACKUP_ARCHIVE_PASSWORD` d'au moins
   12 caractères). GRR reste servi. **Rien n'a encore tourné sur OVH.**
2. **T10 / T03** : tâche planifiée OVH horaire (`artisan schedule:run` en PHP 8.5), et constater
   deux passages réels.
3. **US-906** : parcours navigateur (connexion, réservation ouverte puis exclusive, conflit,
   modification et annulation, invitation, attribution d'une plage).
4. **Restes du lot MVP 2** : purge des adresses IP du journal (`journal:purger-ip`, T30), copie
   des sauvegardes hors OVH (T32), vérifier l'écran des fermetures de l'appartement (T31).
5. **Première répétition de nuit vers le 23 novembre**, puis seconde vers le 9 décembre avec
   recette par les trois admins (`deploiement/BASCULE.md`).
6. **Bascule le 12-13 décembre.** Suppression des tables GRR pas avant la fin de la saison.

## Décisions du 7 novembre 2026

- **Double authentification supprimée pour tous** (US-108 retirée) : l'espace admin s'ouvre au
  seul rôle admin ; plus de rubrique dans le profil, colonnes effacées par migration.
- **Vue saison par défaut** du 1er octobre à la fermeture de la station, si l'année scolaire en
  cours est ouverte (US-202-P6/P7) ; sinon la vue mois.
- **Écran Cumul par lignée retiré** (US-405 retirée).
- **Saisons** : nom donné automatiquement dans la saisie à la main (US-408-P3/N4) ; suppression
  d'une saison créée à la main, pas commencée et vide (US-409).
- **Masquer une saison** (15 nov.) : Admin → Vacances, une saison ouverte pas encore commencée,
  sans réservation ni attribution, se masque (créneaux retirés du calendrier, vacances gardées).
  La relecture du calendrier officiel ne la rouvre plus ; un admin la rouvre par « Ouvrir la saison
  … à la main », les quatre dates de Noël et de février obligatoires, créneaux en attente d'attribution.
- **Lignées** : nom modifiable dans Admin → Lignées (ni ajout ni retrait ; plus de couleur par lignée). `LIGNEES`
  ne sert qu'au premier remplissage, au premier déploiement.
- **Attributions GRR de la saison en cours** : appliquées d'office comme plages quand la lignée est
  reconnue (reprise de nuit, bouton « Lancer la reprise », `grr:appliquer-saison`) ; les saisons
  passées et les lignées non reconnues restent à valider.
- **Calendrier scolaire** relu et année ouverte à chaque déploiement et au démarrage local.
- **Tester avec la vraie base** : sur le Mac (`local/charger-grr.sh`, e-mails dans Mailpit), puis
  pendant les répétitions avec `MAIL_REDIRIGER_VERS` (PR #31). La reprise de nuit ouvre l'année
  scolaire (PR #32).
- **Assistant IA connecté par MCP** (épique 10, US-1001 à US-1004, ADR 020, lot 3) : un membre
  connecte son assistant (tout client MCP) à `/mcp`, se connecte comme sur le site puis clique
  « Autoriser » ; lecture du calendrier, de ses réservations, des nuits libres et des
  statistiques ; avec un droit à part, réserver, modifier et annuler ses propres réservations
  (mêmes services et e-mails que le site). Accès valable 14 mois après l'autorisation
  (`MCP_DUREE_MAX_MOIS`), sans règle d'inactivité ; retrait dans Profil et au changement de mot
  de passe, à la désactivation ou à la suppression. Serveur OAuth intégré (`app/Domain/Assistants`),
  sans dépendance. À vérifier en répétition : en-tête `Authorization` transmis par OVH ; à dire
  dans la page de confidentialité (noms envoyés au fournisseur d'assistant).
- **Sécurisation des assistants IA** (US-1005 à US-1009, décisions de Pascal du 9 déc. 2026) :
  section « Assistants IA » dans Admin → Règles de réservation (interrupteur Lire et réserver /
  Lecture seule / Coupé, 3 actions par membre et par jour, 7 nuits, 60 jours à l'avance,
  exclusives, disjoncteur à 10 actions par heure qui passe tout en lecture seule et prévient
  les admins). Protections fixes dans `config/assistants.php` (variables `MCP_*`), expliquées à
  l'écran : 5 actions et 30 demandes par minute et par membre, 120 par minute pour toutes les IA
  et par IP, IP bloquée 15 min après 20 faux jetons, pause de 15 min après 5 refus en 10 min,
  10 s par demande, lectures en cache. Refus = message clair pour l'assistant
  (`GardeAssistants`). Une annulation par l'assistant attend le clic du membre dans l'e-mail.
  Statistiques des assistants : table `assistants_stats_jour`, gardée 2 ans (ménage de nuit).

## Questions ouvertes (à trancher avec Pascal, données dans GRR)

- Tranché par Pascal le 30 nov. 2026 : une fin à 12 h (comme deux réservations finissant un
  lundi) s'arrête bien avant la « Journée » du départ ; une attribution « X (échange Y) » va à
  la lignée X, celle qui occupe l'appartement.
- Le domaine principal pointe encore sur la page « Site en construction » d'OVH : son champ A
  est à corriger avant la bascule (US-805-P2).

## Dates (plan d'origine ; bascule faite le 30 novembre 2026, après la seule répétition du 15 novembre)

| Date | Étape |
|---|---|
| vers le 23 novembre | 1re répétition de nuit (PHP 8.5, migrations, délai, retour à GRR) |
| vers le 9 décembre | 2e répétition : import à blanc de la vraie base, recette des admins |
| pendant une répétition (23 nov. ou 9 déc.), au choix de Pascal | annonce aux membres (écran Reprise, US-806), sans préavis minimal |
| 12-13 décembre | bascule |
| 19 décembre | MVP en service avant Noël |
