# #1932 : câblage (découpage de JitaMarketService)

Spec : `docs/specs/1932-split-jita-market-service.md`. Namespace `App\Service\Market` (à créer). `Books` = `array<int, list<array{price: float, volume: int}>>`. `[Autowire]` = `#[Autowire(service: 'structure_market.cache')] CacheItemPoolInterface $cache`.

## 1. Classes cibles

| Classe | Constructeur (`private readonly`) | Méthodes publiques |
|---|---|---|
| `OrderBookPricing` (`final readonly`) | aucun | `weightedPrice(array $orders, int $quantity): ?array`, `percentilePrice(array $orders, float $percentile): ?float` ; `public const float CHEAPEST_PERCENTILE = 0.05` |
| `AverageDailyVolume` (`final readonly`) | aucun | `averageDailyVolume(array $history): float` ; `VOLUME_HISTORY_DAYS` privée |
| `OrderBookStore` (`final`, `ResetInterface`) | `[Autowire] $cache` | `readOrderBooks(string $side, array $typeIds): ?array`, `storeOrderBooks(string $side, array $orderBooks, array $clearedTypeIds = []): void`, `completeSync(int $typeCount): void` (nouvelle), `getOrderBook(string $cacheKey): ?array`, `hasCachedData(): bool`, `getLastSyncTime(): ?\DateTimeImmutable`, `reset(): void` ; `SELL_SIDE`, `BUY_SIDE` deviennent publiques |
| `MarketSyncTypeSelection` (`final readonly`) | `Connection $connection` | `getIndustryMaterialTypeIds(): array` ; les cinq autres `get…TypeIds` restent privées |
| `JitaOrderBookSync` (`final readonly`) | `EsiClient $esiClient`, `OrderBookStore $orderBookStore`, `MarketSyncTypeSelection $typeSelection`, `LoggerInterface $logger` | `syncJitaMarket(): array`, `refreshPricesForTypes(array $typeIds): array`, `fetchOrderBooks(array $typeIds): array` (nouvelle) |
| `JitaPriceReader` (`final readonly`) | `OrderBookStore $orderBookStore`, `JitaOrderBookSync $orderBookSync`, `OrderBookPricing $pricing`, `[Autowire] $cache`, `LoggerInterface $logger` | les 16 lectures de prix et d'ordres, signatures actuelles inchangées |
| `RegionalVolumeService` (`final readonly`) | `EsiClient $esiClient`, `[Autowire] $cache`, `AverageDailyVolume $averageDailyVolume`, `LoggerInterface $logger` | `getCachedDailyVolumes`, `getCachedDailyVolumesForRegion`, `syncRegionalDailyVolumes`, `getAverageDailyVolumes` |
| `JitaMarketService` (façade, ni `final` ni `readonly class`) | `JitaOrderBookSync $orderBookSync`, `JitaPriceReader $priceReader`, `RegionalVolumeService $regionalVolumes`, `OrderBookStore $orderBookStore` | les 26 méthodes publiques actuelles |

Restent privées : `loadTypeOrders`, `holdsOrderBook`, `isSynced` (store) ; `fetchPricesInBatches`, `fetchSuccessfulResponses`, `orderEndpoints`, `collectOrderBooks` (sync) ; `fetchOnDemandOrderBooks` (reader) ; `fetchDailyVolumesForRegion`, `volumeCachePrefix` (volumes). Les noms des calculs purs suivent le tableau d'exemples de la spec.

Frontières tranchées :
- **`fetchOnDemandOrderBooks`** : ne lit pas le store, il lit et écrit `jita_ondemand_*` puis appelle l'ESI. Il reste dans le reader, avec son cache, son journal, ses lots de 10. La partie ESI passe par `JitaOrderBookSync::fetchOrderBooks($batch)` : un seul `getBatch`, types en échec absents, `array<int, array{sell, buy}>`. `fetchPricesInBatches` l'utilise aussi (lots de 20).
- **`refreshPricesForTypes` / `syncJitaMarket`** : dans la sync, qui n'a pas de `$cache`. Clés héritées et méta passent par `OrderBookStore::completeSync()` : `deleteItems` des deux clés héritées, `reset()`, puis écriture de `jita_market_meta`, dans cet ordre.
- **Invalidation (R5)** : aujourd'hui ce sont les appelants qui font `reset()` après les deux écritures. `storeOrderBooks` l'appelle désormais lui-même après `commit()`. Seul écart : si l'écriture achat lève après celle de vente, la mémoire est déjà vidée.
- **`getOrderBook`** : dans le store ; hors du service, seuls les tests l'appellent. La façade délègue.
- **`syncRegionalDailyVolumes`** : cache et ESI dans `RegionalVolumeService`. Il duplique le filtre des `null` de `getBatch` (une ligne) et porte ses propres `SYNC_BATCH_SIZE = 20` et `ON_DEMAND_BATCH_SIZE = 10` : ces deux constantes servent aujourd'hui aux carnets et aux volumes, la spec ne le dit pas.

## 2. Graphe et harnais

Façade → sync, reader, volumes, store. Reader → sync, store, pricing. Sync → store, sélection. Volumes → moyenne. Store, sélection et calculs → aucune classe du lot. Pas de cycle ; **une seule instance du store** pour tout le graphe, sinon une écriture n'invalide pas la lecture.

Trait `App\Tests\Unit\Support\BuildsJitaMarketService`, méthode `buildJitaMarketService(EsiClient $esiClient, CacheItemPoolInterface $marketCache, Connection $connection): JitaMarketService` (`NullLogger` partout). Le grep donne 8 occurrences dans 7 fichiers, aucune dans `src` : `SimulatesJitaMarketEsi:56`, `CreatesJitaMarketService:30` et `:41`, `JitaMarketServiceEsiClientTest:417`, `JitaMarketServiceSyncedTypesTest:44`, `JitaMarketPricesTest:258`, `ProductionCostCalculatorPartialPriceTest:422`, `JitaMarketInventionSyncTest:53`. `EsiClientTest` et `OrderBookCacheTest` utilisent les deux traits existants : le trait commun imbriqué ne crée pas de conflit (essayé, PHP 8.5).

Ordre conseillé : (a) créer le trait sur le constructeur **actuel**, y passer les 8 appels, suite verte, commit ; (b) phase rouge : basculer le corps du trait sur le graphe cible et ajouter les nouveaux tests. Tous les tests qui passent par le trait sont alors rouges (classe absente) jusqu'au vert ; `tests/` étant verrouillé en phase verte, la bascule doit être faite en rouge.

## 3. Tests qui cassent autrement que par le constructeur

- `JitaMarketServiceEsiClientTest:314` (`testConstructorTakesAnEsiClientNamedEsiClient…`) : lit `getConstructor()` de la façade et attend un paramètre `esiClient`, qui n'y sera plus. Cibler `JitaOrderBookSync` par réflexion, assertions inchangées ; le paramètre doit donc s'appeler `esiClient`.
- `JitaMarketServiceTest:443` : `ReflectionMethod(JitaMarketService::class, 'collectOrderBooks')`, 8 jeux de données. Réécrire le seul helper `invokeCollectOrderBooks` : `JitaOrderBookSync::fetchOrderBooks([34])[34]` avec un `EsiClient` stubé (`getBatch` renvoie `[34 => $orders]`).
- `CreatesJitaMarketService:29` et `:52` : branche `HttpClientInterface` et lecture du constructeur, mortes ; à supprimer.
- `WorkerMemoryResetTest` : reste vert, mais le cas `JitaMarketService` disparaît et `OrderBookStore` est découvert seul ; ses propriétés gardent type et valeur par défaut.
- Aucun `onlyMethods`, `createPartialMock` ni `ReflectionProperty` sur le service. Les stubs et `getContainer()->set(JitaMarketService::class, …)` tiennent tant que la façade n'est pas `final` et qu'aucun appelant n'est migré.

## 4. Comportements à préserver

- Mémoïsation : `getItems` groupé, un type absent est mémorisé (`null`), clé héritée lue seulement si un type manque ; liste vide → `[]` sans lecture. `hasCachedData()` relit `jita_market_prices` **sans** mémoire, `getLastSyncTime()` aussi.
- `readOrderBooks` : `null` (aucun carnet) et `[]` (carnets sans ces types) restent distincts.
- `fetchOrderBooks` garde un type aux deux côtés vides : l'on-demand le met en cache 5 min ; seule la sync écarte les côtés vides. Un historique `[]` compte comme réussi et stocke 0,0.
- Sélection appelée **dans** le `try` de `syncJitaMarket` (échec SQL → `success: false`). Ordre des sources : matériaux, minerais, retraitement, PI, décrypteurs, reliques, produits ; il fixe l'ordre ESI.
- Volumes : TTL 24 h à la demande, 48 h en sync ; `getCached*` caste en `float`, `fetchDailyVolumesForRegion` non. Clé `jita_volume_` pour The Forge, `volume_<region>_` ailleurs.
- Constante lue hors du service : `CHEAPEST_PERCENTILE` seule (`IndustryProjectService:139`, valeur par défaut de `getCheapestPercentilePrices`). Docs à corriger : `docs/modules/industry.md` (`ON_DEMAND_CACHE_TTL`, taille du fichier) et `docs/glossary.md:543` (`orderEndpoints()` n'existera plus sur la façade, contrairement à D3).
- Test d'architecture : le jeton `?` est le même pour un ternaire et un type nullable ; n'analyser que les corps de méthode, docblocks exclus. Ajouter `T_SWITCH`, `T_DO`, `T_TRY`, `T_FN`, `T_COALESCE`.
- Infection : `#[CoversClass(JitaMarketService::class)]` limite la couverture à la façade. Les nouveaux tests portent `#[CoversClass]` de leur classe et doivent tuer seuls les mutants.

## 5. Autowiring

- Rien à ajouter dans `config/services.yaml` : `App\` couvre `src/Service/Market`, `$cache` n'a pas de `bind`. Sans `#[Autowire]`, `CacheItemPoolInterface` désigne `cache.app` : erreur silencieuse, à mettre sur store, reader et volumes.
- `ResetInterface` est autoconfiguré en `kernel.reset` sur le store et la façade : double `reset()` par requête, idempotent. Le store doit le porter lui-même : un processus peut l'instancier sans la façade.
- Tests : ne pas lire les nouvelles classes par le conteneur (services privés, `OrderBookPricing` sera inliné) ; les construire à la main. Vérifier avec `lint:container` et PHPStan après régénération du conteneur dev.
- **Question ouverte** : la spec place `collectOrderBooks` et `orderEndpoints` dans la sync, d'où un reader qui dépend de la sync (R4 ne cite que le store). Retenu ici, car conforme au tableau. Alternative plus propre : une classe `JitaOrderBookEsi` (`EsiClient` seul) utilisée par les deux ; elle demande un amendement de la spec avant le rouge.
