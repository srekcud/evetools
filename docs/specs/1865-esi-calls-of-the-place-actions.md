# #1865 : appels ESI de place-actions et de l'overview

## Contexte

Reproduit en local avec un ESI simulé à 150 ms (4 projets actifs, 20 jobs liés par projet, ~24 k actifs de corporation, cache SDE actif). Deux coûts, invisibles quand ESI est injoignable :

1. `CharacterPositions::of` lit la position puis l'état en ligne de chaque personnage, une requête après l'autre, à chaque `place-actions` (`Expires` de 5 s et 60 s).
2. Sans directeur trouvé, `CorporationDirectorAccess::isConnected` relit les rôles de tous les personnages à chaque vérification (`EsiClient::get`, sans cache) : 56 appels par overview.

## Règles

1. Dans une portée `ReadScopeMemory::within`, `isConnected` ne fait qu'une recherche par couple (corporation, ensemble de scopes) ; les vérifications suivantes rendent la même réponse, positive ou négative, sans appel.
2. Des scopes différents ou une corporation différente refont une recherche.
3. Hors portée, le comportement ne change pas : une recherche par appel. Rien n'est gardé d'une requête à l'autre.
4. `EsiClient::prefetch` envoie en parallèle les GET dont la copie fraîche manque, avec `If-None-Match` quand une copie périmée existe, et remplit le cache comme `getWithCache` : 2xx enregistre données et ETag avec `Expires`, 304 rafraîchit la copie périmée.
5. Une copie fraîche n'envoie rien.
6. `prefetch` ne lève pas sur un échec ESI : une erreur (statut, réseau, corps illisible, jeton à reconnecter) laisse le cache tel quel, et `getWithCache` se comporte ensuite comme aujourd'hui. Les en-têtes de limite ESI sont pris en compte. L'URL en échec est redemandée par la lecture suivante : une erreur ESI compte alors deux fois dans le budget.
7. `CharacterPositions::of` précharge position et état en ligne des personnages dont le jeton a les scopes de ces deux lectures, puis lit comme aujourd'hui. Les autres personnages ne sont pas préchargés (une erreur 403 n'est pas doublée).
8. Les positions rendues, leur ordre et les réponses de `place-actions` sont identiques.

## Exemples

| Entrée | Attendu |
|---|---|
| portée ouverte, `isConnected(C, [assets])` ×8, aucun directeur, 7 personnages | 7 lectures de rôles, 8 fois `false` |
| même portée, puis `isConnected(C, [blueprints])` | nouvelle recherche |
| hors portée, `isConnected(C, [assets])` ×2, aucun directeur | 14 lectures |
| `prefetch` de 4 URL sans cache | 4 requêtes émises avant la lecture de la première réponse ; `getWithCache` ensuite : 0 requête |
| copie périmée avec ETag, ESI répond 304 | données périmées redevenues fraîches, 0 requête ensuite |
| ESI répond 500 à une des URL | pas d'exception ; les autres en cache ; `getWithCache` de l'URL en échec refait la requête |
| 3 personnages, dont 1 sans scope de position | 4 URL préchargées |

## Accès et fraîcheur

`isConnected` garde le même contrôle et la même source (rôles lus sur ESI), mémorisés le temps d'une requête seulement. Les rôles ne sont pas mis en cache entre requêtes. Positions : mêmes `Expires` ESI qu'aujourd'hui.

## Tests existants touchés

Les constructions directes de `CorporationDirectorAccess` (helper `BuildsCorporationDirectorAccess`, test unitaire, test d'intégration de suppression de compte) reçoivent `ReadScopeMemory`.

## Hors périmètre

Cache des rôles entre requêtes, autres lecteurs de rôles, `/me/characters/locations`, front.

## Décisions

- Mettre les rôles en cache jusqu'à `Expires` (`getWithCache`) supprimerait aussi les appels entre requêtes, mais servirait un rôle périmé si ESI est injoignable : laissé à Sylvain.
