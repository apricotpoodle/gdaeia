# Module Modèles et Tables (`src/Model/Table`)

Ce répertoire contient la couche d'accès aux données (ORM CakePHP).

## Références socles

Les sept nomenclatures communes (`Budgetfeatures`, `Contracttypes`,
`Hiringreasons`, `Periods`, `Professionalcategories`, `Worktimes` et
`Yesnos`) héritent de `ReferenceTable`, qui attache
`ProtectBaseRecordsBehavior`. `DepartmentsTable` et `RolesTable`
attachent ce Behavior explicitement et conservent leurs règles spécialisées.
`AppTable` n'active aucune protection à partir des noms de colonnes.

Le Behavior ne connaît pas l'opérateur. Il permet les valeurs initiales d'une
création socle, interdit de changer `id` sur toute ligne et n'accepte qu'un
changement isolé de `base` si la ligne est ou devient socle. Le `code`
d'une telle ligne ne change pas. Une ligne persistée `base = true` ne peut
être supprimée physiquement ou logiquement, même si son entité porte un
basculement non sauvegardé. Les lignes locales conservent leur CRUD.

Les Policies et `FieldAuthorizationService` réservent l'accès HTTP à
`base` au superadministrateur. Les changements d'associations d'un
département ne peuvent accompagner un basculement de `base`. Les opérations
`updateAll`, `deleteAll` et le SQL direct ne déclenchent pas les callbacks
ORM : ce contrat ne les intercepte pas. Voir l'[ADR 0075 proposé](../../../docs/adr/0075-protection-references-socles.md).

## Filtres et Recherches
* **`ApplicationformsTable`** : Intègre le Behavior `FriendsOfCake/Search` avec un filtre callback configuré en `MATCH() AGAINST() IN BOOLEAN MODE` sur l'index FULLTEXT multi-colonnes (`jobtitle`, `applicantname`, `qualification`, `reasonforreplacement`). Son finder `actionableTo()` filtre les DAE sur les étapes de validation accessibles à l'identité courante et complète `visibleTo()` sans élargir le périmètre de lecture.
* **`UsersTable`** : Le finder `assistantsForDepartment()` sélectionne les comptes Demandeur actifs associés explicitement au département demandé. Ce finder s’applique au sélecteur, à la sauvegarde et aux droits liés à l’affectation. `DepartmentsTable::findForApplicationform()` contrôle les services de saisie de l’opératrice. Le service sélectionné doit être actif, y compris pour un superadministrateur. `ApplicationformsTable::findVisibleTo()` inclut ses DAE désignées si elle possède `applicationforms.read_as_assistant` et reste éligible.
* **`WorkflowSettingsTable`** et **`ValidationCommentTemplatesTable`** : Portent respectivement les paramètres globaux du workflow, dont l'obligation de commenter par décision, et le catalogue administrable des commentaires prédéfinis. Le modèle sélectionné préremplit le champ libre ; seul le texte final du vote est conservé dans `validations.obs`.
* **`DepartmentsTable`** : Fournit le finder `activeChildren()` utilisé par
  l'arbre d'administration, porte les validations, unicités et règles
  d'intégrité du référentiel des départements, et expose les associations
  multiples `Managers` et `CgrCodes`.
* **`DepartmentManagersTable`** et **`DepartmentCgrCodesTable`** : Portent
  les clés composites et les règles d'existence des tables de liaison ; les
  associations ne suppriment jamais les utilisateurs ou codes référencés.
* **`CgrCodesTable`** : Gère le catalogue CGR global, unique sur `type` et
  `code`, associé aux départements par `department_cgr_codes`.

## Erreurs de validation

Les Tables restent la source des règles de validation et d'intégrité. Leurs messages métier, notamment les refus de doublons pour les autorisations de champs, les associations rôle-menu, les séquences de validation et les départements d'un utilisateur, sont rédigés en français. `ValidationErrorPresenter` présente ces erreurs sans les définir à la place des Tables.

`ApplicationformsTable` applique les arbitrages V3 sur les jours travaillés :
le zéro est permis seulement si les dates ne couvrent aucun jour de semaine,
et le calcul ne retire pas les jours fériés. €/heure reste valide uniquement
pour une rémunération historique inchangée; sa modification doit utiliser une
unité prise en charge.

## Copie des périmètres d’un rôle

La copie reprend les couples `(permission_id, scope_type)` attribués au rôle
modèle dans `role_permissions`. La suppression des attributions du rôle cible
et l’insertion des couples du modèle forment une seule transaction. Si le
modèle est vide, la transaction retire toutes les attributions du rôle cible.
Le modèle doit exister et chaque couple doit rester admissible dans
`permission_scopes`. En cas d'échec, le rôle cible conserve ses attributions
précédentes.

## ADRs Associés
* [ADR 0044 : Recherche FULLTEXT MySQL via Callback avec Search](../../docs/adr/0044-filtre-recherche-fulltext-search-plugin.md)
* [ADR 0052 : Présentation unifiée des erreurs de validation Web et API](../../docs/adr/0052-presentation-unifiee-erreurs-validation-web-api.md)

## Habilitations locales et conservation des cycles

`Departments::findCircuitManageableTo()` exige pour un non-super-administrateur
un rôle actif habilité dans `validation_circuit_managers` et un rattachement
explicite dans `user_departments`. Aucun descendant ni privilège Admin implicite
n'est déduit. `ValidationCircuitRules::findVisibleTo()` réutilise ce périmètre.
Les désignations et les règles possèdent leurs contraintes d'unicité et de
références ; la validité opérationnelle est contrôlée par le service partagé.

`Applicationforms::isCircuitLocked()` et le contrôle `beforeSave` interdisent
un changement de département ou de contrat dès qu'un cycle existe, quel que
soit son état. Seule sa remise à zéro autorisée lève ce verrou.
La Policy n'autorise cette remise à zéro qu'avant l'ouverture de la dernière
séquence de l'instantané, y compris pour les circuits courts. La mutation
verrouille l'exécution comme le vote, revérifie la limite, puis supprime les
étapes et votes du cycle dans la transaction. Les validations étrangères au
cycle et les données de la DAE restent intactes.
