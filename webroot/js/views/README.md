# Scripts des vues

Les modules de `References/`, `Roles/` et `Departments/` gardent la
navigation et les mutations de grilles dans les fabriques Tabulator et leurs
observateurs. Les formulaires exposent `base` au superadministrateur :
création d'une ligne socle ou basculement isolé d'une ligne existante. Les
autres champs d'une ligne qui reste socle sont en lecture seule. Dans le
formulaire des départements, les choix d'association sont immuables pendant
un basculement de `base`.

L'interface reflète les droits fournis par le serveur ; les Policies, l'ACL de
champ et le Behavior ORM font autorité sur les requêtes. Aucune colonne
`base` supplémentaire n'est prévue dans les grilles. Voir
l'[ADR 0075 proposé](../../../docs/adr/0075-protection-references-socles.md).

Sur `/permissions`, `Permissions/index.js` attend le choix d’un rôle avant de
créer la grille distante ; les rôles désactivés restent disponibles. Chaque
changement de rôle réinitialise les filtres et le défilement. Les lignes se
chargent par lots de 20 sans pagination visible. La grille affiche le
catalogue, les périmètres admissibles, les attributions du rôle et les URLs des
menus liés. La colonne des attributions est triable et filtrable à distance ;
son filtre recherche un périmètre même si d’autres sont attribués à la même
permission. Les périmètres affichés sont ordonnés alphabétiquement. Un éditeur
à cases à cocher ne propose que les périmètres admissibles et possède les
boutons « Enregistrer » et « Annuler ». L’enregistrement remplace la liste
entière via `PUT /api/permissions/roles/{roleId}/permissions/{permissionId}/scopes.json` ;
une liste vide révoque l’attribution et une erreur restaure la valeur
précédente. Une permission sans attribution affiche « Non attribuée ».

Sur `/workflow-settings`, les onglets « Validation », « Commentaires » et
« Paramètres des DAE » séparent les réglages simples du catalogue CRUD.
Les réglages simples sont chargés dans des grilles locales et chaque cellule
utilise un éditeur numérique, booléen, date ou texte selon son type. La
validation d’une cellule appelle son endpoint existant via
`TabulatorCellEditHandler` ; en cas d’erreur, la valeur précédente est
restaurée et l’erreur est affichée. Les endpoints gardent leurs validations
et autorisations par champ, dont le droit super-administrateur du coefficient
k. Le troisième onglet expose aussi aux seuls super-administrateurs les six
champs dont la valeur peut être effacée à la duplication. Chaque cellule
booléenne enregistre immédiatement la liste complète via
`/api/workflow-settings/duplicate-reset-fields.json`; les champs protégés
restent réinitialisés côté serveur. L’aide de chaque ligne précise si la
valeur sera effacée ou conservée.

Sur `/users/bulk-departments`, un clic simple dans la grille « Départements »
déplie ou replie la branche sans sélectionner de ligne. Un double clic
sélectionne le département et remplace la sélection précédente ; le double
clic sur le département déjà sélectionné conserve cette sélection.

Sur `/users`, les superadministrateurs disposent de cases à cocher et de la
commande « Échanger prénom/nom ». Les identifiants cochés restent sélectionnés
lors du défilement et des changements de filtre, même si les lignes ne sont
plus affichées. Le double clic sur une ligne conserve l’accès à l’incarnation.
La confirmation affiche le nombre d’utilisateurs sélectionnés, puis envoie
`user_ids` en JSON avec le jeton CSRF à
`POST /api/users/swap-names.json`. Un échange réussi vide la sélection et
recharge la grille. Une annulation ou une erreur conserve la sélection.
