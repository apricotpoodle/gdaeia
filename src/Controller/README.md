# Module Contrôleurs Web (`src/Controller`)

Ce répertoire contient les contrôleurs d'interface utilisateur (UI).
Conformément à notre architecture (Fat Models, Skinny Controllers), ces classes ont pour **unique responsabilité** de livrer les vues HTML au navigateur et de gérer les redirections de base. La manipulation massive de données est déléguée au module `Api`.

## Architecture Hybride
Certaines actions, comme la suppression (`delete`), sont hybrides : elles détectent si la requête est XHR/AJAX pour renvoyer du JSON (négociation de contenu), ou effectuent une redirection standard avec un message Flash le cas échéant.

## Référentiels métier

Les sept nomenclatures utilisées par les demandes (`Contracttypes`, `Hiringreasons`,
`Professionalcategories`, `Worktimes`, `Periods`, `Budgetfeatures` et `Yesnos`)
partagent `ReferenceController` pour le rendu Web de leurs grilles et formulaires.
Leurs mutations sont exposées par les contrôleurs API correspondants et restent
réservées aux superadministrateurs via `ReferencePolicy`.

Le formulaire de création permet au superadministrateur de créer une ligne
`base` ; celui d'édition permet de basculer ce seul champ. Lorsqu'une ligne
reste socle, ses autres champs sont en lecture seule et sa suppression est
interdite. Les rôles suivent la même règle dans leur formulaire spécialisé.
Le formulaire des départements conserve son contrôle `base` ; sur un
département socle, l'accès à l'édition est réservé au superadministrateur.
Un basculement de `base` ne peut accompagner aucun autre champ ni aucune
association. Voir l'[ADR 0075 proposé](../../docs/adr/0075-protection-references-socles.md).

## Erreurs des formulaires Web

Après un échec de sauvegarde, les contrôleurs Web appellent `AppController::flashValidationErrors()` avec l'entité et sa ressource ORM. Cette méthode utilise `ValidationErrorPresenter` pour produire un message Flash par champ invalide, avec tous ses motifs distincts. Les formulaires liés à l'entité conservent les erreurs CakePHP près des contrôles.

Une sauvegarde échouée sans erreur d'entité reçoit un message générique. Le parcours de demande de réinitialisation du mot de passe garde son message uniforme, qu'une adresse soit connue ou non.

## Export PDF groupé des DAE

La route Web `GET /applicationforms/viewpdf-bulk?ids[]=…` valide la liste
d'identifiants, charge les demandes dans l'ordre fourni et autorise chacune
avec `ApplicationformPolicy::canViewpdf()` avant de produire le document. Une
sélection mal formée retourne HTTP 400 ; une liste vide, répétée ou supérieure
à 50 retourne HTTP 422. Une demande absente retourne 404 et une demande
interdite refuse le lot entier avec 403. Les refus affichent une page d'erreur
française sans PDF partiel. Voir l'[ADR 0079 proposé](../../docs/adr/0079-export-pdf-groupe-applicationforms.md).

## Autorisation des champs

Les mutations des formulaires Web filtrent leurs données avec les helpers
`fieldAuthorizationSchema()` et `authorizedRequestData()` hérités de
`AppController`, avant toute hydratation ORM. La Policy d’action reste
nécessaire ; la matrice `field_authorizations` ajoute le contrôle au niveau du
champ.

Dans les formulaires de DAE, le département précède l'assistante. Le script
`webroot/js/views/Applicationforms/applicationform-treeselect.js` recharge les
options après chaque changement de département et conserve uniquement une
assistante encore éligible. Lorsqu'une seule assistante est disponible, il
masque le sélecteur, affiche son nom et transmet son identifiant dans un champ
masqué si le champ est modifiable. En lecture seule, le serveur affiche le nom
de l’assistante enregistrée, même si elle a perdu son éligibilité. Le formulaire
omet l’affectation lorsque l’ACL masque le champ. Le script recharge aussi
les responsables associés au département sélectionné, sans héritage depuis un
parent, et ignore les réponses tardives. Les chargements sont suspendus lorsque
le département est en lecture seule. La créatrice et les éditrices autorisées du brouillon peuvent transférer l’affectation dans le sélecteur. Le serveur vérifie le service soumis, l’éligibilité de la collègue et l’ACL du champ. L’édition du brouillon utilise le même verrou de ligne que le lancement du cycle afin que la Policy vérifie l’affectation courante.

## Administration des départements

`DepartmentsController` rend l'écran `/departments` réservé aux opérateurs
autorisés par `DepartmentPolicy`. Il présente l'arbre hiérarchique, le
formulaire d'édition avec les responsables et codes CGR sélectionnables en
multiple, ainsi que la sous-grille des codes CGR ; les mutations et le calcul
d'impact sont délégués à l'API `DepartmentsController`. Les ADMIN locaux
peuvent ouvrir l'écran d'un service de leur périmètre pour gérer ses
affectations de responsables et de CGR existants. Les champs structurels y
restent en lecture seule ; création, modification de structure, désactivation
et consultation des impacts restent réservées au superadministrateur.

## Redirections post-authentification

`UsersController` ne suit que les URL de retour locales validées par le composant
Authentication. Les routes dont la validité dépend d'un état de session, telle
que `revert_identity`, sont remplacées par `/users/index` lorsque cet état est
absent après la connexion.

## ADRs Associés
* [ADR 0046 : Standardisation du CRUD hybride](../../docs/adr/0046-standardisation-crud-field-authorizations.md)
* [ADR 0060 : Un message Flash par champ invalide](../../docs/adr/0060-un-flash-par-champ-invalide-web.md)
* [ADR 0064 : Administration de l'arbre des départements](../../docs/adr/0064-administration-arbre-departements.md)
* [ADR 0065 : ACL automatique des mutations Web et API](../../docs/adr/0065-acl-automatique-des-mutations-web-api.md)

## Règles locales de circuit

La page `/validation-circuit-rules` est autorisée par
`ValidationCircuitRulePolicy`, également utilisée pour sa navigation. Elle
délègue les données et mutations au contrôleur API et au service métier.
La section des habilitations est rendue uniquement pour un super-administrateur.
Les actions métier proviennent de `ValidationCircuitRulesActions` et passent
par `ActionHelper`. Le [guide opérateur](../../docs/validation-circuit-rules.md)
décrit les accès et la configuration manuelle.
