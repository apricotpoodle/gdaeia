# 0012 — Archiver, restaurer et rechercher des DAE

**Statut :** Bloqué<br>
**Priorité :** Moyenne — accès aux archives

**Dépendance fonctionnelle :** ticket [0034](../0034-finaliser-archivage-et-acces-archives.md).<br>
**Bloqueur :** réponse à Q-0030-03 sur l’éligibilité et la conservation.

## Objectif

Vérifier l’archivage, la restauration et la recherche de DAE selon les
comportements déjà définis.

## Critères d’acceptation

1. Une DAE admissible peut être archivée puis restaurée par un compte
   autorisé.
2. Une DAE archivée peut être retrouvée par la recherche dans le périmètre
   de lecture autorisé.
3. Les tests respectent l’exclusion des cycles actifs et le caractère
   réversible de l’archivage définis au ticket 0034.
4. Le scénario ne fixe aucun délai d’éligibilité ou de conservation restant
   en attente de Q-0030-03.

## Vérification

Exécuter le scénario dans Chromium avec `make test.e2e` après clarification
des règles encore ouvertes.

## Référence

- [Question Q-0030-03](../../meetings/questions-ouvertes.md)
