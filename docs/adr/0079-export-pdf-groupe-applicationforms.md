# ADR 0079 : Export PDF groupé des Applicationforms

**Date :** 02 décembre 2026

**Statut :** Proposé

**Dépendances :** [ADR 0042](./0042-acl-granulaire-niveau-champ-formulaire.md), [ADR 0047](./0047-normalisation-vues-identity-assets-js.md), [ADR 0054](./0054-commandes-ui-autorisees-par-domaine.md), [ADR 0062](./0062-export-pdf-applicationform.md)

## Contexte

L'ADR 0062 définit la génération d'un PDF sécurisé pour une seule DAE. Les
opérateurs doivent aussi pouvoir préparer un document imprimable à partir de
plusieurs demandes cochées dans les listes courantes et archivées. Le document
groupé doit conserver les filtres de champs et les règles de workflow du PDF
individuel, sans introduire une seconde politique d'autorisation.

## Décision proposée

1. Ajouter dans les deux listes une commande du domaine `Applicationforms`,
   rendue via `ActionHelper` et protégée par le droit d'accès à la liste.
   L'interface n'exporte que les lignes explicitement cochées et conserve leur
   ordre affiché ; elle n'exporte pas tous les résultats d'une recherche.
2. Limiter le lot à 50 DAE. L'interface signale les sélections vides ou trop
   grandes avant l'appel. Le serveur valide indépendamment les paramètres :
   une requête ou un identifiant mal formé retourne HTTP 400 ; une sélection
   vide, répétée ou supérieure à 50 retourne HTTP 422.
3. Exposer `GET /applicationforms/viewpdf-bulk?ids[]=…`. Charger et autoriser
   chaque DAE avec `ApplicationformPolicy::canViewpdf()` avant de produire le
   document. Une DAE absente retourne HTTP 404 ; une DAE interdite retourne
   HTTP 403 et refuse le lot entier, sans PDF partiel.
4. Produire chaque document avec `ApplicationformPdfService::generate()` puis
   fusionner ses pages dans l'ordre demandé avec les capacités mPDF/FPDI déjà
   installées. La réponse réussie est un PDF unique de type
   `application/pdf`, affiché inline dans un nouvel onglet sous le nom
   `dae-selectionnee.pdf`. Ce nom commun évite une longue liste de numéros dans
   le nom de fichier lorsque le lot contient jusqu'à 50 DAE.
5. Les erreurs de la route affichent une page française dans le nouvel onglet.
   Dans la liste, les erreurs détectées avant l'appel restent affichées dans
   l'interface et n'ouvrent pas d'onglet.
6. Ajouter les tests de sélection, de route, de fusion, de droits et de limite.
   Aucune migration, dépendance ou évolution de schéma n'est nécessaire.

## Justification

La commande de domaine et `ActionHelper` suivent les règles de l'ADR 0054. La
réutilisation du générateur existant conserve les autorisations de champs et
les restrictions du workflow de l'ADR 0062. L'autorisation de toutes les DAE
avant la génération évite qu'un lot mixte produise un document partiel.

Une limite de 50 borne le coût de génération et la taille de l'URL. Les statuts
400 et 422 distinguent une requête mal formée d'une sélection reçue mais
refusée par les règles du lot. Les messages restent compréhensibles dans
l'interface et lors d'un appel direct à la route.

## Conséquences

### Positives

* Les opérateurs peuvent imprimer plusieurs DAE dans un seul document tout en
  conservant l'ordre affiché.
* Chaque PDF fusionné respecte les filtres et autorisations existants.
* Les lots dépassant la limite ou contenant une demande interdite ne produisent
  jamais un PDF partiel.
* La fonctionnalité réutilise les dépendances présentes et ne modifie pas la
  base de données.

### Négatives

* La fusion augmente le temps de génération et la mémoire utilisée, d'où la
  limite de 50 demandes.
* Une erreur serveur peut empêcher l'export de toutes les demandes du lot.
