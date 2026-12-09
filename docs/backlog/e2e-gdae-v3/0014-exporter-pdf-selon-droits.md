# 0014 — Exporter un PDF selon les droits

**Statut :** Bloqué<br>
**Priorité :** Moyenne — impression des DAE

**Dépendance fonctionnelle :** ticket [0037](../0037-completer-donnees-imprimees-pdf.md).<br>
**Bloqueur :** réponse à Q-0030-07 sur les champs PDF additionnels.

## Objectif

Exporter une DAE en PDF et vérifier les champs déjà définis ainsi que les
autorisations applicables.

## Critères d’acceptation

1. Le PDF contient les champs et éléments de workflow déjà approuvés.
2. Les champs réservés ne sont pas révélés à un rôle qui n’est pas autorisé
   à les consulter.
3. Une DAE sans valeur facultative reste exportable.
4. Aucun champ encore en attente de Q-0030-07 n’est ajouté ou figé par ce
   scénario.

## Vérification

Exporter le PDF dans Chromium avec `make test.e2e`, puis vérifier le document
généré sans dépendre de champs métier non arbitrés.

## Références

- [ADR 0062 — Export PDF des Applicationforms](../../adr/0062-export-pdf-applicationform.md)
- [Question Q-0030-07](../../meetings/questions-ouvertes.md)
