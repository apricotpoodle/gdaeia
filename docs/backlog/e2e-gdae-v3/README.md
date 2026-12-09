# Sous-workflow E2E GDAE V3

Le manifeste `manifest.json` ordonne les quinze scénarios et synchronise leur
statut. Avant chaque intervention, exécuter `bin/cake backlog next
e2e-gdae-v3`, puis consulter la fiche indiquée.

La commande existante reste en lecture seule. `dependsOn` exprime les
dépendances entre scénarios de ce sous-workflow ;
`functionalDependencies` consigne les chemins des tickets fonctionnels
préalables sans modifier le comportement de la commande. Les blocages externes sont
documentés dans les fiches et dans le champ `blockedBy` du manifeste. La
commande peut afficher un ticket `Bloqué` lorsque ses dépendances internes
sont satisfaites ; son statut dans la fiche détermine s’il peut démarrer.

Les scénarios utilisent `make test.e2e`, la pile Docker isolée et les données
synthétiques réservées à cet environnement. Aucune base de production ne
doit être copiée. Les circuits, rôles et rattachements doivent reproduire les
informations exactes fournies par DAETF ; les scénarios de circuit restent
`Bloqué` tant que ces données ne sont pas disponibles.

Q-0030-03 reste ouverte sur les règles de conservation et d’éligibilité à
l’archivage ; Q-0030-07 reste ouverte sur les autres champs PDF. Les fiches
correspondantes couvrent uniquement les éléments déjà définis et n’anticipent
pas ces réponses.

Après chaque scénario, synchroniser le statut dans sa fiche et dans le
manifeste, puis relancer `bin/cake backlog next e2e-gdae-v3`. Les rapports,
vidéos et traces sont générés par Playwright et restent dans les répertoires
ignorés `playwright-report/` et `test-results/`.

## Scénarios dans l’ordre du manifeste

1. [Créer et reprendre une DAE](0001-creer-et-reprendre-une-dae.md)
2. [Vérifier dates, jours, rémunération et avertissements](0002-verifier-dates-jours-remuneration-avertissements.md)
3. [Dupliquer selon les réglages de réinitialisation](0003-dupliquer-selon-reglages-reinitialisation.md)
4. [Achever un circuit standard](0004-terminer-circuit-validation-standard.md)
5. [Refuser une DAE et vérifier son état](0005-refuser-une-dae-et-verifier-son-etat.md)
6. [Vérifier les circuits courts Facture et Pige](0006-verifier-circuits-courts-facture-pige.md)
7. [Vérifier les votes parallèles](0007-verifier-votes-paralleles.md)
8. [Vérifier les droits par rôle et service](0008-verifier-droits-par-role-et-service.md)
9. [Administrer les rattachements locaux](0009-administrer-rattachements-locaux.md)
10. [Outrepasser une étape échue](0010-outrepasser-une-etape-echue.md)
11. [Réinitialiser et relancer un cycle](0011-reinitialiser-et-relancer-un-cycle.md)
12. [Archiver, restaurer et rechercher des DAE](0012-archiver-restaurer-rechercher-dae.md)
13. [Vérifier les notifications dans Mailpit](0013-verifier-notifications-mailpit.md)
14. [Exporter un PDF selon les droits](0014-exporter-pdf-selon-droits.md)
15. [Vérifier clavier et disposition Chromium](0015-verifier-clavier-et-disposition.md)

## Références

- [Ticket parent 0049](../0049-organiser-scenarios-e2e-gdae-v3.md)
- [Ticket 0044 — Socle Playwright](../0044-mettre-en-place-tests-e2e-parcours-critiques.md)
- [README applicatif — Tests end-to-end](../../../README.md)
- [Questions métier ouvertes](../../meetings/questions-ouvertes.md)
