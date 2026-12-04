# 0046 — Autoriser l’ajout de commentaires sur la ressource parent

**Statut :** À planifier

**Priorité :** Haute — empêcher les écritures et traces forgées hors périmètre

## Contexte

L’API `POST /api/comments/add` saute l’autorisation automatique, puis accepte
les identifiants de ressource et de commentaire parent soumis par le client.
Elle ne vérifie pas que l’utilisateur peut accéder à la ressource visée, ni
que le commentaire parent appartient au même fil. Le type
`WORKFLOW_EDIT_AUDIT`, utilisé pour tracer des modifications de DAE pendant
un cycle, peut également être fourni par le client.

## Objectif

Protéger la création de commentaires par une règle serveur explicite liée à la
ressource parent et réserver les commentaires internes au code qui les
produit.

## Travaux à réaliser

- Définir les ressources qui acceptent les commentaires et la condition
  d’autorisation de leur création.
- Vérifier l’accès et la possibilité de commenter la ressource parent avant
  toute hydratation ou sauvegarde.
- Vérifier qu’un `parent_id` désigne un commentaire du même fil et de la même
  ressource parent.
- Affecter côté serveur l’identité de l’auteur et empêcher le client de
  choisir les types réservés aux traces internes, dont
  `WORKFLOW_EDIT_AUDIT`.
- Faire échouer sans mutation les modèles inconnus, les ressources
  inaccessibles et les associations de parent incohérentes.

## Critères d’acceptation

1. Une requête forgée ne permet pas de commenter une ressource que l’identité
   courante ne peut pas accéder ou commenter.
2. Un commentaire réponse ne peut pas être attaché à un commentaire d’une
   autre ressource ou d’un autre fil.
3. L’auteur enregistré est toujours l’utilisateur authentifié.
4. Un client ordinaire ne peut pas créer une entrée de type
   `WORKFLOW_EDIT_AUDIT` ou un autre type réservé au serveur.
5. Les créations permises restent fonctionnelles ; les tests HTTP couvrent
   les refus hors périmètre, les mauvais parents et les types internes.

## Références

- [ADR 0055 — Workflow de validation des Applicationforms](../adr/0055-workflow-validation-applicationforms.md)
- [ADR 0065 — ACL automatique des mutations Web et API](../adr/0065-acl-automatique-des-mutations-web-api.md)
- [ADR 0069 — Habilitations par rôles et périmètres](../adr/0069-habilitations-par-roles-et-perimetres.md)
- `src/Controller/Api/CommentsController.php`
- `src/Model/Table/CommentsTable.php`
- `src/Controller/Api/ApplicationformsController.php`
