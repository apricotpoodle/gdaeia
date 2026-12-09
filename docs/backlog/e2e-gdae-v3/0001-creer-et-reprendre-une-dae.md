# 0001 — Créer et reprendre une DAE

**Statut :** Bloqué<br>
**Priorité :** Moyenne — parcours de saisie

**Dépendances fonctionnelles :** tickets [0032](../0032-habiliter-administration-locale-par-service.md) et [0033](../0033-reprendre-une-dae-pendant-son-circuit.md).
**Bloqueur :** séquences, rôles et rattachements exacts à recevoir de DAETF.

## Objectif

Parcourir la création d’une DAE puis sa reprise pendant le cycle, avec des
données synthétiques propres à la pile E2E.

## Critères d’acceptation

1. L’utilisateur de test ouvre le formulaire, crée une DAE et retrouve la
   demande enregistrée dans sa liste autorisée.
2. La même DAE peut être reprise pendant le circuit selon les droits du
   ticket 0033, puis les changements sont enregistrés.
3. Le scénario ne dépend d’aucune donnée copiée de production.

## Vérification

Exécuter le scénario dans Chromium avec `make test.e2e` et vérifier le résultat
dans le rapport Playwright.
