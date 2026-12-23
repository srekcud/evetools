# #1569 — note de câblage

Spec : `docs/specs/1569-production-plan-cache.md`. Aucune migration, aucun pool de cache, aucun endpoint changé.

## Classes et signatures

| Règle | Classe | Changement |
|---|---|---|
| R1 | `App\Industry\Infrastructure\Sde\SdeRigCategories` | `implements RigCategories, ResetInterface` ; tableau `categoriesByTypeAndActivity` (clé `activity->name.':'.typeId`) ; `reset()` vide ce tableau et `categoriesByGroup`. Une exception (`UnexpectedValueException`) n'est pas retenue. Autoconfiguré : `kernel.reset` sans ligne YAML. Infrastructure peut dépendre de Vendor (deptrac) |
| R2 | nouveau `App\Industry\Application\StructureCostMemory` (classe PHP pure, pas de `ResetInterface` : Application ne dépend que du Domain) | `materialCostOf(string $key, \Closure(): Cost $compute): Cost`, `estimatedItemValueOf(string $key, \Closure(): EstimatedItemValue $compute): EstimatedItemValue` |
| R2 | `StructureTotalCostComparator::breakdownOf(..., bool $alphaClone, ?StructureCostMemory $memory = null)` | sans mémoire : inchangé. Avec : clé matières `productTypeId:activity:runs:multiplier` (multiplicateur = valeur du `Multiplier` de `ProductionStructure::materialMultiplierFor`, formatée exactement, `sprintf('%.17g')`), clé EIV `productTypeId:activity:runs` |
| R2 | `WorkStationAdvisor::advise` | crée `new StructureCostMemory()` au début de l'appel, la passe à `installationAndMaterialCostOf` → `breakdownOf`. Constructeur inchangé |
| R3 | interface `StructureAccess\CharacterStructureAccess` | ajoute `proofsOf(list<Character> $characters): CharacterStructureProofs` (déjà implémentée par `CharacterStructureAccessReader`) |
| R3 | `Haul\ProjectHaulLegs::accessOf` | `$proofs = $this->structureAccess->proofsOf($characters)` une fois (pas d'appel si aucun personnage) ; par lieu : `StructureIds::isStructure($locationId) ? $proofs->statusOf(...) : Granted` |
| R4 | `IndustryProjectParticipantRepository::loadBomLineCollections(array $projects, list<string> $collections = ['jobMatches', 'marks'])` | ne requête que les lignes dont la collection n'est pas initialisée (`PersistentCollection::isInitialized`) ; aucune requête si toutes le sont |
| R4 | `ProjectWorkStationsProvider` | injecte le dépôt ; avant `lockOf` : `loadBomLineCollections([$project], ['jobMatches', 'purchases'])` |
| R4 | `ProjectStationQuantitiesProvider` | idem avec `['jobMatches']` avant `stationQuantities->of` |
| R4 | `ProjectTransportLegsProvider` | idem avec `['jobMatches', 'purchases']` avant `haulLegs->of` |

Rien dans `IndustryProjectService`, `ProjectJobMaterialNeedsLoader`, `DeliveredSourcingPlanner`, `ProjectOverviewCollectionProvider` (D3 : pas de nouvelle mémoire de plan).

## Appelants touchés

- `breakdownOf` / `totalCostOf` : `WorkStationAdvisor` (avec mémoire) ; `PlanStructureComparator`, `StructureSelector`, `ResearchProfitability` : sans mémoire, inchangés.
- `CharacterStructureAccess` : `ProjectHaulLegs`, `FactoryStations` (n'appelle que `statusOf`, stub de `FactoryStationsTest` inchangé).
- `loadBomLineCollections` : `ProjectOverviewCollectionProvider` (défaut, comportement inchangé).

## Coutures de test

- `SdeRigCategories` : stubs des trois dépôts déjà utilisés par `SdeRigCategoriesTest` (`findBlueprintForProduct`, `find`) avec `expects(self::exactly(n))`.
- `WorkStationAdvisor` : doubles de `tests/Unit/Industry/Application/Double/` (`WorkStationAdvisorScenario`) ; `RecordingMarketPrices` (existe, `$requests`) autour d'`InMemoryMarketPrices`, et un `RecordingAdjustedPrices` à écrire sur le même modèle autour d'`InMemoryAdjustedPrices` ; structures construites comme dans `WorkStationAdvisorTest` (même type et mêmes rigs, sécurités différentes pour le cas limite).
- `ProjectHaulLegs` : `ProjectHaulLegsTest::haulLegs` (l. 210-213) remplace le stub `statusOf` par `proofsOf` renvoyant un `CharacterStructureProofs` construit à la main (lignes `CharacterStructureAccess` `Granted` ; personnages avec identifiant, cf. commit 417d2340c).
- Comptes de requêtes : trait `tests/Integration/RecordsSqlQueries` (`sqlExecutedDuring`, `queriesMatching`), modèle `ProjectOverviewQueryCountApiTest` ; ne compter que `industry_project_job_matches` et `industry_project_purchases` (en test, `BlueprintCatalog` est l'adaptateur SDE brut, les comptes SDE ne valent pas la prod).

## Tests à écrire

| Test | Exemples |
|---|---|
| `tests/Unit/Industry/Infrastructure/Sde/SdeRigCategoriesMemoryTest` | E1, E2, E3 ; réaction sans formule : exception à chaque appel |
| `tests/Unit/Industry/Application/StructureTotalCostComparatorMemoryTest` | même `StructureCostBreakdown` avec et sans mémoire ; structure sans système : matières mémorisées, installation et transport inconnus |
| `tests/Unit/Industry/Application/WorkStationAdvisorCostMemoryTest` | E4, E5 ; mêmes `WorkTypeAdvice` qu'un advisor sans partage ; deux sécurités = deux calculs ; deux appels d'`advise` = deux calculs |
| `tests/Unit/Service/Industry/Project/Haul/ProjectHaulLegsAccessReadTest` | E6 (`proofsOf` une fois, station NPC `Granted` sans preuve) ; lecteur sans personnage : `proofsOf` jamais appelé |
| `tests/Integration/Repository/IndustryProjectParticipantRepositoryBomLineCollectionsTest` | défaut 2 requêtes ; `['purchases']` 1 ; collections déjà initialisées : 0 |
| `tests/Functional/Api/Industry/Project/ProjectReadCollectionsQueryCountApiTest` | E7, E8, E9 |

E10 : `ProjectWorkStationsApiTest`, `ProjectSourcingDecisionsApiTest`, `ProjectStationQuantitiesApiTest`, `ProjectTransportLegsApiTest`, tests de l'aperçu restent verts sans modification.

## Mesure après

Harnais `var/measure/MeasurePlanTest.php` + `var/measure/phpunit.xml` (copier dans le worktree vert, hors git) : `TEST_TOKEN=n1569 .claude/scripts/wt-php.sh <wt> integration -d memory_limit=-1 vendor/bin/phpunit -c var/measure/phpunit.xml --filter MeasurePlanTest`, base copie de `eve_app` migrée (supprimée après ce lot, à recréer). Avant (charge ~15) : overview 944 ms / 1 123 req., work-stations 2 017 / 3 108, sourcing 596 / 925, transport 1 166 / 2 191, station-quantities 386 / 922.

## Doc

`docs/modules/industry.md` : lignes `WorkStationAdvisor` (mémoire de coût par appel), `ProjectHaulLegs` (route transport-legs : preuves d'accès en une lecture) ; glossaire : rien (« mémoire de recettes » est un terme voisin, ne pas réutiliser pour `StructureCostMemory`).
