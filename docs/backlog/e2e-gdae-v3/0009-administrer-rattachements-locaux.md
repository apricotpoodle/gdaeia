# 0009 — Administrer les rattachements locaux

**Statut :** Bloqué<br>
**Priorité :** Moyenne — administration par service

**Dépendance fonctionnelle :** ticket [0032](../0032-habiliter-administration-locale-par-service.md).
**Bloqueur :** rôles et rattachements exacts à recevoir de DAETF.

## Objectif

Administrer les rattachements locaux d’utilisateurs et de codes CGR dans le
périmètre de service autorisé.

## Critères d’acceptation

1. Un compte Admin habilité peut ajouter et retirer les rattachements permis
   pour un service visible.
2. Le même compte ne peut pas modifier les rattachements d’un service hors de
   son périmètre.
3. Les changements restent cohérents après rechargement de la page.
4. Les comptes, services et rattachements sont des données synthétiques.

## Vérification

Exécuter le scénario dans Chromium avec `make test.e2e`.

## Références

- [ADR 0064 — Administration de l’arbre des départements](../../adr/0064-administration-arbre-departements.md)
- [ADR 0072 — Associations multiples des départements et CGR](../../adr/0072-associations-multiples-departements-cgr.md)
