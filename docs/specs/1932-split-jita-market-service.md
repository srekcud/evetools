# Spec — Découper JitaMarketService par responsabilité (#1932)

## Contexte

`src/Service/JitaMarketService.php` (1 359 lignes, 48 méthodes, une quarantaine d'appelants) mêle quatre responsabilités : stockage Redis et mémoïsation des carnets d'ordres, calcul des prix (pondéré, percentile, repli ESI à la demande), volumes journaliers régionaux, choix des types à synchroniser. Refactor pur : **aucun comportement ne change** (prix, couverture, volumes, clés de cache, TTL, ordre des appels ESI, journaux).

Termes du glossaire utilisés tels quels : carnet d'ordres, prix pondéré, couverture du carnet, station Jita, percentile 5 %. Aucun terme ajouté.

## Découpage cible (namespace `App\Service\Market`, couche `Service`)

| Classe | Responsabilité | Méthodes reprises de `JitaMarketService` |
|---|---|---|
| `OrderBookPricing` | Calculs purs, sans I/O ni état | `calculateWeightedPrice`, `calculatePercentilePrice` |
| `AverageDailyVolume` | Calcul pur de la moyenne journalière d'un historique | `computeAverageDailyVolume` |
| `OrderBookStore` | Cache `structure_market.cache` : lecture, écriture, mémoïsation par processus (`$orderBooks`, `$typeOrders`, `$synced`), `reset()` (`ResetInterface`) | `readOrderBooks`, `loadTypeOrders`, `holdsOrderBook`, `isSynced`, `storeOrderBooks`, `getOrderBook`, `hasCachedData`, `getLastSyncTime`, `reset` |
| `JitaOrderBookSync` | Synchronisation depuis l'ESI (lots, endpoints, regroupement des ordres) et écriture dans le store | `syncJitaMarket`, `refreshPricesForTypes`, `fetchPricesInBatches`, `fetchSuccessfulResponses`, `orderEndpoints`, `collectOrderBooks` |
| `MarketSyncTypeSelection` | Types à synchroniser (SQL via `Connection`) | `getIndustryMaterialTypeIds`, `getInventionConsumableTypeIds`, `getManufacturableProductTypeIds`, `getReprocessOutputTypeIds`, `getOreTypeIds`, `getPiCommodityTypeIds` |
| `JitaPriceReader` | Lecture des prix : simple, repli, pondéré, devis pondérés, percentile, ordres ; relève ESI par type en cache 5 min | `getPrice(s)`, `getBuyPrices`, `get*WithFallback`, `getWeighted*`, `getCachedWeightedSellQuotes`, `getCheapestPercentilePrices`, `getSellOrders`, `getBuyOrders`, `getOrderBooksWithFallback`, `fetchOnDemandOrderBooks` |
| `RegionalVolumeService` | Volumes journaliers : cache, synchronisation par région, moyenne | `getCachedDailyVolumes`, `getCachedDailyVolumesForRegion`, `syncRegionalDailyVolumes`, `getAverageDailyVolumes`, `fetchDailyVolumesForRegion`, `volumeCachePrefix` |

Les constantes suivent leur méthode (`SYNC_BATCH_SIZE` avec `JitaOrderBookSync`, `ON_DEMAND_*` avec `JitaPriceReader`, `VOLUME_*` avec `RegionalVolumeService`). `CHEAPEST_PERCENTILE` reste accessible par `JitaMarketService::CHEAPEST_PERCENTILE` (appelants et doc) ; sa définition vit dans `OrderBookPricing`, la façade la référence.

## Règles

- **R1.** `JitaMarketService` devient une **façade mince sans logique** : un constructeur qui reçoit `JitaOrderBookSync`, `JitaPriceReader`, `RegionalVolumeService`, `OrderBookStore`, et des méthodes publiques qui délèguent une à une (même signature, même type de retour, même docblock de forme). Pas de condition, de boucle ni de calcul dans la façade. Elle reste `ResetInterface` et `reset()` délègue au store.
- **R2.** Les appelants de la façade ne changent pas dans ce lot (une quarantaine, dont les tests). Une migration appelant par appelant est hors périmètre : la façade disparaîtra avec son dernier appelant, lot ultérieur.
- **R3.** Les classes de calcul pur (`OrderBookPricing`, `AverageDailyVolume`) : `final readonly class`, méthodes sans état ni I/O (pas de cache, d'ESI, de `Connection`, de logger), testables sans double.
- **R4.** Chaque classe à I/O reçoit ses dépendances par le constructeur (`EsiClient`, le cache `structure_market.cache` via `#[Autowire(service: 'structure_market.cache')]`, `Connection`, `LoggerInterface`), seulement celles qu'elle utilise. Pas de dépendance circulaire : `OrderBookStore` ne dépend d'aucune autre classe du lot ; `JitaPriceReader` et `JitaOrderBookSync` dépendent du store.
- **R5.** L'état mémoïsé (`$orderBooks`, `$typeOrders`, `$synced`) a un seul propriétaire : `OrderBookStore`. Une écriture du store (`storeOrderBooks`) invalide la mémoïsation comme aujourd'hui ; un `reset()` la vide. Le comportement observable des tests `…OrderBookMemoization…` et `…MissedOrderBookMemoization…` est identique.
- **R6.** Aucune clé de cache, aucun TTL, aucune taille de lot, aucun message de journal, aucun ordre d'appel ESI ne change. Les `?? 0`, `|| true` et catch silencieux existants sont repris tels quels (pas de correctif de comportement dans ce lot ; tout défaut constaté va au journal).
- **R7.** Le câblage est automatique (autowiring, `config/services.yaml`) ; aucune déclaration manuelle sauf si l'autowiring échoue pour une classe.
- **R8.** Pas de commentaire dans le code ; docblocks de forme `@param`/`@return` conservés quand ils portent un type précis.

## Exemples chiffrés (tests de caractérisation des calculs purs)

| Entrée | Sortie attendue |
|---|---|
| `weightedPrice([{100,5},{110,5}], 8)` | prix pondéré `(5×100 + 3×110) / 8 = 103,75`, couverture 1,0, 2 ordres utilisés |
| `weightedPrice([{100,5}], 8)` | prix 100,0, couverture `5 / 8 = 0,625`, 1 ordre |
| `weightedPrice([], 8)` ou ordres sans volume | `null` |
| `percentilePrice(ordres, 0.05)` | valeurs figées sur les cas déjà couverts par `JitaMarketServiceCheapestPercentileTest` (le test-writer reprend leurs entrées) |
| `averageDailyVolume(historique 30 jours)` | valeurs figées sur `JitaMarketServiceRegionalVolumesTest` |

Les valeurs exactes sont relevées sur le code actuel avant le déplacement (caractérisation d'abord) : le test-writer les lit sur l'implémentation courante, jamais sur ce tableau si les deux divergent.

## Cas limites

- Quantité nulle ou négative, carnet vide, ordres sans volume, historique vide ou plus court que 30 jours : même sortie qu'avant (`null` ou 0,0 selon la méthode actuelle), vérifiée par caractérisation.
- Cache froid, cache d'un seul côté (vente sans achat), clé héritée (`LEGACY_SIDE_KEYS`) : lues comme avant.
- Deux lectures successives du même type dans une requête : une seule lecture du cache (mémoïsation) ; après `reset()`, relue.
- Échec ESI : mêmes retours (`success: false`, `error`) et mêmes lots d'échecs consécutifs (`MAX_CONSECUTIVE_FAILED_BATCHES`).

## Accès et fraîcheur

Sans objet : données de marché publiques, aucun périmètre utilisateur ni corporation. Aucun nouvel appel ESI, aucun scope, aucune sync planifiée.

## Tests existants modifiés (harnais seulement, aucune assertion)

Le constructeur de la façade change : les 7 constructions directes de `new JitaMarketService(` (`SimulatesJitaMarketEsi`, `CreatesJitaMarketService`, `JitaMarketServiceSyncedTypesTest`, `JitaMarketServiceEsiClientTest`, `JitaMarketPricesTest`, `ProductionCostCalculatorPartialPriceTest`, `JitaMarketInventionSyncTest`) passent par un constructeur de test unique qui assemble le graphe (store, sync, reader, volumes, façade). Les doubles de `JitaMarketService` (`createStub`, `createMock`) restent valides. Aucune assertion n'est modifiée ni retirée.

## Nouveaux tests (proportionnés)

- Unitaires sans double : `OrderBookPricing` (pondéré, percentile), `AverageDailyVolume` ; mutation score mesuré avec Infection sur ces deux fichiers (critère de l'issue).
- Un test par classe à I/O qui prouve qu'elle fonctionne seule, sans passer par la façade (store : écriture, lecture, mémoïsation, `reset` ; sélection des types : requêtes et dédoublonnage ; volumes : cache puis synchronisation).
- Un test d'architecture simple : `JitaMarketService` ne contient aucune structure de contrôle (`if`, `foreach`, `for`, `while`, `match`, ternaire, `??`) hors constructeur, vérifié par réflexion de tokens ; il échoue tant que la logique y reste.
- Les 158 tests existants de `JitaMarket*` et des appelants servent de filet de caractérisation et doivent rester verts.

## Hors périmètre

Migration des appelants vers les nouvelles classes ; suppression de la façade ; changement de TTL, de clés, de tailles de lot ; correction de défauts découverts ; `StructureMarketService` et `MarketService` (thread #1935 en parallèle) ; renommage des types du glossaire.

## Décisions (mode nuit, tranchées sur recommandation)

- D1. Façade mince conservée plutôt que migration des quarante appelants : critère « supprimée ou façade sans logique » de l'issue, risque minimal, la disparition suit la migration des appelants.
- D2. Calculs purs sous `App\Service\Market`, pas à côté de `WeightedPrice` (couche `IndustryApplication`, types `Isk`/`OrderBookCoverage` que ces calculs ne manipulent pas : ils renvoient des tableaux de forme) ; la conversion vers `WeightedPrice` reste dans `JitaMarketPrices`.
- D3. Docs : `docs/modules/industry.md` (cartes des lignes citant `JitaMarketService::ON_DEMAND_CACHE_TTL` et les méthodes déplacées) mis à jour avec les nouveaux noms ; le glossaire garde `JitaMarketService::…` tant que la façade existe.
- D4 (note de câblage `.claude/tasks/1932-wiring.md`, qui fait foi pour signatures et frontières). `JitaPriceReader` dépend de `JitaOrderBookSync` (partie ESI par `fetchOrderBooks`), `OrderBookStore::completeSync()` porte la fin de sync (clés héritées, méta), `storeOrderBooks` invalide la mémoïsation lui-même ; `SYNC_BATCH_SIZE` et `ON_DEMAND_BATCH_SIZE` sont dupliquées dans `RegionalVolumeService`. Tests recibles sans toucher d'assertion : `JitaMarketServiceEsiClientTest` (constructeur lu sur `JitaOrderBookSync`), `JitaMarketServiceTest` (helper `collectOrderBooks` sur `fetchOrderBooks`). Docs à corriger aussi : `docs/glossary.md` (`orderEndpoints()`).
