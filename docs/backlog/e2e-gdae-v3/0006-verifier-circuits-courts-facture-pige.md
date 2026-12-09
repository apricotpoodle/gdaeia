# 0006 — Vérifier les circuits courts Facture et Pige

**Statut :** Bloqué<br>
**Priorité :** Moyenne — circuits par contrat

**Dépendances fonctionnelles :** tickets [0017](../0017-implementer-les-circuits-courts-locaux.md), [0032](../0032-habiliter-administration-locale-par-service.md) et [validation-applicationform/0014 — Vote et clôture](../validation-applicationform/0014-vote-et-cloture.md).<br>
**Bloqueur :** règles, rôles et rattachements exacts à recevoir de DAETF.

## Objectif

Vérifier les parcours courts Facture → SGR et Pige → Contrôle de gestion avec
des services et des comptes de test synthétiques.

## Critères d’acceptation

1. Une DAE Facture suit le circuit court Facture → SGR configuré.
2. Une DAE Pige suit le circuit court Pige → Contrôle de gestion configuré.
3. Les règles locales et les rattachements correspondent aux informations
   approuvées par DAETF, sans ordre de rôles codé en dur dans les fixtures.
4. Les accès directs restent soumis aux autorisations du serveur.

## Vérification

Exécuter chaque parcours dans Chromium avec `make test.e2e`.

## Référence

- [ADR 0070 — Circuits courts locaux par contrat](../../adr/0070-circuits-courts-locaux-par-contrat.md)
