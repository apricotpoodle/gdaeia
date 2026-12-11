# 0050 — Créer le sous-workflow des notifications et erreurs

**Statut :** À planifier

**Priorité :** Haute — sécurité et cohérence des messages

## Nature du ticket

Ce ticket parent organise les travaux sur l’affichage et l’émission des
notifications, ainsi que sur le contrat des erreurs API, dans le
sous-workflow [notifications-erreurs/](notifications-erreurs/README.md).
Le manifeste est la source de vérité des statuts et des dépendances internes.

## Objectif

Sécuriser le rendu des messages par défaut, unifier leur émission entre PHP
et JavaScript, puis harmoniser l’enveloppe JSON des erreurs API. Le ticket
[0013 — Mutualiser la présentation des erreurs de validation](0013-mutualiser-la-presentation-des-erreurs-validation.md)
est terminé et constitue le socle du travail sur les erreurs ; il n’est pas
rouvert.

## Travail à réaliser

- [ ] Exécuter les trois fiches du
  [sous-workflow](notifications-erreurs/README.md) dans l’ordre indiqué par
  son manifeste.
- [ ] Garder le ticket 0002 dépendant du ticket 0001 ; laisser le ticket 0003
  indépendant de ces deux tickets.
- [ ] Après chaque fiche, synchroniser son statut dans le manifeste et
  exécuter `bin/cake backlog next notifications-erreurs`.

## Critères d’acceptation

1. Les trois fiches sont répertoriées dans le manifeste avec leur statut et
   leurs dépendances ; la commande identifie le prochain ticket exécutable.
2. Le rendu sûr par défaut, l’émission commune PHP/JavaScript et le contrat
   d’erreur API sont suivis séparément dans les fiches dédiées.
3. Le ticket 0013 reste terminé et référencé comme fondation du travail sur
   les erreurs.

## Vérifications

- Valider la syntaxe JSON du manifeste, l’unicité des identifiants du
  sous-workflow et les liens locaux.
- Exécuter `bin/cake backlog next notifications-erreurs`.

## Références

- [Sous-workflow notifications et erreurs](notifications-erreurs/README.md)
- [Ticket 0013 — Présentation des erreurs de validation](0013-mutualiser-la-presentation-des-erreurs-validation.md)
- [ADR 0052 — Présentation unifiée des erreurs de validation](../adr/0052-presentation-unifiee-erreurs-validation-web-api.md)
- [ADR 0061 — Gestion unifiée des notifications Flash Web](../adr/0061-gestion-unifiee-notifications-flash.md)
