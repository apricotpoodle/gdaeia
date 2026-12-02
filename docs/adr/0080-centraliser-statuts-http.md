# ADR 0080 : Centraliser les statuts HTTP

**Date :** 02 décembre 2026

**Statut :** Proposé

**Dépendances :** Aucune

## Contexte

Les contrôleurs et le middleware utilisent des valeurs numériques pour définir
les statuts des réponses HTTP. Les tests emploient les mêmes valeurs dans leurs
assertions. Pour comprendre la raison d’un statut à la lecture d’un appel,
il faut connaître la signification du code numérique.

## Décision proposée

Centraliser les statuts HTTP utilisés par l’application dans
`App\Http\HttpStatusCode`. Cette classe fournit une constante publique préfixée
`HTTP_` pour chacun des neuf statuts visés par cette décision (200, 302, 400, 401, 403, 404,
409, 422 et 500). La constante `HTTP_FOUND` vaut 302.

Remplacer les valeurs numériques correspondantes dans la construction des
réponses des contrôleurs et du middleware dans `app/src` et dans les assertions
de statut PHP de `app/tests`, dont l’assertion de redirection qui vérifie le
code 302. Conserver les autres utilisations de ces nombres.

## Justifications

Les noms des constantes rendent l’intention lisible dans les appels et les
assertions. Une définition commune évite de répéter les valeurs numériques et
limite la duplication. Des constantes entières suffisent pour les API HTTP
existantes et n’ajoutent aucune dépendance.

## Conséquences

- Les statuts renvoyés, les réponses et les conditions qui les déterminent
  restent identiques.
- Les contrôleurs, le middleware et les tests concernés référencent désormais
  la même classe. Tout nouveau statut utilisé dans ce périmètre demande une
  constante supplémentaire dans cette classe.
