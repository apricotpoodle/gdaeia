# Module API REST (`src/Controller/Api`)

Ce répertoire regroupe les contrôleurs d'API exposant les ressources au format JSON.

## Erreurs de validation

Les mutations refusées avec des erreurs d'entité appellent `AppController::validationErrorResponse()`.
La réponse HTTP 422 contient `{success: false, message, errors}` : `message` décrit le premier
champ et chaque entrée de `errors` contient son chemin technique complet, son libellé français
et son motif. Le service `ValidationErrorPresenter` partage ces libellés avec les formulaires Web.
Une sauvegarde échouée sans erreur ORM reçoit une réponse technique HTTP 500 ; les erreurs de
requête, de droit et de règle métier gardent leurs réponses propres.

## Contrôleurs disponibles

* **`UsersController`** : Exposition paginée des utilisateurs pour Tabulator, création, schéma de champs et permutation groupée des noms.
* **`MenusController`** : Distribution de l'arborescence des menus filtrée par rôles.
* **`FieldAuthorizationsController`** : Gestion CRUD de la matrice de sécurité des champs et zones (`[role_id, resource, target_type, target, access_level]`). L’administration est réservée aux super-administrateurs ; les niveaux acceptés sont `EDIT`, `VIEW` et `NONE`. `get-form-schema.json` expose les ressources et cibles actives pour les formulaires recherchables.
* **`ValidationsequencesController`** : Administration réservée aux Super Admins des séquences par département.
* **`WorkflowSettingsController`** : Paramétrage global du workflow via `/default-due-hours.json` et `/comment-requirements.json`, ainsi que catalogue paginé des commentaires prédéfinis. Les modèles servent à préremplir le champ de vote ; seul le texte final est conservé dans `validations.obs`.
* **ApplicationformsController** : L'endpoint POST `/applicationforms/{id}/validation/reset.json` réutilise l'action existante de remise à zéro et sa Policy. Il est disponible aux administrateurs habilités tant que la dernière séquence de l'instantané du cycle n'a pas été ouverte ; la dernière séquence d'un circuit court est déterminée par les étapes copiées au lancement. Une fois cette séquence ouverte, y compris dès le lancement d'un cycle à séquence unique, l'action est refusée. Une course avec un vote est sérialisée sur l'exécution du workflow et revérifiée dans la transaction. La remise à zéro supprime l'exécution, ses étapes, ses votes et leurs commentaires ; la DAE et ses validations historiques étrangères au cycle restent conservées. Le cycle effacé ne conserve pas de piste d'audit applicative ; l'action de lancement existante permet de relancer la DAE. L'endpoint POST `/applicationforms/{id}/validation/remind.json` relance uniquement les validateurs éligibles aux étapes bloquées du cycle. Les deux mutations appliquent leur Policy côté serveur. Les endpoints GET `/applicationforms/assistants-for-department.json?department_id=…` et `/applicationforms/managers-for-department.json?department_id=…` retournent les options ou responsables d'un département visible pour un opérateur autorisé à créer une DAE. L'endpoint GET `/applicationforms/getCgrConfig/{departmentId}.json` retourne la configuration CGR d'un département visible pour un opérateur autorisé à créer une DAE. Un identifiant invalide renvoie HTTP 422 ; un département absent ou hors périmètre renvoie HTTP 404.
* **Compteur des validations** : `GET /api/applicationforms/pending-validation-count.json` renvoie le nombre de DAE votables par l'identité courante. Le filtre `?pending_validation=1` de `GET /api/applicationforms.json` applique le même finder `actionableTo()` après `visibleTo()` ; les étapes parallèles ne comptent qu'une DAE, les cycles terminés et les demandes archivées sont exclus, et la suppléance respecte les permissions `applicationforms.vote` et `applicationforms.override_validation`.
* **Archivage des DAE** : POST `/applicationforms/{id}/archive.json` et `/applicationforms/archive-bulk.json` archivent une ou plusieurs demandes ; POST `/applicationforms/{id}/restore.json` et `/applicationforms/restore-bulk.json` les restaure. Chaque ligne doit passer sa Policy, et une sélection groupée est atomique. Seuls un superuser ou un ADMIN avec `applicationforms.archive:unscoped` et le droit habituel de lecture sur chaque DAE peuvent effectuer ces transitions. Les DAE de tout type sont admissibles lorsqu'aucun cycle n'est `en_attente`. Les mutations revérifient l'état dans une transaction ; le démarrage d'un cycle verrouille la même DAE et refuse une demande archivée. `GET /api/applicationforms.json` masque les archives par défaut ; `?include_archived=1` recherche parmi toutes les demandes autorisées et `?archived_only=1` alimente la page `/applicationforms/archives`. L'archivage ne modifie que l'horodatage `archived`, ne purge rien et laisse la duplication produire une nouvelle demande non archivée. La suppression manuelle reste distincte et conserve sa Policy existante.
* **`DepartmentsController`** : Arbre lazy des départements, fiche, CRUD, calcul d'impact et désactivation logique. Sans filtre, seules les racines sont chargées et les descendants le sont à la demande ; avec filtre, l'arbre complet des branches correspondantes est renvoyé et déployé, avec conservation des ancêtres nécessaires et exclusion des branches sans correspondance. La désactivation accepte un plan de nettoyage explicite réservé au super-administrateur, retourne les opérations effectuées et le bilan des courriels. Les codes CGR sont gérés par des routes imbriquées ; les mutations sont autorisées par `DepartmentPolicy` et `CgrCodePolicy`. La fiche expose aussi les grilles distantes disponibles/associées des responsables et des CGR, avec association ou dissociation immédiate.

Dans `GET /api/field-authorizations.json`, le filtre Tabulator `like` sur
`target` recherche à la fois la clé technique et le libellé affiché de la cible.
Les libellés des champs viennent de `field_definitions` et ceux des sections
de `authorization_targets`. La recherche s’applique avant le calcul des pages.

`POST /api/users/swap-names.json` est réservé aux superadministrateurs et
attend un jeton CSRF ainsi qu’un corps JSON tel que `{"user_ids":[1,2]}`.
La liste doit contenir au moins un identifiant entier positif et ses valeurs
doivent être distinctes. Un compte désactivé reste admissible. Un identifiant
invalide ou absent renvoie HTTP 422 avec une erreur sur `user_ids`.
La transaction permute le prénom et le nom de chaque compte, retire les
espaces extérieurs et normalise la casse à chaque espace, tiret ou apostrophe.
Les valeurs vides et nulles sont conservées lors de la permutation. Un échec
de sauvegarde annule tout le lot. La réponse de succès contient `success`,
`message` et `users_count`.

Pour les départements, les payloads utilisent `manager_ids` et `cgr_code_ids`.
Le catalogue CGR reste global ; ses associations départementales sont gérées
par les routes imbriquées (`available`, `associated`, `add` et `remove`) et les
mutations passent par `DepartmentManagementService`, après contrôle des
Policies et du périmètre visible des éléments. Les rôles ADMIN peuvent gérer
les affectations de responsables et de CGR actifs dans les départements
couverts par `departments.manage` sur le périmètre `assigned`. Les responsables
cibles doivent aussi être gérables par l’opérateur. Les assistantes restent
affectées aux départements via les routes de `/users/bulk-departments`, avec
contrôle des associations utilisateur-département avant chaque mutation. Ces
opérations ne créent ni ne modifient des comptes, des rôles, des départements
ou des entrées du catalogue CGR.

Le sélecteur des assistantes retourne les identifiants et les noms des
Demandeuses actives directement rattachées au service de saisie. Son accès
requiert le droit de modifier le champ `assistant_id` ainsi que le droit de
créer une DAE ou d’éditer le brouillon indiqué par `applicationform_id`.
Le changement d’affectation est réservé au brouillon. La lecture et la
modification comme assistante utilisent respectivement
`applicationforms.read_as_assistant` et `applicationforms.update_as_assistant`,
au périmètre `unscoped`.

Le champ historique `applicationforms.manager_id` reste en base pour conserver
les anciennes valeurs, mais l’ORM et les notifications ne le consultent ni ne
l’acceptent en mutation. Les responsables notifiés sont déterminés par
`department_managers`.

Les mutations de champs reçues par les contrôleurs API passent par
`AppController::authorizedRequestData()` avant `patchEntity()`. La matrice
`field_authorizations` est donc appliquée côté serveur en complément des
Policies et des options `accessibleFields` CakePHP.

Pour les sept références communes, les rôles et les départements, les
réponses exposent `base`. Seul le superadministrateur peut soumettre ce champ
à la création ou à l'édition ; les autres requêtes sont filtrées côté serveur.
Si une ligne est ou devient socle, seule une bascule isolée de `base` est
acceptée. La suppression d'une ligne persistée socle est refusée. Un
basculement de département accompagné de champs ou d'associations est
rejeté avant persistance. Les refus de validation utilisent HTTP 422 et
`{success, message, errors}`. Voir l'[ADR 0075 proposé](../../../docs/adr/0075-protection-references-socles.md).
L'édition d'un département socle est réservée au superadministrateur ; la
gestion des associations utilise ses routes imbriquées et la Policy de
périmètre prévue pour ces mutations séparées.

## Liens ADR
* [ADR 0045 : Administration CRUD de la sécurité des champs](../../docs/adr/0045-gestion-crud-field-authorizations.md)
* [ADR 0046 : Standardisation du CRUD hybride (FieldAuthorizations)](../../docs/adr/0046-standardisation-crud-field-authorizations.md)
* [ADR 0058 : Séparation du paramétrage global du workflow](../../docs/adr/0058-separation-parametrage-global-workflow.md)
* [ADR 0064 : Administration de l'arbre des départements](../../docs/adr/0064-administration-arbre-departements.md)
* [ADR 0065 : ACL automatique des mutations Web et API](../../docs/adr/0065-acl-automatique-des-mutations-web-api.md)

## Catalogue des permissions par rôle

`GET /api/permissions.json` est soumis à `PermissionPolicy::canIndex()` et
retourne `{success: true, data}`. `data` contient le catalogue complet avec les
champs historiques (`id`, `resource`, `action`, `code`, `label`,
`permission_scopes`). `permission_scopes` contient les périmètres admissibles
pour chaque permission.

- `role_permissions` contient les attributions pour le rôle sélectionné par
  `?role_id=<id>`. La liste est vide si le rôle n’a aucune attribution pour
  cette permission ou si `role_id` est omis.
- `menus` contient toutes les options liées à la permission via
  `menus.required_permission_id`, chacune avec `id`, `name` et `url`. La liste
  est vide en l’absence de lien. Les attributions historiques de `role_menus`
  n’interviennent pas dans cette liste.

Un `role_id` fourni doit être un entier positif qui désigne un rôle existant.
Une valeur invalide retourne HTTP 422 et `{success: false, message, errors}`.

La présence de `page` ou `size` active le mode Tabulator et ajoute `last_page`
à la réponse. `/permissions` charge les résultats par défilement continu,
par lots de 20, sans navigateur de pages visible ; `size` est limité à 100.
`sorters` accepte `code`, `label` et `role_permissions`. Le tri des attributions
compare la liste complète de périmètres dans l’ordre alphabétique, puis
l’identifiant de permission pour départager. `filters` accepte `code`, `label`,
`permission_scopes`, `role_permissions` et `menus`, avec les opérateurs `=` et
`like`. Un filtre de relation retient une permission dès qu’un périmètre ou une
URL correspond, puis renvoie toutes ses relations. Le filtre
`role_permissions` s’applique aux attributions du seul `role_id` sélectionné ;
un filtre `self` garde ainsi une permission qui a aussi `assigned`. Les filtres
et les tris distants s’appliquent avant la pagination. Quand aucun `page` ni
`size` n’est fourni, la réponse historique s’applique.

`PUT /api/permissions/roles/{roleId}/permissions/{permissionId}/scopes.json`
remplace en une seule opération la liste complète des périmètres d’une
permission pour un rôle. Le corps est `{scope_types: string[]}`. Les doublons
sont dédupliqués ; une liste vide révoque l’attribution. Le serveur vérifie la
Policy `menus.manage`, l’existence du rôle et de la permission, puis
l’admissibilité de chaque périmètre avant d’écrire dans une transaction. Une
entrée invalide retourne HTTP 422 avec `{success: false, message, errors}` sans
écriture partielle. La réussite retourne `data: [{scope_type: ...}]` avec les
attributions à jour.

`PUT /api/permissions/roles/{targetRoleId}/scopes/copy-from/{sourceRoleId}.json`
copie les périmètres de toutes les permissions attribuées au rôle modèle
(`sourceRoleId`) vers le rôle cible (`targetRoleId`). La Policy vérifie le
droit `menus.manage` côté serveur. La transaction remplace la totalité des
attributions du rôle cible par celles du modèle. Un rôle modèle sans
attribution efface donc tous les périmètres du rôle cible. Un rôle inexistant
ou identique, ou un modèle contenant un périmètre non admissible, retourne
HTTP 422 sans écriture. Un échec technique de la mutation retourne HTTP 500
avec un message français et restaure les attributions précédentes.

## Administration des circuits locaux

`ValidationCircuitRulesController` expose les règles paginées, leurs diagnostics
`configuration_issues`, l'arbre autorisé, les référentiels actifs et l'aperçu.
Les ajouts groupés, éditions et retraits passent par le service métier et les
Policies serveur. Les habilitations rôle–département sont réservées aux
super-administrateurs ; seule l'identité effective est évaluée sous usurpation.
Les champs de tri/filtre sont limités aux colonnes SQL connues. Les diagnostics
sont calculés sur la page retournée et ne sont ni triables ni filtrables.
Une configuration invalide renvoie HTTP 422 avec `{success,message,errors}`.

Voir le [guide opérateur](../../../docs/validation-circuit-rules.md).
