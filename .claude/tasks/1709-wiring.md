# #1709 — Câblage (le stock d'un intermédiaire dans le container réduit les runs)

Spec : `docs/specs/1709-intermediate-stock-reduces-runs.md`. Base `origin/main` 49fc0e43e.

## Forme cible (proposée, noms libres pour l'implémentation)

- `IndustryProjectService::planWithIntermediateStockOf(IndustryProject, User, array<int,int> $stockByTypeId): PlannedProduction` (publique) : `plannedProductionOf` avec, par type, `max(findIntermediateStockByTypeId, $stockByTypeId)` (R3). Aucune autre modification de `buildBom` / `planOf`.
- `ProjectJobMaterialNeedsLoader::planOf(IndustryProject): ?PlannedProduction` : expose le plan brut déjà mémorisé (clé `project-plans`), pour ne pas calculer `planOf` deux fois dans la requête.
- Nouveau calcul pur, sans dépendance (ex. `StockNettedLines::of(list<IndustryProjectBomLine>, Plan $gross, Plan $net)`) : réduction par type, runs nets, requis nets (R4-R6), planchers R5, répartition sur les lignes scindées.
- Nouveau service non final (ex. `ProjectStockNetting`, stubable) : stock externe (R2), pré-contrôle R8, appel du plan net, renvoie `StockNettedLines` ou « aucune réduction ».
- `ProjectLineFulfillments` : argument optionnel (défaut : aucune réduction), méthodes `requiredOf()` et `runsOf()`. `fulfilledOf`, `remainingOf`, `percentOf` et `isFulfilled` passent par `requiredOf`.
- `ProjectContainerFulfillment::of()` / `ofWithJobMaterialNeeds()` : appellent le service seulement si le container est `known` et la consommation connue.
- Lecteurs qui passent de `getRequiredQuantity()` / `getRuns()` à `requiredOf` / `runsOf` : `ProjectBomProvider::mapToResource` (et `estimatedTotal`), `UnclaimedStock::ofLine` (via `ProjectBomProvider`, `UnclaimedStockLines`), `ProjectCockpitInputFactory::toCockpitBomLine` (runs comptés plafonnés aux runs nets), `LaunchJobActions::actionsOf` (nouvelle dépendance `ProjectContainerFulfillment`).

## Dépendances et fourniture dans le harnais

| Dépendance | Rôle | Fourniture |
|---|---|---|
| Planificateur réel + recettes golden | plans brut et net, exemples 1-11 | trait `BuildsProjectServiceOnGoldenSde` (`IndustryProjectService` réel, `setUpGoldenSde()`, `soloProjectOf([[FERNITE_CARBIDE, 10, 10, 20]])`, `buildBom`, `lineOf`, `materialLineOf`, `approvedMaterialContribution` pour l'exemple 10). Plan brut de référence déjà figé dans `IntermediateStockBomTest` (feuilles HFB à 2 runs : `HYDROGEN_FUEL_BLOCK_TWO_RUNS_LEAVES`) |
| `ProjectContainerService::containerStockOf` | `container(T)`, état `known`/`unknown`/`none` | stub renvoyant `new ProjectContainerStock(null, [typeId => qté])`, `new ProjectContainerStock('no_director')` (exemple 11), `'no_container_name'` (comme `ProjectContainerFulfillmentTest::containerService`) |
| `StartedJobConsumptionReader` | `consommé(T)` (exemple 9) | réel : `new StartedJobConsumptionReader($bomLineRepository, new ProjectJobMaterialNeedsLoader($projectService, $memory))`, `findJobLinesWithMatchesByProject` stubé sur les lignes de job du projet (comme `BuildsOverviewReadGraph` l. 315) ; sinon `StartedJobConsumption::none()` |
| Jobs liés (statuts, runs) | runs livrés / lancés (exemples 8-9, plancher R5) | `$line->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(..)->setStatus(CachedIndustryJob::STATUS_DELIVERED / STATUS_ACTIVE)->setRuns(2))` sur la ligne FA |
| Unités par run | stock externe (R2) | `IndustryActivityProductRepository::producerOf()` (golden : `productRepositoryOnGoldenSde`), ou `Intermediate::$quantityProduced` / runs du plan brut |
| `ReadScopeMemory` | une seule lecture du plan brut et du plan net par requête | `new ReadScopeMemory()` réel |
| `IndustryProjectService` stubé (tests unitaires des lecteurs) | `planOf` déjà stubé ; `planWithIntermediateStockOf` jamais appelé tant qu'aucun intermédiaire n'a de stock externe (R8) | à configurer seulement dans les nouveaux tests ; un appel inattendu sur un stub non configuré doit faire échouer le test, pas donner « aucune réduction » |
| `ProjectStockNetting` (stub) | lecteurs testés sans planificateur | stub renvoyant « aucune réduction » dans les harnais existants |

## Où écrire les tests rouges

1. Exemples 1-11 : un test par ligne, par exemple `tests/Unit/Service/Industry/Project/ContainerIntermediateStockNettingTest.php`. Golden : `buildBom`, puis `ProjectContainerFulfillment` réel (container stubé), puis `requiredOf` / `runsOf` / `fulfilledOf` / `remainingOf` sur les lignes FA, HFB, Scandium et Vanadium. Assertion de garde : la BOM persistée est inchangée (runs FA toujours 5).
2. Calcul pur : répartition sur deux lignes d'un même type (R5 : la plus petite d'abord, plancher des runs lancés), feuille d'invention non touchée (R6), sur des `Plan` construits à la main.
3. Lecteurs, un test chacun : `ProjectBomProvider` (`runs`, `requiredQuantity`, `estimatedTotal`, `unclaimedQuantity` nets), `ProjectCockpitInputFactory` (`CockpitBomLine`), `LaunchJobActions` (FA couvert : aucune action ; partiel : runs nets − comptés), `MaterialsToSourceFactory` (reste net, sans changer son code).
4. R8 : container illisible, plan net qui lève une `\RuntimeException`, aucun stock externe (le plan net n'est jamais demandé : mock `expects(never())`).

## Tests existants qui cassent

| Test | Raison | Correction en phase rouge |
|---|---|---|
| `ProjectContainerFulfillmentTest` (10 constructions) | nouvel argument du constructeur | passer un stub « aucune réduction » ; aucune assertion modifiée |
| `ProjectBomProviderTest::containerFulfillmentOf` (l. 966) | idem | idem |
| `ProjectCockpitProviderTest` (l. 305) | idem | idem |
| `ProjectChainProviderTest` (l. 552) | idem | idem |
| `Overview/BuildsOverviewReadGraph` (l. 317, 380) | constructeurs de `ProjectContainerFulfillment` et de `LaunchJobActions` | passer le service réel câblé sur le `$projectService` stubé (l. 287) ou un stub ; garder les compteurs de lecture |
| `Action/LaunchJobActionsTest` | nouvel argument `ProjectContainerFulfillment` | passer un `ProjectContainerFulfillment` sans container (`'no_container_name'`) |

Aucune assertion métier contredite attendue. Les lignes `component` couvertes de `ProjectBomProviderTest` (l. 458, 470) et de `ProjectLineFulfillmentsComponentJobTest` gardent leurs valeurs : le requis net d'une ligne couverte reste sa demande, et sans plan il n'y a pas de réduction.

## À surveiller (vert attendu, à confirmer en lançant les suites)

- `OverviewReadCountsTest`, `UserActionReaderOfProjectReadCountsTest` : nombre de lectures `plans` par projet. Le pré-contrôle R8 ne doit charger aucun plan si aucune ligne `component` n'a de stock dans le container (ni de consommation). Sinon, le plan brut passe par la mémoire partagée, sans second `planOf`.
- `GroupProjectReadApiTest` (fonctionnel, BOM) : le container ne contient aucun intermédiaire (Tritanium, Morphite, Nocxium), donc pas de réduction.
- `IntermediateStockBomTest`, `GroupIntermediateClaimFlowTest`, `GroupIndustryBomGoldenCharacterizationTest` : `buildBom` inchangé.
- `ProjectMaterialSourcingProviderTest`, `SourceMaterialActionsTest`, `ChainMaterialSupplyTest`, `ProjectChainBuilderTest` : construisent `ProjectLineFulfillments` sans réduction, donc inchangés.

## Questions de spec ouvertes

- D8 : quantités par station et Transport restent bruts (`StationQuantityCalculator` modifié par #1721, PR non fusionnée). Issue de suite à créer, sinon la BOM et l'onglet Transport divergent.
- Coût : un second plan par requête quand un intermédiaire a du stock externe (BOM, cockpit, sourcing, chaîne, actions placées de chaque projet ouvert). À mesurer en revue sur le golden Nomad (`nomad-1run-me10-no-structure.ravworks.json`).
- Lignes de copie (BPC) et d'invention d'un intermédiaire couvert : restent dimensionnées sur les runs persistés (#1719, #1720).
