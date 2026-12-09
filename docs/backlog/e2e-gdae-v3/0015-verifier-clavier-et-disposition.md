# 0015 — Vérifier clavier et disposition Chromium

**Statut :** Prêt<br>
**Priorité :** Moyenne — accessibilité et ergonomie

**Dépendance fonctionnelle :** ticket [0038](../0038-respecter-affichage-sans-defilement.md).

## Objectif

Vérifier dans Chromium le parcours clavier et la disposition des zones de
saisie aux tailles de page définies au ticket 0038.

## Critères d’acceptation

1. À 100 % de zoom, contrôler les zones de page 1440 × 900 et 1366 × 768.
2. Les quatre zones, leurs champs et les actions du formulaire restent
   accessibles au clavier.
3. Le document ne défile pas globalement ; les zones longues conservent leur
   défilement interne.
4. Les avertissements et messages de validation restent atteignables au
   clavier.

## Vérification

Exécuter les contrôles dans Chromium avec `make test.e2e` et conserver les
captures ou traces de diagnostic produites par Playwright.

## Référence

- [Ticket 0038 — Affichage selon les dimensions convenues](../0038-respecter-affichage-sans-defilement.md)
