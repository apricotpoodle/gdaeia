# 0010 — Outrepasser une étape échue

**Statut :** Bloqué<br>
**Priorité :** Moyenne — traitement d’un cycle bloqué

**Dépendances :** scénario [0004](0004-terminer-circuit-validation-standard.md), ticket [0041](../0041-administrer-permissions-par-role.md) et ticket [validation-applicationform/0016 — Relances](../validation-applicationform/0016-relances.md).<br>
**Bloqueur :** circuit et rôle Admin habilité exacts à recevoir de DAETF.

## Objectif

Outrepasser une étape échue d’un cycle de test avec un compte Admin qui
possède explicitement l’autorisation prévue.

## Critères d’acceptation

1. Le cycle de test atteint une étape échue selon le délai configuré.
2. Le compte Admin habilité peut appliquer l’outrepassement prévu par le
   workflow et voit le résultat de la transition.
3. Le scénario utilise les séquences et habilitations approuvées par DAETF.

## Vérification

Exécuter le scénario dans Chromium avec `make test.e2e` et une horloge ou des
données de test permettant de rendre l’étape échue sans délai réel.

## Référence

- [ADR 0063 — Outrepassement des validations workflow](../../adr/0063-outrepassement-validations-workflow.md)
