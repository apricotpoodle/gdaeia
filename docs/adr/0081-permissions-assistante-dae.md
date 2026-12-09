# ADR 0081 : Permissions liées à l'assistante de DAE

**Date :** 09 décembre 2026

**Statut :** Proposé

**Dépendances :** [ADR 0042](./0042-acl-granulaire-niveau-champ-formulaire.md), [ADR 0050](./0050-semantique-perimetres-hierarchiques-utilisateur.md), [ADR 0069](./0069-habilitations-par-roles-et-perimetres.md)

## Contexte

Une Demandeuse peut préparer une DAE pour une collègue d'un autre service,
si cette collègue est éligible dans le service concerné. La relation est
enregistrée par `applicationforms.assistant_id`. Elle donne à l'assistante
désignée un accès à cette DAE, sans modifier le rôle, les départements
associés ni les périmètres génériques de l'opératrice.

Les périmètres `self` et `assigned` de l'ADR 0069 décrivent respectivement
les DAE créées par l'opératrice et celles de ses départements directement
associés. Ils ne peuvent pas exprimer seuls l'accès à une DAE désignée à une
autre personne.

## Décision proposée

1. Ajouter les permissions `applicationforms.read_as_assistant` et
   `applicationforms.update_as_assistant`, attribuées au rôle Demandeur avec
   le périmètre `unscoped`. Ce périmètre indique qu'une condition métier
   dédiée s'applique ; il ne retire aucun contrôle d'accès.
2. Accorder ces capacités uniquement à l'assistante dont l'identifiant
   correspond à `assistant_id`, si son compte est actif, qu'elle a le rôle
   Demandeur et qu'elle est directement associée au service de la DAE.
   La désignation et sa validation utilisent la même liste d'éligibilité.
3. Autoriser l'assistante désignée à lire la DAE et à modifier son brouillon
   tant qu'aucun cycle de validation n'a été lancé. L'ACL des champs continue
   de limiter les champs modifiables.
4. Autoriser la créatrice et les éditrices autorisées du brouillon à transférer
   la désignation vers une autre Demandeuse éligible. La mise à jour de
   `assistant_id` retire aussitôt l'accès de l'ancienne assistante et ouvre
   l'accès à la nouvelle, sous réserve de ses droits et de son éligibilité.
5. Révoquer l'accès lié à l'assistante dès que son compte est désactivé ou
   qu'elle n'est plus directement associée au service de la DAE. La Policy
   vérifie l'éligibilité courante ; aucune autorisation obsolète n'est
   conservée après un changement d'affectation.
6. Exiger, pour les opératrices ordinaires, une association directe au service
   choisi lors de la création ou de la modification. Conformément à l'ADR
   0069, le super-administrateur conserve le contournement des périmètres
   organisationnels pour un service actif. Un service inactif reste interdit.
7. Garder inchangé le sens des permissions génériques `applicationforms.read`
   et `applicationforms.update` ainsi que de leurs périmètres `self`,
   `assigned` et `all`. L'accès lié à `assistant_id` ne crée aucune attribution
   générique et ne rend pas les DAE désignées visibles dans ces périmètres.

Le rôle Demandeur peut modifier le champ `assistant_id` dans son ACL de
champs. La validation serveur reste obligatoire dans les formulaires Web et
l'API : la valeur doit désigner une Demandeuse active, directement associée
au service choisi. L'ajout d'une assistante provenant d'un autre service
nécessite qu'une opératrice autorisée l'associe explicitement au service
concerné.

## Justification

Une permission dédiée décrit la relation de désignation sans détourner les
périmètres génériques. La Policy peut vérifier ensemble le droit attribué,
l'identité désignée, l'état courant du compte, son rôle, son association
directe et l'état du workflow.

La validation répétée au moment de l'accès rend le transfert, la désactivation
et la perte d'association immédiatement effectifs. La règle reste cohérente
pour les pages Web, l'API, les finders et les écritures.

## Conséquences

### Positives

* Une Demandeuse autorisée peut désigner une collègue éligible à la création
  ou transférer l'affectation pendant le brouillon.
* L'assistante dispose uniquement de l'accès à la DAE qui lui est désignée,
  et l'accès cesse lorsque la désignation ou l'éligibilité disparaît.
* Les capacités génériques et leurs périmètres existants gardent leur sens.
* Le super-administrateur conserve le contournement organisationnel déjà
  prévu par l'ADR 0069, tout en restant limité aux services actifs.

### Négatives

* Les Policies et les finders doivent appliquer la même règle d'éligibilité
  courante afin que listes, fiches et mutations restent cohérentes.
* Une modification de rôle, d'état du compte ou d'association au service
  affecte immédiatement l'accès de l'assistante ; l'opératrice doit choisir
  une autre collègue éligible pour maintenir l'accès délégué.
