# 0011 — Réinitialiser et relancer un cycle

**Statut :** Bloqué<br>
**Priorité :** Moyenne — reprise exceptionnelle

**Dépendances :** scénario [0004](0004-terminer-circuit-validation-standard.md), ticket [0033](../0033-reprendre-une-dae-pendant-son-circuit.md) et ticket [validation-applicationform/0018 — Annulation et réinitialisation](../validation-applicationform/0018-annulation-et-reinitialisation.md).<br>
**Bloqueur :** séquences et rôles exacts à recevoir de DAETF.

## Objectif

Vérifier la réinitialisation et la relance d’un cycle avant sa dernière
séquence, puis le refus d’une réinitialisation à la dernière séquence.

## Critères d’acceptation

1. Un Admin habilité peut remettre à zéro un cycle avant sa dernière
   séquence et relancer la DAE.
2. Les votes et étapes du cycle remis à zéro ne sont plus présentés comme
   actifs ; les données métier de la DAE restent disponibles.
3. Dès l’ouverture de la dernière séquence, la même demande de
   réinitialisation est refusée, même si des votes restent attendus.
4. Les séquences et rôles correspondent aux données approuvées par DAETF.

## Vérification

Exécuter les deux cas dans Chromium avec `make test.e2e`.

## Références

- [ADR 0056 — Remise à zéro d’un cycle](../../adr/0056-remise-a-zero-cycle-validation.md)
- [ADR 0076 — Limiter la remise à zéro avant la dernière séquence](../../adr/0076-limiter-remise-a-zero-avant-derniere-sequence.md)
