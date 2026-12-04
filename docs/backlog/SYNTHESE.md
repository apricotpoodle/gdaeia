# Synthèse du backlog

Cette synthèse combine l'état des tickets racine relevé le 5 novembre 2026,
un audit ciblé effectué le **17 novembre 2026** sur les tickets 0017 à 0021,
0027 à 0029 et l'étape 6 du ticket 0026, la clôture vérifiée des tickets 0027
et 0028 le **18 novembre 2026**, et l'audit partiel du point 7 du ticket 0007
effectué le **19 novembre 2026**. Le ticket 0041 a été ajouté le
**20 novembre 2026** et le ticket 0042 le **27 novembre 2026**.
Les tickets 0043 et 0044 ont également été ajoutés le **27 novembre 2026**.
Les tickets 0045 à 0048 ont été ajoutés le **4 décembre 2026** pour suivre
les contrôles d’accès aux commentaires et aux utilisateurs. Les statuts
décrivent le travail restant.

## Vue d'ensemble

| Périmètre | Total | Terminé | Partiel | Reste à faire |
|---|---:|---:|---:|---:|
| Backlog racine historique (`0001`–`0029`) | 29 | 22 | 2 | 5 |
| Workflow obligatoire `gdae-v3-completion` (`0030`–`0039`) | 10 | 1 | 0 | 9 |
| Workflow `validation-applicationform` (`0009`–`0021`) | 13 | 13 | 0 | 0 |
| Workflow `visibilite-manageabilite` (`0001`–`0009`) | 9 | 9 | 0 | 0 |
| **Total obligatoire** | **61** | **45** | **2** | **14** |

Les tickets racine 0002 et 0017 sont partiels. Le code et les tests de
0017 sont livrés, mais sa configuration métier SEM reste à saisir par
l'opérateur. Le ticket 0028 est terminé après réussite de la suite complète et
des vérifications ORM, API, Web, migration, style et analyse statique.
Le ticket 0040 est un bonus retenu, hors manifeste et indépendant du 0039 ; il
dépend du ticket 0043 pour l’intégration dans la page réorganisée et n'entre
pas dans ces totaux.
Les tickets actifs [0041 — Administrer les permissions par rôle](0041-administrer-permissions-par-role.md),
[0042 — Corriger le filtre des DAE en cours](0042-filtrer-correctement-les-dae-en-cours.md)
et [0043 — Repenser l’IHM du paramétrage du workflow](0043-refondre-ihm-parametrage-workflow.md),
[0044 — Mettre en place des tests E2E sur les parcours critiques](0044-mettre-en-place-tests-e2e-parcours-critiques.md),
[0045 — Restreindre la lecture des commentaires au périmètre du dossier](0045-restreindre-lecture-commentaires-perimetre.md),
[0046 — Autoriser l’ajout de commentaires sur la ressource parent](0046-autoriser-ajout-commentaires-ressource-parent.md),
[0047 — Limiter la suppression des utilisateurs au périmètre gérable](0047-limiter-suppression-utilisateurs-au-perimetre-gerable.md)
et [0048 — Interdire l’usurpation croisée des superadministrateurs](0048-interdire-usurpation-croisee-superadministrateurs.md),
sont indépendants de ces totaux historiques et des workflows recensés.

## Travail restant sur le backlog racine

| Ticket | État après vérification | Travail restant |
|---|---|---|
| [0001 — Gestionnaire de tickets](0001-mettre-en-place-un-gestionnaire-de-tickets.md) | À faire | Choisir et mettre en service l'outil, migrer les fiches actives et décider du sort de `docs/backlog/`. |
| [0002 — Couverture de tests](0002-etendre-la-couverture-de-tests.md) | Partiel | Mesurer la couverture cible, décider de l'automatisation des seuils et traiter l'écart restant. PCOV et les rapports Clover/HTML existent déjà. |
| [0007 — Accès menus et permissions](0007-separer-acces-menus-et-permissions-administration.md) | Terminé | L'audit en lecture seule couvre les 93 comptes actifs retenus comme référence ; l'estimation initiale de 95 était erronée. Seuls les refus attendus sur les menus 7, 8 et 15 sont constatés, sans accès ajouté. Les 22 menus sans permission requise restent filtrés par `role_menus` jusqu'à une migration distincte. |
| [0017 — Circuits courts locaux](0017-implementer-les-circuits-courts-locaux.md) | Implémenté, configuration à faire | Saisir les règles et rattachements SEM retenus dans l'environnement convenu ; aucune règle métier n'est créée automatiquement. L'ADR 0074 reste proposé. |
| [0027 — Création par un demandeur](0027-autoriser-creation-applicationform-demandeur.md) | Terminé | Parcours HTTP d'affichage et de création réussie par un demandeur couvert, avec attribution automatique de `user_id` ; `make test.api` réussit avec 238 tests et 1 015 assertions. |
| [0028 — IHM des autorisations de champs](0028-ameliorer-ihm-autorisations-champs.md) | Terminé | Tests ORM, API/Web et migration historique exécutés ; `make test.all` réussit avec 621 tests et 2 282 assertions sur `daetf2_test`. |
| [0022 — Référentiel des départements](0022-mettre-a-jour-le-referentiel-des-departements.md) | À planifier | Obtenir le référentiel officiel SEM/Rédac et réaliser l'import contrôlé. |
| [0023 — Migration de base](0023-migrer-la-base-de-donnees.md) | À planifier | Préparer et recetter la migration vers l'instance MySQL cible. |
| [0026 — Plan d'architecture et de backlog](0026-executer-le-plan-architecture-et-backlog.md) | En cours | Poursuivre les étapes restantes de gouvernance, couverture, référentiel et migration ; l'étape 6 est réalisée côté implémentation et documentation. |

## Tickets actifs hors des totaux historiques

| Ticket | État | Travail restant |
|---|---|---|
| [0041 — Administrer les permissions par rôle](0041-administrer-permissions-par-role.md) | Prêt | Vérifier le contrat existant, puis exposer et gérer les attributions par rôle en cinq étapes ordonnées, sans modifier le catalogue ni la matrice initiale. |
| [0042 — Corriger le filtre des DAE en cours](0042-filtrer-correctement-les-dae-en-cours.md) | À planifier | Corriger le filtre « En cours » de la liste des DAE pour inclure tous les cycles actifs, y compris à 0 %, tout en conservant le bouton « À valider » et les périmètres d'accès. |
| [0043 — Repenser l’IHM du paramétrage du workflow](0043-refondre-ihm-parametrage-workflow.md) | À planifier | Réorganiser `/workflow-settings` en onglets et enregistrer les paramètres simples en ligne. Le ticket 0040 dépend de cette refonte. |
| [0044 — Tests E2E sur les parcours critiques](0044-mettre-en-place-tests-e2e-parcours-critiques.md) | À planifier | Ajouter un exécuteur navigateur, un environnement isolé et un premier scénario d’administration ; définir l’exécution locale et la stratégie CI. |
| [0045 — Lecture des commentaires selon le périmètre](0045-restreindre-lecture-commentaires-perimetre.md) | À planifier | N’exposer les fils de commentaires qu’après vérification de l’accès à leur ressource parent. |
| [0046 — Ajout autorisé de commentaires](0046-autoriser-ajout-commentaires-ressource-parent.md) | À planifier | Vérifier les droits sur la ressource parent, la cohérence du fil et protéger les types de commentaires internes. |
| [0047 — Suppression des utilisateurs gérables](0047-limiter-suppression-utilisateurs-au-perimetre-gerable.md) | À planifier | Appliquer la règle de gérabilité aux suppressions effectuées par un Admin local. |
| [0048 — Usurpation sans cible superadministrateur](0048-interdire-usurpation-croisee-superadministrateurs.md) | À planifier | Refuser l’usurpation d’un autre compte superadministrateur, selon l’ADR 0040. |

## Séquence obligatoire GDAE V3

Le manifeste [`gdae-v3-completion/manifest.json`](gdae-v3-completion/manifest.json)
est la source de vérité pour l'ordre. Exécuter
`bin/cake backlog next gdae-v3-completion` avant chaque ticket. Les tickets
0031 à 0039 dépendent chacun du précédent ; le 0030 recueille les arbitrages
et met à jour les questions métier avant tout développement dépendant.

| Ticket | Sujet | État |
|---|---|---|
| [0030](0030-arbitrer-et-actualiser-le-perimetre-gdae-v3.md) | Arbitrer les règles métier et actualiser le périmètre | Terminé |
| [0031](0031-aligner-dates-jours-travailles-remuneration.md) | Dates, jours travaillés et rémunération | Terminé |
| [0032](0032-habiliter-administration-locale-par-service.md) | Administration des références métier par les rôles ADMIN dans leur périmètre | À planifier |
| [0033](0033-reprendre-une-dae-pendant-son-circuit.md) | Reprise d'une DAE en cours de circuit | À planifier |
| [0034](0034-finaliser-archivage-et-acces-archives.md) | Archivage et accès aux archives | Terminé |
| [0035](0035-completer-notifications-gdae.md) | Notifications quotidiennes et hebdomadaires | À planifier |
| [0036](0036-ajouter-compteur-demandes-a-valider.md) | Compteur et filtre des DAE à valider | À planifier |
| [0037](0037-completer-donnees-imprimees-pdf.md) | Données imprimées du PDF | En cours |
| [0038](0038-respecter-affichage-sans-defilement.md) | Affichage selon les dimensions convenues | À planifier |
| [0039](0039-configurer-et-recetter-gdae-v3.md) | Configuration et recette transversale | À planifier |

Le bonus retenu [0040](0040-parametrer-champs-reinitialises-duplication.md)
reste hors manifeste obligatoire et indépendant du 0039. Il sera réalisé après
le ticket 0043 afin d’intégrer le réglage dans la page réorganisée.

Le [registre des questions](../meetings/questions-ouvertes.md) distingue
les réponses métier du cadrage approuvé. Q-0018-02 à Q-0018-04 et Q-0030-01
sont consignées et appliquées par le 0031. Q-0030-02 et Q-0030-03 sur la
reprise et la rétention, ainsi que Q-0030-07 sur les champs PDF additionnels,
restent ouverts et bloquent respectivement les tickets 0033, 0034 et la
finalisation du ticket 0037. La validation du Contrôle de gestion est déjà
imprimée ; les autres champs seront ajoutés après la réponse métier.
Les acceptations 0027 et 0028 sont terminées et leur clôture ne fait plus
partie de la recette 0039.

## Tickets historiques réconciliés

| Ticket | État constaté | Éléments vérifiés |
|---|---|---|
| [0018 — Jours ouvrés](0018-securiser-la-saisie-des-jours-ouvres-dae.md) | Terminé | Calcul des jours de semaine sans exclusion des jours fériés; les arbitrages de saisie facultative et du zéro sont appliqués au 0031. |
| [0019 — Vue en quatre zones](0019-reprendre-les-quatre-zones-dans-la-vue-dae.md) | Terminé | Vue en lecture seule, visibilité de la zone réservée et tests fonctionnels présents. |
| [0020 — Duplication des DAE](0020-fiabiliser-la-duplication-des-dae.md) | Terminé | Liste canonique de champs réinitialisés et tests ORM/API présents. Le bonus de paramétrage 0040 n'est pas inclus dans ce ticket. |
| [0021 — Habilitations génériques](0021-implementer-les-habilitations-generiques.md) | Terminé pour le vertical départements | Permissions, périmètres et interfaces de gestion avec tests présents. La généralisation du ticket 0007 reste distincte. |
| [0027 — Création par un demandeur](0027-autoriser-creation-applicationform-demandeur.md) | Terminé | Policy et filtrage serveur livrés ; affichage du formulaire, enregistrement HTTP réussi et attribution automatique de `user_id` vérifiés ; 238 tests et 1 015 assertions réussis dans `make test.api`. |
| [0028 — IHM des autorisations de champs](0028-ameliorer-ihm-autorisations-champs.md) | Terminé | Référentiel, API, formulaires et migration historique vérifiés ; 621 tests et 2 282 assertions réussis dans la suite complète. |
| [0029 — Protection des références socles](0029-proteger-references-socles-behavior-commun.md) | Terminé | Behavior, classe `ReferenceTable`, attachements, tests ORM/API et documentation présents. L'ADR 0075 reste au statut proposé pour revue. |

Les autres tickets terminés du backlog racine gardent leurs statuts et
preuves consignés dans leurs fiches. Les workflows de validation et de
visibilité/gérabilité sont terminés selon leurs manifestes respectifs.

## Vérifications et limites

Les tickets applicatifs précisent les suites à exécuter selon leur périmètre.
Les tests MySQL utilisent exclusivement `daetf2_test` via
`DATABASE_TEST_URL`. La recette transversale du 0039 prévoit `make test.all`
si son environnement de test est disponible. Les statuts historiques sont
des constats documentaires ; ils ne valent pas nouvelle exécution des suites.
