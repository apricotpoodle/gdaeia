# 0002 — Unifier l’émission des notifications PHP et JavaScript

**Statut :** Prêt<br>
**Priorité :** Moyenne — cohérence des interfaces

**Dépendance :** [0001 — Afficher les messages en texte par défaut](0001-afficher-messages-texte-par-defaut.md).

## Objectif

Introduire une façade PHP pour l’émission des notifications et conserver
`FlashManager` comme adaptateur JavaScript. Les deux voies appliquent un
contrat commun qui porte le type, le message, la durée et la persistance.

## Critères d’acceptation

1. Les notifications émises par PHP et JavaScript utilisent le même contrat
   documenté pour le type, le message, la durée et la persistance.
2. La façade PHP délègue le rendu et le cycle de vie au mécanisme Flash
   existant ; `FlashManager` adapte le contrat commun côté JavaScript.
3. Les notifications persistantes et non persistantes suivent les règles
   convenues pour la navigation et le rechargement ; leur durée restante est
   respectée lorsqu’elles sont restaurées.
4. Les appels JavaScript existants et les usages Flash côté PHP sont migrés ou
   restent compatibles selon les décisions de migration documentées.
5. Les types, l’accessibilité, l’empilement et la fermeture restent
   cohérents dans les deux voies.
6. Toute évolution architecturale ou du contrat public est proposée dans un
   nouvel ADR avant sa mise en œuvre.

## Vérifications

- Couvrir le contrat commun, la façade PHP, l’adaptateur JavaScript et la
  persistance avec des tests adaptés à chaque couche.
- Vérifier les usages existants et documenter toute adaptation nécessaire.

## Références

- [ADR 0061 — Gestion unifiée des notifications Flash Web](../../adr/0061-gestion-unifiee-notifications-flash.md)
- [ADR 0027 — Gestion des messages Flash dynamiques](../../adr/0027-gestion-messages-flash-dynamiques.md)
- [Documentation des contrôleurs](../../../src/Controller/README.md)
- [Documentation du gestionnaire JavaScript](../../../webroot/js/core/README.md)
