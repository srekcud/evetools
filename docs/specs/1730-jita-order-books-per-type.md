# Spec #1730 : carnets d'ordres Jita lus par type

Mode nuit : validée en autonomie, décisions notées en bas. Périmètre : `src/Service/JitaMarketService.php` seulement (aucun lecteur hors service ne touche les clés de cache, vérifié par grep sur `src/`).

## Problème

`getOrderBook()` désérialise en entier les deux carnets (`jita_market_prices`, `jita_market_buy_prices`, environ 12 Mo) pour coter quelques dizaines de types : 40 à 80 ms par requête sur `work-stations` et `sourcing-decisions`.

## Règles

1. Un carnet par type et par côté, dans le pool `structure_market.cache` : `jita_orders_sell_<typeId>` et `jita_orders_buy_<typeId>`, valeur `list<array{price: float, volume: int}>` (même contenu et même tri qu'aujourd'hui, 20 ordres au plus).
2. Lecture : un seul `getItems` groupé pour tous les types demandés d'un côté. Mémoïsation par (côté, type) pour la durée de vie du service (`reset()` la vide), y compris pour un type absent du cache : un type lu une fois n'est pas relu.
3. Sync complète (`syncJitaMarket`) : pour chaque type demandé à l'ESI, un carnet par côté est écrit (`expiresAfter(CACHE_TTL)`, écritures différées puis un `commit`), et le carnet d'un côté où le type n'a plus d'ordre est supprimé (`deleteItems`). Les anciennes clés `jita_market_prices` et `jita_market_buy_prices` sont supprimées à la fin de la sync. La méta `jita_market_meta` reste écrite en dernier.
4. `refreshPricesForTypes` : écrit seulement les carnets des types qui ont des ordres (rien n'est supprimé, comme la fusion actuelle), sans toucher aux autres types.
5. Migration au déploiement : tant que les anciennes clés existent (2 h de TTL au plus, ou jusqu'à la première sync complète), un type sans carnet par type prend sa valeur dans l'ancien carnet. Un carnet par type l'emporte toujours sur l'ancien. L'ancien carnet n'est lu que si un type demandé n'a pas de carnet par type (un `getItem` qui rate ne coûte rien une fois les anciennes clés expirées).
6. Sémantique de « carnet absent » conservée : tant qu'aucune donnée n'existe (ni méta, ni ancienne clé), les lectures qui renvoyaient `null` renvoient `null` (`getPrice`, `getWeightedSellPrice`, `getWeightedSellPrices`, `getWeightedBuyPrices`, `getBuyPrices`) ; avec des données, un type sans ordre garde le comportement actuel (`getCheapestPercentilePrices` bascule sur la lecture ESI à la demande pour un type absent).
7. `hasCachedData()` : vrai si la méta existe ou si l'ancienne clé de vente existe. Un `refreshPricesForTypes` seul ne rend plus `hasCachedData()` vrai (changement voulu : un rafraîchissement de quelques types n'est pas un carnet complet).
8. `getOrderBook(string $cacheKey)` public reste, réservé à l'ancien carnet (migration) ; il disparaît avec les anciennes clés (todo de suivi).

## Exemples chiffrés

| Cache | Appel | Résultat |
|---|---|---|
| `jita_orders_sell_34` = [4,5 × 1000, 4,7 × 500] | `getPrice(34)` | 4,5 |
| rien | `getPrice(34)` | `null` |
| méta présente, `jita_orders_sell_34` absente | `getWeightedSellPrice(34, 10)` | résultat de `calculateWeightedPrice([], 10)` |
| ancien carnet vente {34: 4,5} seul | `getPrice(34)` | 4,5 |
| ancien carnet {34: 4,5} et `jita_orders_sell_34` = [3,9] | `getPrice(34)` | 3,9 |
| 3 types demandés, 3 appels de lecture | `getPrices([34, 35, 36])` puis `getPrice(34)` | 1 seul `getItems` (types 34, 35, 36), pas de seconde lecture de 34 |

## Cas limites

- Types demandés en double ou liste vide : pas d'appel de cache pour une liste vide.
- Un type sans ordre d'un côté après la sync : son carnet de ce côté est supprimé, il ne reste pas de valeur périmée.
- Échec ESI d'un type pendant la sync complète : comme aujourd'hui, ce type est absent du résultat de la sync, donc son carnet est supprimé (même effet que le remplacement du carnet entier).

## Hors périmètre

- Les appels ESI (`fetchPricesInBatches`, `orderEndpoints`) ne changent pas : pagination, 420 et ETag restent ceux de `EsiClient` (skill `esi-api`).
- Les carnets à la demande (`jita_ondemand_`), les volumes, les carnets de structure.
- Retirer la lecture des anciennes clés : après le déploiement, quand elles ont expiré.

## Décisions prises en autonomie

- Clés `jita_orders_<côté>_<typeId>` plutôt que `jita_market_buy_<id>` (pas de collision avec `jita_market_buy_prices`).
- Lecture de repli sur l'ancien carnet plutôt que cache froid au déploiement (sinon chaque prix retombe sur l'ESI à la demande jusqu'à la fin de la première sync).
- Action prod : relancer la sync Jita après le déploiement (l'ordonnanceur le fait toutes les heures).
