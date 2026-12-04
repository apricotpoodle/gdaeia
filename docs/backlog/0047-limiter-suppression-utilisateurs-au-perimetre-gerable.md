# 0047 — Limiter la suppression des utilisateurs au périmètre gérable

**Statut :** À planifier

**Priorité :** Haute — empêcher la suppression d’utilisateurs hors périmètre

## Contexte

`UserPolicy::canDelete()` vérifie la permission `users.delete`, le rôle de
l’opérateur et l’interdiction de supprimer son propre compte. Elle ne vérifie
pas que la cible est gérable par un administrateur local. La route Web charge
la cible directement par identifiant avant d’appeler cette Policy. Un Admin
local disposant de cette permission peut donc cibler un compte non
superadministrateur d’un autre périmètre.

L’opérateur a confirmé que la règle de périmètre gérable s’applique aussi aux
suppressions d’utilisateurs.

## Objectif

Appliquer aux suppressions le contrôle de gérabilité des utilisateurs, en
conservant les protections propres au compte courant et aux comptes
superadministrateurs.

## Travaux à réaliser

- Faire vérifier par la Policy que la cible d’un administrateur local est
  incluse dans son périmètre gérable, en réutilisant le finder sémantique
  existant.
- Garder le refus de supprimer son propre compte et un compte
  superadministrateur.
- Vérifier le contrôle sur le parcours Web et tout autre point d’entrée de
  suppression.
- Ajouter des tests de Policy et de contrôleur pour les cibles gérables et
  hors périmètre.

## Critères d’acceptation

1. Un administrateur local autorisé peut supprimer une cible non
   superadministratrice qu’il peut gérer.
2. Une requête directe visant une cible hors de son périmètre est refusée,
   même si l’opérateur connaît son identifiant.
3. La suppression de son propre compte et d’un compte superadministrateur
   reste refusée.
4. Un superadministrateur conserve le comportement prévu par les règles
   existantes.
5. Les tests couvrent les refus et les accès permis côté Policy et contrôleur.

## Références

- [ADR 0069 — Habilitations par rôles et périmètres](../adr/0069-habilitations-par-roles-et-perimetres.md)
- [ADR 0073 — Visibilité et gérabilité des utilisateurs](../adr/0073-visibilite-et-manageabilite-des-utilisateurs.md)
- `src/Policy/UserPolicy.php`
- `src/Model/Table/UsersTable.php`
- `src/Controller/UsersController.php`
