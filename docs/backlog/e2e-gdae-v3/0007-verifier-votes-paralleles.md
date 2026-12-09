# 0007 — Vérifier les votes parallèles

**Statut :** Bloqué<br>
**Priorité :** Moyenne — rôles parallèles

**Dépendances :** scénario [0004](0004-terminer-circuit-validation-standard.md), tickets [validation-applicationform/0014 — Vote et clôture](../validation-applicationform/0014-vote-et-cloture.md) et [validation-applicationform/0021 — Concurrence des votes d’un même rôle](../validation-applicationform/0021-concurrence-votes-meme-role.md).<br>
**Bloqueur :** rôles parallèles et séquences exacts à recevoir de DAETF.

## Objectif

Vérifier qu’une étape attribuée à plusieurs rôles ne progresse qu’après
réception de tous les votes requis.

## Critères d’acceptation

1. Le premier vote requis est enregistré sans achever l’étape.
2. L’étape progresse seulement après l’enregistrement de tous les votes
   exigés par la configuration ; un vote unique d’un rôle ne clôt pas les
   autres rôles de la même séquence.
3. Les identités, rôles et ordre des séquences proviennent des données
   approuvées par DAETF.

## Vérification

Exécuter le scénario dans Chromium avec `make test.e2e`.

## Référence

- [ADR 0055 — Workflow de validation](../../adr/0055-workflow-validation-applicationforms.md)
