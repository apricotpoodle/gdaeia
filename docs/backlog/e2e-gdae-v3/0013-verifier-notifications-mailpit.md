# 0013 — Vérifier les notifications dans Mailpit

**Statut :** Bloqué<br>
**Priorité :** Moyenne — notifications des parcours

**Dépendances fonctionnelles :** tickets [0035](../0035-completer-notifications-gdae.md) et [validation-applicationform/0016 — Relances](../validation-applicationform/0016-relances.md).<br>
**Bloqueur :** circuits, rôles et rattachements exacts à recevoir de DAETF.

## Objectif

Vérifier dans Mailpit les notifications immédiates liées au cycle et celles
envoyées après l’acceptation finale d’une DAE.

## Critères d’acceptation

1. Une transition configurée produit la notification immédiate prévue.
2. L’acceptation finale déclenche la notification correspondante aux
   destinataires définis par le ticket 0035.
3. Le contenu et les destinataires sont contrôlés avec les comptes
   synthétiques du circuit approuvé.
4. Le test consulte Mailpit E2E et n’envoie aucun courriel hors de la pile.

## Vérification

Exécuter le scénario avec `make test.e2e` et contrôler les messages dans le
Mailpit de la pile E2E.
