# 0044 — Mettre en place des tests E2E sur les parcours critiques

**Statut :** À planifier

**Priorité :** Moyenne — compléter la couverture par des scénarios navigateur

## Contexte

Le projet possède des tests unitaires et des tests d’intégration ORM et HTTP.
Il ne dispose pas encore d’un exécuteur de navigateur ni d’un scénario E2E
automatisé. La base de code permet toutefois de lancer l’application et ses
services avec Docker Compose, et les parcours authentifiés sont déjà couverts
au niveau HTTP.

Les tests d’intégration MySQL sont protégés pour cibler exclusivement
`daetf2_test`. Un test E2E qui lance l’application dans un navigateur doit
disposer d’un environnement et de données dédiés afin de rester reproductible
et de ne jamais modifier une base de développement ou de production.

## Objectif

Ajouter un socle de tests de bout en bout exécutant un navigateur réel contre
l’application, puis couvrir un premier parcours d’administration critique.
Ces scénarios complètent les tests unitaires et d’intégration sans les
remplacer.

## Travaux à réaliser

- Choisir un outil d’automatisation du navigateur compatible avec la version
  de l’application et son exécution sous Docker Compose ; documenter le choix.
- Préparer une configuration E2E isolée : application, base de données
  dédiée, compte administrateur de test et données minimales reproductibles.
- Ajouter une garde empêchant les scénarios E2E de cibler les bases de
  développement, de test d’intégration ou de production.
- Fournir une commande locale non interactive qui prépare l’environnement,
  lance les scénarios et restitue leurs résultats.
- Automatiser un premier parcours navigateur : connexion administrateur,
  modification du réglage d’un champ réinitialisé lors de la duplication
  d’une DAE, puis vérification de la valeur après rechargement de la page.
- Déterminer et documenter le mode d’exécution en intégration continue si un
  pipeline distant est retenu ; garder la commande locale exploitable sans
  service externe.
- Documenter la remise à zéro des données, les prérequis et le diagnostic des
  échecs courants.

## Critères d’acceptation

1. Le dépôt contient une configuration de navigateur automatisé versionnée et
   une commande documentée pour exécuter les E2E localement.
2. L’environnement E2E utilise une base dédiée, des données déterministes et
   une garde qui refuse toute base hors du périmètre E2E.
3. Le scénario initial traverse l’interface et le serveur : l’administrateur
   se connecte, modifie un réglage de duplication, puis retrouve la valeur
   enregistrée après rechargement.
4. Les scénarios peuvent être relancés de manière indépendante et remettent
   leur état de test à zéro sans affecter les autres bases.
5. La stratégie d’exécution en CI est documentée ; si le projet retient un
   pipeline distant, les E2E y sont exécutés avec un résultat consultable.
6. Les suites unitaires et d’intégration existantes restent indépendantes et
   continuent de cibler leurs environnements actuels.

## Vérifications

- Exécuter la nouvelle commande E2E au moins deux fois de suite afin de
  vérifier sa reproductibilité et la remise à zéro des données.
- Vérifier que la garde refuse explicitement les bases de développement,
  d’intégration et de production.
- Exécuter `make test.all` pour confirmer que les nouvelles dépendances et
  configurations ne perturbent pas les suites existantes.
- Si une CI distante est retenue, vérifier le scénario dans cette exécution
  et rendre ses résultats consultables.

## Références

- [Ticket 0002 — Étendre la couverture de tests applicatifs](0002-etendre-la-couverture-de-tests.md)
- [ADR 0053 — Stratégie de tests unitaires et d’intégration](../adr/0053-strategie-tests-unitaires-et-integration.md)
- `tests/bootstrap.php` — garde de la base MySQL d’intégration
- `src/Controller/UsersController.php` — connexion Web
- `docs/backlog/0040-parametrer-champs-reinitialises-duplication.md` — réglage utilisé dans le scénario initial
