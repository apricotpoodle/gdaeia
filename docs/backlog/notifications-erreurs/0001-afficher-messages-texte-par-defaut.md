# 0001 — Afficher les messages en texte par défaut

**Statut :** Prêt<br>
**Priorité :** Haute — sécurité du rendu

## Objectif

Afficher les messages Flash PHP et les notifications JavaScript comme du
texte par défaut. Garder le rendu HTML uniquement derrière une voie
explicitement demandée et documentée.

## Critères d’acceptation

1. Un message contenant des balises ou des caractères HTML est affiché comme
   texte dans les voies PHP et JavaScript par défaut.
2. Le rendu HTML exige une option ou méthode explicite, documentée et réservée
   au contenu sûr ; les valeurs dynamiques y sont échappées ou assainies.
3. Les types de notification, l’empilement, la fermeture et les durées
   existantes restent couverts par des tests de non-régression.
4. L’évolution du comportement est réconciliée avec l’ADR 0061 accepté, qui
   autorise actuellement le HTML dynamique et impose l’échappement des
   interpolations ; toute évolution architecturale est proposée dans un nouvel
   ADR avant sa mise en œuvre.

## Vérifications

- Ajouter des tests pour les rendus texte PHP et JavaScript et pour la voie
  HTML explicitement activée.
- Vérifier les comportements de fermeture et de durée des notifications.

## Références

- [ADR 0061 — Gestion unifiée des notifications Flash Web](../../adr/0061-gestion-unifiee-notifications-flash.md)
- [ADR 0027 — Gestion des messages Flash dynamiques](../../adr/0027-gestion-messages-flash-dynamiques.md)
- [Documentation du gestionnaire JavaScript](../../../webroot/js/core/README.md)
