# 0044 — Mettre en place des tests E2E sur les parcours critiques

**Statut :** Terminé

**Priorité :** Moyenne — compléter la couverture par des scénarios navigateur

## Contexte

Le projet possédait des tests unitaires et des tests d’intégration ORM et HTTP,
mais pas d’exécuteur navigateur. Le socle Playwright a depuis été livré avec
une pile Docker isolée, une base jetable et un premier scénario de réglage de
duplication. Les parcours métier complémentaires sont suivis dans le ticket
parent [0049](0049-organiser-scenarios-e2e-gdae-v3.md).

## Objectif livré

Fournir un socle de tests de bout en bout exécutant Chromium contre
l’application et couvrir un premier parcours d’administration critique. Ces
scénarios complètent les tests unitaires et d’intégration sans les remplacer.

## Travail réalisé

- [x] Ajouter Playwright avec une version identique à celle de l’image
  navigateur.
- [x] Préparer une pile E2E isolée : application, MySQL 8.4 jetable, Mailpit,
  compte super-administrateur synthétique et seed dédié.
- [x] Protéger l’environnement contre le ciblage d’une base de développement,
  de test d’intégration ou de production.
- [x] Fournir `make test.e2e` pour préparer la pile, lancer le scénario et
  supprimer les conteneurs et volumes E2E à la fin.
- [x] Automatiser la connexion, la modification du réglage de duplication et
  la vérification de la valeur après rechargement.
- [x] Documenter la configuration locale, les prérequis, la remise à zéro et
  le diagnostic dans les README racine et applicatif.
- [x] Ignorer les rapports, vidéos, traces et captures Playwright dans Git.

## Critères d’acceptation

1. [x] Le dépôt contient la configuration Playwright et une commande locale
   documentée.
2. [x] L’environnement utilise une base dédiée, des données synthétiques et
   une garde qui refuse les bases hors du périmètre E2E.
3. [x] Le super-administrateur synthétique modifie le réglage de duplication
   et retrouve sa valeur après rechargement.
4. [x] Chaque exécution reconstruit la base et les données E2E puis supprime
   ses volumes sans affecter les autres bases.
5. [x] La commande locale constitue le mode d’exécution documenté ; aucune
   exécution distante n’est nécessaire pour ce socle.
6. [x] Les suites unitaires et d’intégration gardent leurs environnements
   actuels ; Playwright utilise la base E2E séparée.

## Vérifications de clôture

Les fichiers de configuration, le scénario Playwright, le seed, la garde de
base et le nettoyage des volumes ont été examinés le 9 décembre 2026. Les
commandes de tests ne sont pas relancées lors de cette clôture documentaire.

## Références

- [README applicatif — Tests end-to-end](../../README.md)
- [ADR 0082 — Socle de tests E2E avec Playwright](../adr/0082-socle-tests-end-to-end-playwright.md)
- [Ticket parent 0049 — Scénarios E2E GDAE V3](0049-organiser-scenarios-e2e-gdae-v3.md)
