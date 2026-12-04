# 0048 — Interdire l’usurpation croisée des superadministrateurs

**Statut :** À planifier

**Priorité :** Moyenne — respecter la séparation des comptes administrateurs

## Contexte

L’ADR 0040 réserve l’usurpation aux profils superadministrateurs vers des
profils classiques et interdit l’usurpation croisée entre administrateurs.
`UserPolicy::canImpersonate()` refuse l’auto-usurpation et l’usurpation en
cascade, mais ne refuse pas une cible dont `issuperuser` est vrai.

## Objectif

Faire appliquer par la Policy la restriction des cibles définie dans l’ADR
0040.

## Travaux à réaliser

- Refuser l’usurpation lorsque la cible est un superadministrateur.
- Conserver les contrôles existants sur le rôle de l’opérateur, son état
  d’usurpation et l’auto-usurpation.
- Ajouter les tests de Policy et de contrôleur qui couvrent une cible
  superadministratrice.

## Critères d’acceptation

1. Un superadministrateur peut usurper un compte classique autorisé.
2. Une requête directe visant un autre superadministrateur est refusée.
3. L’auto-usurpation et l’usurpation en cascade restent refusées.
4. Les tests couvrent ces décisions côté Policy et sur la route Web.

## Références

- [ADR 0040 — Mécanisme d’usurpation d’identité](../adr/0040-mecanisme-usurpation-identite-impersonate.md)
- [ADR 0069 — Habilitations par rôles et périmètres](../adr/0069-habilitations-par-roles-et-perimetres.md)
- `src/Policy/UserPolicy.php`
- `src/Controller/UsersController.php`
