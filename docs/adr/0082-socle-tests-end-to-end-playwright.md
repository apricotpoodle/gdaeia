# ADR 0082 : Socle réutilisable de tests end-to-end avec Playwright

**Date :** 9 décembre 2026  
**Statut :** Proposé  
**Dépendances :** [ADR 0002](./0002-connexion-base-de-donnees.md), [ADR 0028](./0028-authentification-evolutive-et-impersonate.md), [ADR 0053](./0053-strategie-tests-unitaires-et-integration.md), [ADR 0058](./0058-separation-parametrage-global-workflow.md)

## Contexte

Les tests unitaires et fonctionnels CakePHP couvrent les règles métier et les
contrôleurs, mais ne pilotent pas un navigateur réel. Un socle local est
nécessaire pour valider les parcours Web sur Chromium sans accéder aux bases
de développement ou d’intégration.

## Décision proposée

1. Ajouter `@playwright/test` en dépendance de développement, avec une version
   verrouillée identique à celle de l’image Playwright officielle.
2. Stocker les scénarios dans `tests/e2e/` et les lancer depuis le conteneur
   Playwright de la pile Docker E2E décrite par le dépôt racine.
3. Utiliser une base MySQL 8.4 jetable, reconstruite à chaque exécution ; les
   migrations et le seed E2E ne doivent jamais viser `daetf2_test` ni une base
   de développement.
4. Créer le compte de test par un seed réservé à cet environnement. Ses
   identifiants sont transmis par le fichier local ignoré `.env.e2e.local` et
   ne sont utilisés que dans la base synthétique.
5. Conserver le rapport HTML sous `playwright-report/` et les vidéos de chaque
   exécution, traces et captures sous `test-results/`. Ces dossiers sont
   ignorés par Git.

## Justification

Le navigateur Chromium fourni par l’image officielle rend le comportement
Web reproductible sans installer de navigateurs sur l’hôte. Le paquet npm et
l’image utilisent le même numéro de version pour éviter les incompatibilités.
La base et le Mailpit isolés empêchent les scénarios E2E de toucher aux
services de développement.

## Conséquences

### Positives

* Les parcours utilisateur sont exercés dans un navigateur réel.
* La configuration, les données et les services E2E sont isolés de ceux du
  développement.
* Le rapport et les vidéos restent disponibles après l’arrêt de la pile, sans
  ajouter les artefacts binaires au dépôt Git.

### Négatives

* Les exécutions nécessitent Docker et le téléchargement initial des images.
* La base doit être reconstruite pour garantir le même état initial à chaque
  lancement.
