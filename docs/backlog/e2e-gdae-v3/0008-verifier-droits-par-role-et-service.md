# 0008 — Vérifier les droits par rôle et service

**Statut :** Bloqué<br>
**Priorité :** Moyenne — contrôle d’accès

**Dépendance fonctionnelle :** ticket [0032](../0032-habiliter-administration-locale-par-service.md).
**Bloqueur :** rôles et rattachements exacts à recevoir de DAETF.

## Objectif

Vérifier les droits de consultation et d’action par rôle et par service, y
compris en ouvrant directement une URL hors périmètre.

## Critères d’acceptation

1. Les pages et actions visibles correspondent aux droits du rôle et au
   périmètre du service de test.
2. Un utilisateur hors périmètre ne peut pas consulter la DAE en saisissant
   directement son URL.
3. Une requête directe de lecture ou de mutation hors périmètre est refusée
   par le serveur, même si l’interface ne masque pas le point d’entrée.
4. Les comptes et services utilisés sont synthétiques.

## Vérification

Exécuter les parcours autorisés et refusés dans Chromium avec `make test.e2e`.

## Référence

- [ADR 0069 — Habilitations par rôles et périmètres](../../adr/0069-habilitations-par-roles-et-perimetres.md)
