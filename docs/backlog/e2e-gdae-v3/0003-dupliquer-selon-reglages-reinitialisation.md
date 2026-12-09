# 0003 — Dupliquer selon les réglages de réinitialisation

**Statut :** Prêt<br>
**Priorité :** Moyenne — duplication des DAE

**Dépendance fonctionnelle :** ticket [0040](../0040-parametrer-champs-reinitialises-duplication.md).

## Objectif

Créer une véritable copie d’une DAE et contrôler les valeurs reprises ou
réinitialisées selon le réglage courant.

## Critères d’acceptation

1. La duplication crée une nouvelle DAE distincte ; la demande source reste
   inchangée.
2. Les six champs configurables suivent les choix de réinitialisation
   présents dans le réglage E2E.
3. L’identité, les données de workflow et les champs protégés sont toujours
   réinitialisés conformément au ticket 0040.
4. Le scénario utilise une DAE synthétique.

## Vérification

Exécuter le scénario dans Chromium avec `make test.e2e`.
