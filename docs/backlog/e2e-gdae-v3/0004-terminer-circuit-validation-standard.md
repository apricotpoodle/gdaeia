# 0004 — Achever un circuit de validation standard

**Statut :** Bloqué<br>
**Priorité :** Moyenne — validation d’une DAE

**Dépendance fonctionnelle :** ticket [validation-applicationform/0014 — Vote et clôture](../validation-applicationform/0014-vote-et-cloture.md).<br>
**Bloqueur :** circuits, rôles et rattachements exacts à recevoir de DAETF.

## Objectif

Faire progresser une DAE synthétique à travers le circuit standard configuré
pour le service, jusqu’à son acceptation finale.

## Critères d’acceptation

1. Chaque étape est présentée au rôle et au service prévus par les données
   approuvées par DAETF.
2. Tous les rôles requis d’une séquence doivent accepter avant que le cycle
   avance vers la suivante.
3. L’acceptation finale place la DAE dans l’état prévu par le workflow.
4. Les rôles, séquences et rattachements ne sont pas inventés en attendant
   les informations de DAETF.

## Vérification

Exécuter le parcours dans Chromium avec les seules données synthétiques E2E.

## Référence

- [ADR 0055 — Workflow de validation](../../adr/0055-workflow-validation-applicationforms.md)
