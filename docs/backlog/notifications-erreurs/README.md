# Sous-workflow notifications et erreurs

Le manifeste `manifest.json` est la source de vérité des statuts et des
dépendances entre fiches. Exécuter `bin/cake backlog next
notifications-erreurs` pour afficher le prochain ticket exécutable.

Le ticket 0002 dépend du ticket 0001, qui sécurise le rendu des messages.
Le ticket 0003 est indépendant de ces deux fiches. Il s’appuie sur le ticket
[0013 — Mutualiser la présentation des erreurs de validation](../0013-mutualiser-la-presentation-des-erreurs-validation.md),
terminé selon l’ADR 0052 ; ce ticket historique reste terminé.

Les ADR 0052, 0060 et 0061 définissent les contrats actuels des erreurs de
validation et des notifications Flash. Toute évolution architecturale
nécessaire sera proposée dans un nouvel ADR avant sa mise en œuvre.

## Fiches dans l’ordre du manifeste

1. [Afficher les messages en texte par défaut](0001-afficher-messages-texte-par-defaut.md)
2. [Unifier l’émission des notifications PHP et JavaScript](0002-unifier-emission-notifications-php-js.md)
3. [Harmoniser le contrat JSON des erreurs API](0003-harmoniser-contrat-erreurs-api.md)

## Références

- [Ticket parent 0050](../0050-creer-sous-workflow-notifications-erreurs.md)
- [Ticket 0013 — Présentation des erreurs de validation](../0013-mutualiser-la-presentation-des-erreurs-validation.md)
- [ADR 0052 — Présentation unifiée des erreurs de validation](../../adr/0052-presentation-unifiee-erreurs-validation-web-api.md)
- [ADR 0060 — Un message Flash par champ invalide](../../adr/0060-un-flash-par-champ-invalide-web.md)
- [ADR 0061 — Gestion unifiée des notifications Flash](../../adr/0061-gestion-unifiee-notifications-flash.md)
