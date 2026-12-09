# 0049 — Organiser les scénarios E2E GDAE V3

**Statut :** À planifier

**Priorité :** Moyenne — recette des parcours utilisateur

## Nature du ticket

Ce ticket parent organise les parcours Playwright GDAE V3 dans le
sous-workflow [e2e-gdae-v3/](e2e-gdae-v3/README.md). Il suit le socle livré
par le [ticket 0044](0044-mettre-en-place-tests-e2e-parcours-critiques.md) ;
la commande CLI existante reste inchangée.

## Objectif

Décrire quinze scénarios navigateur, leurs dépendances fonctionnelles et leur
ordre de suivi. Les exécutions utiliseront exclusivement la pile E2E isolée
et des données synthétiques ; aucune base de production ne sera copiée.

Les données de circuits, rôles et rattachements reproduiront les règles
exactes communiquées par DAETF. Les scénarios de circuit restent bloqués tant
que ces informations ne sont pas disponibles. Les questions métier encore
ouvertes Q-0030-03 et Q-0030-07 continuent de borner respectivement
l’archivage et les champs du PDF.

## Travail à réaliser

- [ ] Maintenir le manifeste comme source de vérité de l’ordre, des
  dépendances entre scénarios et de leur statut.
- [ ] Préparer ou compléter les données synthétiques E2E à partir des
  informations fournies par DAETF, sans copier la base de production.
- [ ] Réaliser les quinze parcours décrits dans le sous-workflow ; garder
  bloqués les scénarios qui attendent une décision métier ou les données de
  circuit exactes.
- [ ] Après chaque scénario, synchroniser son statut dans sa fiche et dans
  le manifeste, puis exécuter `bin/cake backlog next e2e-gdae-v3`.
- [ ] Conserver les vidéos, traces et rapports produits par la configuration
  Playwright existante dans les répertoires ignorés par Git.

## Critères d’acceptation

1. Le sous-workflow référence les quinze scénarios et leurs dépendances
   fonctionnelles pertinentes.
2. Les données de recette sont synthétiques et n’incluent aucune copie de
   données de production.
3. Les scénarios de circuit restent bloqués jusqu’à disponibilité des
   séquences, rôles et rattachements exacts fournis par DAETF.
4. Les champs PDF dépendant de Q-0030-07 et les règles d’archivage dépendant
   de Q-0030-03 ne sont pas figés dans les scénarios.
5. Chaque statut est synchronisé entre la fiche et le manifeste ; la
   commande existante indique le prochain scénario sans modifier de fichier.
6. Les artefacts Playwright sont produits par sa configuration existante et
   restent ignorés par Git.

## Vérifications

- Vérifier les liens, chemins et dépendances des fiches.
- Valider la syntaxe JSON du manifeste.
- Exécuter `bin/cake backlog next e2e-gdae-v3` avant puis après la clôture
  d’un ticket.
- Exécuter les tests Playwright depuis la pile isolée avec `make test.e2e`
  lors de l’implémentation des scénarios, après disponibilité de
  `.env.e2e.local` et des données requises.

## Références

- [Ticket 0044 — Socle de tests E2E](0044-mettre-en-place-tests-e2e-parcours-critiques.md)
- [Sous-workflow E2E GDAE V3](e2e-gdae-v3/README.md)
- [ADR 0082 — Socle Playwright](../adr/0082-socle-tests-end-to-end-playwright.md)
- [Questions métier ouvertes](../meetings/questions-ouvertes.md)
