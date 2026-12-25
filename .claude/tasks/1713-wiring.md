# #1713 — Câblage (lecture par station d'un container sans lieu)

Spec : `docs/specs/1713-unlocated-container-read-by-station.md`.

## Dépendances de l'implémentation cible

| Dépendance | Rôle | Fourniture dans le harnais |
|---|---|---|
| `ProjectContainerReadings::byStation()` (nouvelle) | R1-R7 | réelle, dans `tests/Unit/Service/Industry/Project/ProjectContainerReadingsTest.php` (son `setUp` construit déjà le service réel) |
| `ProjectContainerStations` (nouvel argument du constructeur de `ProjectContainerReadings`) | stations du plan pour R6, lue seulement si R6 peut s'appliquer | réelle via le trait `BuildsProjectContainerStations::stationsOf($ownerStructures, $plannedStructureIds)` (`tests/Unit/Service/Industry/Project/BuildsProjectContainerStations.php`) |
| `AssetStations` | station de chaque asset de même nom (R3/R4) | réelle ; le stub `CachedAssetRepository::findCorporationByItemIds` du `setUp` résout déjà les bureaux ; helpers `cacheOffice()`, `cacheStructure()`, `cacheContainer()`, `cacheItem()`, `relocate()` ; bureau non mis en cache = station non résolue (cas 5) |
| `VisibleCorporationAssetsFinder`, `ProjectContainerService` | assets visibles, indisponibilité, `notFoundReasonOf`, `contentsOfContainers` | réels dans `ProjectContainerReadingsTest` (déjà câblés : visibilité, director, `assetsSyncedAt`) |
| `ProjectContainerReading` (VO) | inchangé (`known`/`unknown`, `locationId` nullable) | réel |
| `StationQuantityCalculator` | inchangé (R8) ; transforme les lectures par station en `TypeStationQuantities` | réel, `new StationQuantityCalculator()` ; fabriques de lignes de BOM de `StationQuantityCalculatorTest` |
| `HaulLegsBuilder` | étapes B → A (cas 1-3) | réel ; harnais de `HaulLegsBuilderTest` (construction de `HaulReadings` avec `TypeStationQuantities`, places, accès) |
| `ProjectStationQuantities`, `ProjectHaulLegs` | appellent `byStation` (R9) | `ProjectHaulLegsTest` / `ProjectHaulLegsAccessReadTest` stubent `StationQuantitiesSource` ; `BuildsOverviewReadGraph` câble `ProjectStationQuantities` réel |
| `ProjectStationTransfers` + `StationTransferDeclarer`, providers/processors de transferts | lisent `byStation` (R9, cas 12) | `StationTransfersApiTest` (fonctionnel) ; pas de test unitaire de `StationTransferDeclarer` |
| Front : `fr.json` / `en.json`, clé `groupIndustry.flow.unknownReasons.container_location_unknown` | texte R10 | les specs front lisent le texte via `messageOf(locale, clé)` : aucune assertion de texte en dur à changer |

## Où écrire les tests rouges

1. `ProjectContainerReadingsTest` : une méthode par ligne `byStation` du tableau (cas 1, 4-11), plus « `of()` du cas 1 rend toujours une lecture sans lieu de 80 ». Projet avec container sans lieu : `new IndustryProjectContainer($project, $name)` sans `locateAt`, comme `testContainerWithoutLocationIsReadByNameWhateverTheStation`.
2. Cas 1-3 de bout en bout (lectures → quantités → étapes) : un test de composition dans `tests/Unit/Service/Industry/Project/Haul/` qui passe la sortie de `byStation` à `StationQuantityCalculator::compute` puis à `HaulLegsBuilder::build`, en réutilisant les fabriques de `HaulLegsBuilderTest` (ou un test par étage si la composition est trop lourde : `StationQuantityCalculatorTest` avec des lectures `known` localisées A/B/C, puis `HaulLegsBuilderTest` avec les `TypeStationQuantities` attendues ; ces deux étages passent déjà au vert aujourd'hui, seul l'étage `byStation` est rouge).
3. R9 : appel de `byStation` par les appelants, prouvé par le cas 12 et par un test fonctionnel `ProjectStationQuantitiesApiTest` ou `ProjectTransportLegsApiTest` avec director et assets corporation en cache ; à défaut (fixtures lourdes), vérifié en revue.
4. R10 : pas de test (texte i18n seul).

## Tests existants qui cassent

| Test | Raison | Correction attendue en phase rouge |
|---|---|---|
| `ProjectContainerReadingsTest::setUp` (l. 103) | constructeur de `ProjectContainerReadings` + `ProjectContainerStations` | passer `stationsOf([...])` ; aucune assertion modifiée |
| `Haul/ProjectHaulLegsTest` (l. 224) | même constructeur | passer `ProjectContainerStations` déjà construit l. 225 |
| `Haul/ProjectHaulLegsAccessReadTest` (l. 188) | même constructeur | idem, instance l. 189 |
| `Overview/BuildsOverviewReadGraph` (l. 391) | même constructeur, utilisé par `OverviewResultsCharacterizationTest`, `OverviewReadCountsTest`, `UserActionReaderOfProjectReadCountsTest` | passer l'instance de la l. 392 |

## À surveiller (vert attendu, à confirmer en lançant les suites)

- `StationQuantityCalculatorTest` (3 tests `container_location_unknown`) : calculateur inchangé.
- `ProjectTransportLegsApiTest`, `StationTransfersApiTest`, `ProjectStationQuantitiesApiTest` : trait `BuildsIshtarGroupProject`, container sans lieu sans director ni assets → lecture `unknown` sans lieu inchangée (cas 7).
- `OverviewResultsCharacterizationTest` : container sans lieu « Build 1542 » avec un asset dans le bureau `OFFICE_ITEM_ID` ; si le stub `findCorporationByItemIds` résout ce bureau, la lecture devient localisée et le flux de l'aperçu peut changer. Lancer la suite Overview dès le câblage ; un écart = conséquence voulue de R3/R6, à noter avec sa raison, pas à « corriger ».
- `OverviewReadCountsTest` : `byStation` réutilise les assets visibles déjà lus (compteur `assets` inchangé) ; `ProjectContainerStations::of` relit `findByUser` (compteur `planStructureConfigs`, asserté à 0 seulement dans un cas sans lecture).

## Questions de spec ouvertes

Aucune bloquante. Ordre des lectures de `byStation` non significatif pour les appelants ; pour les tests, ordre proposé : `locationId` croissant, `null` en dernier.
