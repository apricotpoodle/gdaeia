# 0003 — Harmoniser le contrat JSON des erreurs API

**Statut :** Prêt<br>
**Priorité :** Haute — cohérence du contrat API

**Dépendance fonctionnelle :** ticket [0013 — Mutualiser la présentation des erreurs de validation](../0013-mutualiser-la-presentation-des-erreurs-validation.md), terminé.

## Objectif

Uniformiser l’enveloppe JSON des erreurs de validation et des exceptions API.
Conserver le contrat détaillé et le statut HTTP 422 des erreurs de validation,
ainsi que le statut et les en-têtes HTTP propres aux exceptions.

## Critères d’acceptation

1. Toute réponse JSON d’erreur utilise l’enveloppe `{success, message,
   errors}` et indique `success: false`.
2. Les erreurs de validation conservent HTTP 422, le résumé dans `message`
   et la liste complète des erreurs structurées dans `errors`, conformément
   aux ADR 0052 et 0060 et au ticket 0013.
3. Les exceptions conservent leur statut HTTP et leurs en-têtes, exposent leur
   message prévu pour le client et ne sont pas transformées en erreurs de
   validation ni enrichies de détails internes sensibles.
4. La représentation de `errors` est cohérente lorsque l’exception ne porte
   pas de détails de validation ; elle ne modifie pas la structure détaillée
   des erreurs de validation.
5. Les clients et tests concernés continuent de traiter les réponses selon
   leur statut et leur message.

## Vérifications

- Ajouter des tests HTTP pour les validations et pour plusieurs statuts
  d’exception, y compris la conservation des en-têtes concernés.
- Vérifier les consommateurs JavaScript et documenter le contrat commun.

## Références

- [Ticket 0013 — Mutualiser la présentation des erreurs de validation](../0013-mutualiser-la-presentation-des-erreurs-validation.md)
- [ADR 0052 — Présentation unifiée des erreurs de validation Web et API](../../adr/0052-presentation-unifiee-erreurs-validation-web-api.md)
- [Documentation des contrôleurs API](../../../src/Controller/Api/README.md)
