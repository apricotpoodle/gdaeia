# Backlog technique transitoire

Ce répertoire conserve les travaux planifiés tant que le projet ne dispose pas d'un gestionnaire de tickets.

## Convention

Chaque fiche porte un numéro stable et un intitulé explicite. Elle précise le contexte, la priorité, les critères d'acceptation et les références utiles (ADR, code ou documentation).

Les statuts utilisés sont : `À planifier`, `Prêt`, `En cours`, `Bloqué` et
`Terminé`. Les fiches `Implémenté` décrivent une livraison de code dont la
configuration métier ou la recette reste à effectuer par l'opérateur.

La [synthèse exhaustive du backlog](SYNTHESE.md) recense les tickets racine et
les sous-workflows `validation-applicationform`,
`visibilite-manageabilite`, `gdae-v3-completion`, `e2e-gdae-v3` et
`notifications-erreurs`. Les
manifestes des sous-workflows sont leur source de vérité opérationnelle.

## Tickets actifs

- [0026 — Exécuter le plan d'architecture et de backlog en huit étapes](0026-executer-le-plan-architecture-et-backlog.md) — priorité haute ; ticket parent reprenable sur plusieurs sessions.
- [0001 — Mettre en place un gestionnaire de tickets](0001-mettre-en-place-un-gestionnaire-de-tickets.md) — priorité moyenne.
- [0002 — Étendre la couverture de tests applicatifs](0002-etendre-la-couverture-de-tests.md) — priorité haute.
- [0017 — Implémenter les circuits courts locaux de validation](0017-implementer-les-circuits-courts-locaux.md) — implémenté selon l’ADR 0070 ; configuration métier manuelle à effectuer.
- [0022 — Mettre à jour le référentiel des départements](0022-mettre-a-jour-le-referentiel-des-departements.md) — priorité moyenne ; actualiser principalement les fils de SEM/Rédac avec une procédure contrôlée.
- [0023 — Migrer la base de données vers une nouvelle instance](0023-migrer-la-base-de-donnees.md) — priorité moyenne ; documenter une exportation/restauration reproductible et vérifiable.
- [0041 — Administrer les permissions par rôle](0041-administrer-permissions-par-role.md) — en cours ; catalogue, lecture API et grille livrés, mutations d'ajout/retrait et vérifications finales restantes.
- [0042 — Corriger le filtre des DAE en cours](0042-filtrer-correctement-les-dae-en-cours.md) — implémenté ; recette manuelle des listes courante et des archives à consigner.
- [0043 — Repenser l'IHM du paramétrage du workflow](0043-refondre-ihm-parametrage-workflow.md) — implémenté ; recette clavier et responsive à consigner.
- [0045 — Restreindre la lecture des commentaires au périmètre du dossier](0045-restreindre-lecture-commentaires-perimetre.md) — priorité haute ; vérifier l’accès à la ressource parent avant de renvoyer son fil de commentaires.
- [0046 — Autoriser l’ajout de commentaires sur la ressource parent](0046-autoriser-ajout-commentaires-ressource-parent.md) — priorité haute ; contrôler la cible, le fil parent et les types de commentaires internes.
- [0047 — Limiter la suppression des utilisateurs au périmètre gérable](0047-limiter-suppression-utilisateurs-au-perimetre-gerable.md) — priorité haute ; appliquer la gérabilité à la suppression par un Admin local.
- [0048 — Interdire l’usurpation croisée des superadministrateurs](0048-interdire-usurpation-croisee-superadministrateurs.md) — priorité moyenne ; refuser l’usurpation d’un compte superadministrateur.
- [0049 — Organiser les scénarios E2E GDAE V3](0049-organiser-scenarios-e2e-gdae-v3.md) — priorité moyenne ; suivre les quinze parcours Playwright dans un sous-workflow dédié.
- [0050 — Créer le sous-workflow des notifications et erreurs](0050-creer-sous-workflow-notifications-erreurs.md) — priorité haute ; sécuriser le rendu, unifier l’émission PHP/JavaScript et harmoniser les erreurs API.

## Tickets terminés

- [0007 — Séparer les accès aux menus des permissions d'administration](0007-separer-acces-menus-et-permissions-administration.md) — séparation des menus et permissions, Policies et périmètres V1 livrés ; la gestion des descendants et des droits individuels reste différée.
- [0027 — Autoriser la création d'une Applicationform par un demandeur](0027-autoriser-creation-applicationform-demandeur.md) — parcours HTTP de création et attribution automatique du créateur vérifiés le 18 novembre 2026 (`make test.api`, 238 tests et 1 015 assertions).
- [0024 — Généraliser les associations des départements](0024-generaliser-les-associations-des-departements.md) — priorité haute.
- [0013 — Mutualiser la présentation des erreurs de validation](0013-mutualiser-la-presentation-des-erreurs-validation.md) — priorité moyenne.
- [0014 — Détecter et tracer la perte de session](0014-detecter-et-tracer-la-perte-de-session.md) — priorité haute.
- [0015 — Rediriger vers la connexion après expiration de session](0015-rediriger-vers-la-connexion-apres-expiration-de-session.md) — priorité haute.
- [0016 — Couvrir le parcours de reconnexion](0016-couvrir-le-parcours-de-reconnexion.md) — priorité haute.
- [0018 — Sécuriser la saisie des jours ouvrés d'une DAE](0018-securiser-la-saisie-des-jours-ouvres-dae.md) — priorité haute.
- [0025 — Séparer la visibilité et la gérabilité des utilisateurs](0025-separer-visibilite-et-manageabilite-utilisateurs.md) — priorité haute.
- [0020 — Fiabiliser la duplication des DAE](0020-fiabiliser-la-duplication-des-dae.md) — priorité haute.
- [0019 — Reprendre les quatre zones dans la vue d'une DAE](0019-reprendre-les-quatre-zones-dans-la-vue-dae.md) — vue en lecture seule livrée et couverte par les tests.
- [0021 — Implémenter les habilitations génériques](0021-implementer-les-habilitations-generiques.md) — vertical d'administration des départements livré.
- [0029 — Protéger les références socles avec un Behavior commun](0029-proteger-references-socles-behavior-commun.md) — Behavior et parcours Web/API livrés ; l'ADR 0075 reste proposé.
- [0028 — Améliorer l'IHM des autorisations de champs](0028-ameliorer-ihm-autorisations-champs.md) — acceptations ORM, API, formulaires Web et migration vérifiées le 18 novembre 2026 (`make test.all`, 621 tests et 2 282 assertions).
- [0040 — Paramétrer les champs réinitialisés à la duplication](0040-parametrer-champs-reinitialises-duplication.md) — réglage livré dans `/workflow-settings`, tests automatisés exécutés le 27 novembre 2026.
- [0044 — Mettre en place des tests E2E sur les parcours critiques](0044-mettre-en-place-tests-e2e-parcours-critiques.md) — socle Playwright, pile Docker isolée, seed synthétique et premier scénario livrés ; le suivi des parcours GDAE V3 continue dans le ticket 0049.

## Séquence de finalisation GDAE V3

Les fiches 0030 à 0039, à la racine de `docs/backlog/`, sont exécutées dans l'ordre du manifeste
[gdae-v3-completion/manifest.json](gdae-v3-completion/manifest.json). Utiliser
`bin/cake backlog next gdae-v3-completion` pour identifier la prochaine fiche
et consulter son statut. Le [ticket 0030](0030-arbitrer-et-actualiser-le-perimetre-gdae-v3.md)
est `Terminé`; les réponses métier encore attendues sont suivies dans les
tickets concernés. Le 0031 est `Terminé`; les arbitrages Q-0018-02 à 04 y sont
consignés et appliqués.
Le ticket 0040 est un bonus terminé, hors du manifeste obligatoire et
indépendant du 0039. Son réglage est intégré à la page réorganisée du ticket
0043.

## Scénarios E2E GDAE V3

Le [ticket parent 0049](0049-organiser-scenarios-e2e-gdae-v3.md) suit les
parcours navigateur et le sous-workflow
[`e2e-gdae-v3/`](e2e-gdae-v3/README.md). Son manifeste énumère les quinze
scénarios, leurs dépendances et leur avancement. Utiliser
`bin/cake backlog next e2e-gdae-v3` pour repérer le prochain scénario ; la
commande reste en lecture seule. Les parcours nécessitant les circuits,
rôles ou rattachements exacts restent bloqués jusqu’à leur validation avec
DAETF.

## Notifications et erreurs

Le [ticket parent 0050](0050-creer-sous-workflow-notifications-erreurs.md)
organise les trois fiches du sous-workflow
[`notifications-erreurs/`](notifications-erreurs/README.md). Son manifeste
ordonne les tâches : affichage texte par défaut, émission commune PHP et
JavaScript, puis contrat JSON des erreurs API. Le ticket 0003 s’appuie sur le
[ticket 0013 terminé](0013-mutualiser-la-presentation-des-erreurs-validation.md)
et reste indépendant des deux premières fiches. Utiliser
`bin/cake backlog next notifications-erreurs` pour trouver le prochain ticket
exécutable.

## Migration vers un gestionnaire de tickets

Le ticket `0001` planifie le choix et la mise en place du futur outil. Lors de cette adoption, chaque fiche active sera créée dans l'outil retenu en conservant ses références. Ce répertoire pourra alors être archivé ou supprimé par un commit dédié.
