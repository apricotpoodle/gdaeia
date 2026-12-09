# 0002 — Vérifier dates, jours, rémunération et avertissements

**Statut :** Prêt<br>
**Priorité :** Moyenne — règles de saisie DAE

**Dépendance fonctionnelle :** ticket [0031](../0031-aligner-dates-jours-travailles-remuneration.md).

## Objectif

Vérifier dans le navigateur les règles des dates, des jours travaillés, du
calcul de rémunération et de l’avertissement affiché avant enregistrement.

## Critères d’acceptation

1. Les dates valides sont acceptées ; la date de fin est désactivée pour un
   CDI et les jours travaillés restent facultatifs et modifiables.
2. Les jours de semaine, y compris les jours fériés, sont comptés. Zéro est
   refusé lorsque la période contient un jour de semaine.
3. Le salaire de base suit l’unité autorisée ; pour €/jour sans nombre de
   jours saisi, il reste vide. €/heure n’est pas disponible en nouvelle
   saisie.
4. L’avertissement d’une valeur de zéro apparaît avant l’enregistrement et
   les résultats persistés sont vérifiés après rechargement.
5. Le courriel lié au zéro apparaît dans Mailpit après un enregistrement
   réussi et n’est pas envoyé lorsque l’enregistrement échoue.

## Vérification

Exécuter le scénario dans la pile E2E isolée avec `make test.e2e` et vérifier
le courriel dans son Mailpit.
