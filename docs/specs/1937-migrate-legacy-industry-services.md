# Spec — Migrer les derniers appelants des services Industrie legacy (#1937)

## Contexte

ADR-0009 (strangler) : un service legacy disparaît avec son dernier appelant. Restent `InventionService` (393 lignes), `EsiCostIndexService` (212) et `IndustryCalculationService` (42), cités dans une trentaine de fichiers de `src/`. **Refactor pur : aucune sortie ne change** (montants, motifs `unknownReason`, ordre des lignes, exceptions, requêtes SDE). Une seule différence voulue, R6. Les trois classes sont supprimées avec leurs tests ; leur couverture est reprise par des tests de caractérisation sur les nouvelles classes (mêmes entrées, mêmes sorties).

Contrainte deptrac : `IndustryApplication` ne voit que `IndustryDomain` ; `IndustryInfrastructure` voit Entity, Repository, Service. `Command`, `MessageHandler` et `StateMapper` n'ont pas encore le droit d'importer `IndustryApplication` : `deptrac.yaml` le leur accorde (même règle que `Service` et `StateProvider`, aucun autre changement de règle).

## Règles

### Lot A — `IndustryCalculationService` (noms)

- **R1.** Port `App\Industry\Application\FacilityNames::nameOf(int $stationId): ?string`, adaptateur `Infrastructure\Doctrine\DoctrineFacilityNames` : même résolution que `resolveFacilityName` (station SDE sous 1 000 000 000, sinon structure en cache, sinon configuration de structure ; `null` si inconnue).
- **R2.** `resolveTypeName` devient `TypeNameResolver::findName` (déjà identique). Appelants migrés : `ProjectCourierResourceMapper`, `AvailableJobsProvider`, `UnassignedJobsProvider`, `PurchaseSuggestionProvider`, `SlotTrackerService`, `IndustryJobMatcher`, `ProjectJobLocationResolver`.

### Lot B — `EsiCostIndexService` (données ESI)

- **R3.** Ports `Application\AdjustedPricesSynchronizer::sync(): int` et `CostIndicesSynchronizer::sync(): int`, adaptateurs `Infrastructure\Esi\EsiAdjustedPricesSynchronizer` et `EsiCostIndicesSynchronizer` : mêmes appels ESI publics (`/markets/prices/`, `/industry/systems/`), mêmes clés de cache (`esi_adjusted_price_<typeId>`, `esi_cost_index_<système>_<activité>`), mêmes TTL (3 intervalles de sync), même `RuntimeException` sur `EsiApiException`, mêmes journaux. Les clés et TTL vivent dans une seule classe partagée par les synchroniseurs et par `EsiAdjustedPrices` / `EsiSystemCostIndices`, qui lisent le cache eux-mêmes. Appelants : `SyncAdjustedPricesCommand`, `SyncCostIndicesCommand`, `SyncAdjustedPricesHandler`, `SyncCostIndicesHandler`.
- **R4.** `AdjustedPrices::adjustedPricesOf(list<int> $typeIds): array<int, Isk>` (lecture groupée, type absent = absent de la carte). `SystemCostIndices::costIndexOf` existe déjà.
- **R5.** `JobInstallCostEstimator` passe dans `App\Industry\Application` (même logique, mêmes motifs : constantes `MISSING_COST_INDEX`, `MISSING_ADJUSTED_PRICE`, `MISSING_FACILITY_TAX` portées par elle) ; l'activité devient un `ActivityKind` (manufacturing, reaction, invention, copying ; les autres lèvent `\InvalidArgumentException`). Nouvelle classe `Application\JobInstallCostEstimates::estimate(list<array{materialTypeId,quantity}> $materials, int $runs, int $solarSystemId, ActivityKind $activity, ?float $facilityTaxPercent, ?ProductionStructure $structure): array{cost, unknownReason, missingAdjustedPriceTypeIds}` = lecture des prix et de l'indice par les ports + estimateur (remplace `EsiCostIndexService::estimateJobInstallCost`). Appelants : `PivotAdvisorService` (2 appels), `BatchProfitScannerService` (lecture groupée des prix et deux indices, puis estimateur), `InventionCostPerRun` (R9).
- **R6 (différence voulue, la seule).** Un prix ajusté lu à 0 ou moins est absent partout, y compris dans la lecture groupée du scanner (règle déjà celle de `EsiAdjustedPrices` pour le noyau, une seule règle par concept). Le test de caractérisation le nomme `testNonPositiveAdjustedPriceIsMissingInBulkRead` ; aucun écart pour un prix positif.

### Lot C — `InventionService` (invention)

- **R7.** `getInventionData` (4 appelants : `IndustryProjectService`, `ProjectProductionPlanning`, `ProjectBomBuilder`, `InventedProductsReader`) devient `InventionCatalog::inventionOf` (même sélection de source, même `InvalidArgumentException`). Le `InventionRecipe` porte déjà le relic parmi `datacores` : `ProjectBomBuilder` cesse de l'ajouter à part, les quantités et l'agrégat de matériaux restent identiques (ordre de l'agrégat conservé, la ligne du relic reste la première consommée). `typeName` des datacores vient de `sdeTypeNames` déjà présent. `IndustryProjectService::assertIsARelicOf` lit `t1ProductTypeId === null`.
- **R8.** Port `Application\InventedProducts` : `among(list<int> $productTypeIds): array<int, true>` et `contains(int $productTypeId): bool`, adaptateur `Infrastructure\Sde\SdeInventedProducts` sur `findT2ProductTypeIds` (règle unique, glossaire « Blueprint inventé »). `identifyT2Products` ne garde que les produits fabriqués (activité 1) avant l'appel, comme aujourd'hui. Appelants : `LineRentalCategoryResolver`, `PivotAdvisorService`, `BatchProfitScannerService`.
- **R9.** `Application\InventionCostPerRun::of(int $t2TypeId, int $solarSystemId, ?float $facilityTaxPercent, ?ProductionStructure $structure, ?int $sourceBlueprintTypeId = null): array{cost: ?float, unknownReason: ?string}` reprend `expectedCostPerRun` et `calculateInventionCost` sans changer une opération : probabilité de base du SDE (sans compétences ni décryptor, comme aujourd'hui), tentatives `ceil(1 / p)`, datacores aux prix de vente Jita, EIV de l'installation d'invention sur les matériaux de fabrication du blueprint T2, copie du T1 par `JobInstallCostEstimates`, motifs `missing_invention_probability`, `missing_market_price`, `relic_not_chosen` (produit inventé depuis un relic), priorité des motifs inchangée. Ports ajoutés : `Application\JitaSellPrices::sellPricesOf(list<int>): array<int, Isk>` (adaptateur `Infrastructure\Market\JitaSellPriceReader` sur `JitaMarketService::getPricesWithFallback`) et la lecture des matériaux de fabrication d'un blueprint par `Domain\BlueprintCatalog` / `Recipe` quand elle suffit, sinon un port `BlueprintMaterials`.  Le paramètre `sourceBlueprintTypeId` est conservé (sans appelant hors tests aujourd'hui) : aucune capacité n'est retirée, relic explicite compris (copie du relic sans matériau de fabrication, comme aujourd'hui).
- **R10.** Constantes : `NO_DECRYPTOR_NAME`, `UNKNOWN_REASON_MISSING_PROBABILITY`, `UNKNOWN_REASON_MISSING_MARKET_PRICE`, `UNKNOWN_REASON_RELIC_NOT_CHOSEN` portées par `InventionCostPerRun` ; `BASE_INVENTION_ME` / `BASE_INVENTION_TE` remplacées par les constantes de `InventionOutcome` (rendues publiques, doublon privé supprimé). Appelants : `ProfitMarginService`, `ProjectInventionComparator`, `BatchProfitScannerService`, `PivotAdvisorService`.
- **R11.** `estimateCopyJobCost` et `isT2` n'ont plus d'appelant hors tests après R8 et R9 : ils disparaissent (leur comportement est couvert par `InventionCostPerRun` et `InventedProducts`).

### Suppression et documentation

- **R12.** Les trois classes `src/Service/Industry/{InventionService,EsiCostIndexService,IndustryCalculationService}.php` et leurs tests (`InventionServiceTest` unit et integration, `EsiCostIndexServiceTest`) sont supprimés ; `grep -rn` des trois noms ne trouve plus rien dans `src/`, `tests/`, `config/`. `docs/glossary.md` et `docs/modules/industry.md` pointent les nouveaux emplacements (les mentions « historique : … » des trois services disparaissent). Aucun commentaire dans le code.
- **R13.** Câblage par autowiring ; déclaration manuelle dans `config/services.yaml` seulement si l'autowiring échoue (pool `esi_cost_index.cache`, `#[Autowire]` comme aujourd'hui). `final readonly class` pour les classes sans état mutable ; les caches mémoïsés des adaptateurs existants (`EsiAdjustedPrices`, `EsiSystemCostIndices`) gardent leur `ResetInterface`.

## Tests de caractérisation (rouge)

- Avant la suppression, chaque sortie de `InventionServiceTest` (unit + integration), `EsiCostIndexServiceTest`, `JobInstallCostEstimatorTest` et des tests `PivotAdvisorService*` / `BatchProfitScan*` / `ProfitMargin*` est reprise par un test équivalent sur la nouvelle classe, mêmes valeurs numériques.
- Cas d'invention à figer : T2 avec probabilité, sans probabilité (`missing_invention_probability`), datacore sans prix (`missing_market_price`), cost index absent, relic sans choix (`relic_not_chosen`), copie dont les matériaux de fabrication n'ont pas tous un prix ajusté.
- Les harnais qui construisent `PivotAdvisorService`, `BatchProfitScannerService`, `ProjectBomBuilder`, `ProjectProductionPlanning`, `IndustryProjectService`, `LineRentalCategoryResolver`, `InventedProductsReader` passent par une fabrique de test unique par famille, comme `ProjectServiceFactory` (#1933) : une assertion existante ne change que si R6 l'impose.
- Golden existants (`GroupIndustryBomGoldenCharacterizationTest`, `ProfitMarginGoldenCharacterizationTest`, `install-cost-vectors.json`) restent verts sans modification de valeur.

## Hors périmètre

Réécrire le coût d'invention du scanner et du Pivot Advisor sur `ProductionCostCalculator` (chance selon compétences, BPC entiers, prix pondérés : changerait des montants affichés) ; la migration de `IndustryProjectService` vers `ProjectBomBuilder` ; `TimePerRunCalculator`, `JitaMarketService`, `TypeNameResolver` (restent des services plats).

## Décisions ouvertes (pour Sylvain, au journal)

1. Scanner et Pivot Advisor : garder le coût d'invention par run « probabilité de base du SDE » (repris ici à l'identique) ou passer au noyau (compétences réelles) : lot séparé, montants modifiés. Recommandation : lot séparé.
