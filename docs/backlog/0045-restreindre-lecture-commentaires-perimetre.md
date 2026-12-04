# 0045 — Restreindre la lecture des commentaires au périmètre du dossier

**Statut :** À planifier

**Priorité :** Haute — empêcher la lecture de commentaires hors périmètre

## Contexte

L’API `GET /api/comments` reçoit le modèle et l’identifiant de l’objet commenté
depuis la requête. Elle appelle `findVisibleTo()`, mais le finder des
commentaires ne vérifie pas si l’utilisateur peut consulter l’objet parent.
Un utilisateur authentifié peut ainsi demander les commentaires d’une DAE en
dehors de son périmètre en fournissant son identifiant.

## Objectif

Appliquer au fil de commentaires le même contrôle d’accès que celui de l’objet
parent, avant de renvoyer les commentaires et les informations de leurs
auteurs.

## Travaux à réaliser

- Définir explicitement les types de ressources parents pris en charge par
  l’API et résoudre chaque type par une liste blanche côté serveur.
- Autoriser la lecture des commentaires seulement après vérification de
  l’accès de l’identité courante à la ressource parent.
- Refuser les modèles inconnus, identifiants invalides et ressources
  inexistantes sans renvoyer de commentaire.
- Garder la séparation entre le filtrage ORM des listes et la décision de la
  Policy, conformément aux ADR 0041 et 0069.

## Critères d’acceptation

1. Un utilisateur ne reçoit les commentaires que d’une ressource qu’il peut
   consulter selon les règles serveur de cette ressource.
2. Un identifiant de DAE hors périmètre ne révèle ni commentaire, ni contenu,
   ni auteur, même si l’identifiant est transmis directement à l’API.
3. Un type de modèle inconnu ou un identifiant invalide échoue de manière
   fermée, sans élargir la requête.
4. Les lectures autorisées continuent de retourner le fil de commentaires et
   ses auteurs.
5. Des tests HTTP couvrent les accès autorisés, refusés et les modèles
   inconnus.

## Références

- [ADR 0041 — Ségrégation des données par finders](../adr/0041-segregation-donnees-model-custom-finders.md)
- [ADR 0069 — Habilitations par rôles et périmètres](../adr/0069-habilitations-par-roles-et-perimetres.md)
- `src/Controller/Api/CommentsController.php`
- `src/Model/Table/CommentsTable.php`
