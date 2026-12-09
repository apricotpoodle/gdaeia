# 0005 — Refuser une DAE et vérifier son état

**Statut :** Bloqué<br>
**Priorité :** Moyenne — décision de validation

**Dépendances :** scénario [0004](0004-terminer-circuit-validation-standard.md) et ticket [validation-applicationform/0014 — Vote et clôture](../validation-applicationform/0014-vote-et-cloture.md).<br>
**Bloqueur :** circuit et rôles exacts à recevoir de DAETF.

## Objectif

Refuser une DAE synthétique au point de décision prévu et vérifier l’état qui
en résulte dans l’interface.

## Critères d’acceptation

1. Le rôle habilité refuse la demande à l’étape configurée, avec le
   commentaire requis par le paramétrage.
2. Le refus clôt immédiatement le cycle conformément à l’ADR 0055 ; l’état
   résultant est affiché et la DAE n’est plus proposée à la validation.
3. Le scénario attend les données de circuit approuvées par DAETF.

## Vérification

Exécuter le scénario dans Chromium avec `make test.e2e` et les fixtures
synthétiques du circuit approuvé.

## Référence

- [ADR 0055 — Workflow de validation](../../adr/0055-workflow-validation-applicationforms.md)
