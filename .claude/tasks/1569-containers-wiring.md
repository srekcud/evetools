# #1569 lot 2 — note de câblage (lecture ciblée des containers, scope par requête)

Spec : `docs/specs/1569-project-containers-read.md`. Code de référence : `49fc0e43e`. Une migration (index partiel), aucun endpoint changé.

## Classes et signatures

| Règle | Classe | Changement |
|---|---|---|
| R1 | `ProjectWorkStationsProvider`, `ProjectSourcingDecisionsProvider`, `ProjectTransportLegsProvider`, `ProjectStationQuantitiesProvider` (`src/State/Provider/Industry/Project/`) | injectent `ReadScopeMemory $memory` ; `provide()` = `return $this->memory->within(fn () => $this->read($uriVariables, $context));` (modèle `ProjectOverviewCollectionProvider.php:45`) |
| R8 | `CachedAssetRepository` | `findCorporationAssetsNamed(int $corporationId, list<string> $nameKeys): list<CachedAsset>` : `corporation_id`, `is_corporation_asset = true`, `item_name IS NOT NULL`, `LOWER(BTRIM(item_name, E' \t\n\r\x0B')) IN (:keys)` (DQL ne connaît pas `BTRIM` à deux arguments : requête native + `ResultSetMappingBuilder`, ou fonction DQL ; la forme est au choix du vert, l'expression doit être exactement celle de l'index) ; `[]` sans requête si `$nameKeys` vide |
| R3 | `CachedAssetRepository::findContentsOfContainers(int $corporationId, array $containerItemIds, int $maxDepth = self::MAX_CONTAINER_DEPTH)` | boucle `$depth < $maxDepth` ; `MAX_CONTAINER_DEPTH` devient `public` (le finder calcule la profondeur restante) |
| R2, R3, R7 | `VisibleCorporationAssetsFinder` | `findVisibleNamedContainers(int $corporationId, list<string> $containerNames, User $viewer): list<CachedAsset>` : divisions = `divisionsVisibleTo($viewer)` (visibilité absente ou vide : `[]`), mémoire `ReadScopeMemory` namespace `visible-corporation-named-containers`, clé `corp|clés triées uniques|spl_object_id(viewer)` ; `findNamedContainersInDivisions(int $corporationId, list<string> $containerNames, list<int> $divisionNumbers): list<CachedAsset>` (non mémorisée) = le sous-ensemble nommé (voir algorithme) |
| R2 | `ProjectContainerReadings::readAvailable` (`:83`) | `findVisibleNamedContainers($corporationId, array_map(fn ($c) => $c->getName(), $containers), $owner)` au lieu de `findVisibleAssets` ; le reste (`assetsByNameKey`, `AssetStations`, `contentsOf`) inchangé |
| R2 | `ProjectContainerService::containerStockOf` (`:208`), `verifyContainer` (`:86`) | `findVisibleNamedContainers($corporationId, $containerNames, $owner)` ; `walkNamedContainers` et `stockStationsByType` inchangés |
| R6 | `ProjectContainerService::isNamedInAHiddenDivision` (`:344`) | `findNamedContainersInDivisions($corporationId, $containerNames, $hiddenDivisions)` puis même test de clé ; plus de `findByCorporationAndDivisions` ni de `findContentsOfContainers` ici. Le service garde ses dépendances (constructeur inchangé) |
| R8 | `migrations/Version2026122...php` | `CREATE INDEX idx_cached_assets_corporation_item_name_key ON cached_assets (corporation_id, LOWER(BTRIM(item_name, E' \t\n\r\x0B'))) WHERE item_name IS NOT NULL` ; `down` : `DROP INDEX` ; rien dans le mapping (précédent `Version20261008090000`) |

`containerScopeOf` (`:166`) garde `findVisibleAssets` (hors périmètre, D1).

### Algorithme de `findNamedContainersInDivisions`

1. `$keys` = clés `IndustryProjectContainer::keyOf` uniques ; `[]` → `[]`. `$flags` = `CorpSAG{N}` des divisions ; `[]` → `[]`.
2. `$named` = `findCorporationAssetsNamed($corp, $keys)` filtrés en PHP par `isset($keys[keyOf(itemName)])`.
3. Remontée par niveaux (au plus `MAX_CONTAINER_DEPTH`) : pour chaque candidat, `k` = 0 ; s'il porte un flag de `$flags`, il est visible à la profondeur `k` ; sinon, si `locationType === 'item'` et `k < MAX`, on lit son parent (un `findCorporationByItemIds` groupé par niveau pour tous les candidats en attente), `k++` ; parent absent ou `locationType` ≠ `item` : non visible. Garder les parents traversés jusqu'à l'objet de hangar trouvé (chaîne pour `AssetStations::topOf`).
4. Contenu : pour chaque profondeur `k` distincte des nommés visibles, `findContentsOfContainers($corp, $ids, MAX - k)`.
5. Retour : nommés visibles + chaînes + contenus, dédoublonnés par `itemId`.

Requêtes d'une lecture : 1 nommée + 0 remontée pour un container rangé au hangar (1 par niveau sinon) + 1 par niveau de contenu non vide + 1 niveau vide final ; `AssetStations` ajoute ses 1 ou 2 lectures par `item_id` comme aujourd'hui.

## Appelants touchés

- `ProjectContainerReadings` : `ProjectStationQuantities`, `ProjectHaulLegs`, `StationTransferDeclarer`, `ProjectContainerReadingsProvider`, `ProjectStationTransfersProvider`, `ProjectStationTransferItemProvider`, `DeclareStationTransferProcessor`, `ArriveStationTransferProcessor` : aucune signature changée.
- `containerStockOf` : `ProjectContainerFulfillment` (cockpit, BOM, sourcing matériaux, chaîne, actions, achats à amener, stock non réclamé), `ContainerDeliveryConfirmer` (sync d'actifs, achats), `IntermediateStockProposer`, `T2BlueprintCopyProposer` (n'emploie `contentItemIds` que comme ensemble) : aucune signature changée.
- `verifyContainer` : `ContainerVerificationProvider`.
- `findContentsOfContainers` : `VisibleCorporationAssetsFinder::readVisibleAssets` (défaut, inchangé).

## Coutures de test et doubles existants

- Harnais à compléter d'un stub `findCorporationAssetsNamed` (même callback sur leur tableau d'actifs : `corporationId`, `isCorporationAsset`, clé de nom) ; leurs callbacks `findContentsOfContainers` reçoivent un 3e argument `maxDepth` (ignoré sans erreur par PHP, mais E11 demande de le respecter dans `BuildsProjectContainerAssetCache` et `ProjectContainerServiceTest`) :
  - `tests/Unit/Service/Industry/Project/BuildsProjectContainerAssetCache.php` (l. 71-100 ; `ProjectContainerReadingsTest` 43 tests, `UnlocatedContainerHaulLegsTest` 8)
  - `tests/Unit/Service/Industry/Project/ProjectContainerServiceTest.php` (l. 102-120), `ProjectContainerServiceStockStationsTest.php` (l. 56-70), `ProjectContainerServiceContainerStockTest.php` (l. 45-60)
  - `tests/Unit/Service/Industry/Stock/StagesCorporationAssets.php` (l. 51-70 ; via `IntermediateStockProposerByStationTest`, `IntermediateStockProposerPersonalStockContainersTest`)
  - `tests/Unit/Service/Industry/Project/Overview/BuildsOverviewReadGraph.php` (l. 245-265) : le nouveau stub incrémente aussi `$this->reads['assets']`
- `findCorporationByItemIds` est déjà stubbé dans ces harnais (remontée de parents gratuite).
- `ProjectHaulLegsTest` et `ProjectHaulLegsAccessReadTest` stubbent `VisibleCorporationAssetsFinder` et `ProjectContainerService` : le stub de `findVisibleNamedContainers` rend `[]`, comme `findVisibleAssets` aujourd'hui. Rien à changer.
- Comptes SQL : trait `tests/Integration/RecordsSqlQueries` (`sqlExecutedDuring`, `queriesMatching`), modèle `tests/Functional/Api/Industry/Project/ProjectReadCollectionsQueryCountApiTest.php`. Compter les requêtes `cached_assets` contenant `btrim` (nommée) et celles filtrées sur `location_flag IN` (hangar).
- Entités hydratées (E1) : `$em->clear()` puis, après la lecture, `count($em->getUnitOfWork()->getIdentityMap()[CachedAsset::class] ?? [])`.

Sites de stub (`grep -rn "createStub(<Classe>::class" tests`) : `CachedAssetRepository` 41 (+17 `createMock`), dont 7 harnais à compléter ci-dessus ; `VisibleCorporationAssetsFinder` 5 (+1 mock, 11 `new`), aucun à changer ; `ProjectContainerService` 19, aucun à changer ; `ProjectContainerReadings` 0 (5 `new`) ; `ReadScopeMemory` 0 (70 `new`).

## Tests à écrire

| Test | Exemples |
|---|---|
| `tests/Integration/Repository/CachedAssetRepositoryNamedAssetsTest` | clé insensible à la casse et aux espaces de bord (E9) ; actif perso et autre corporation exclus (E10) ; `maxDepth` borne `findContentsOfContainers` ; plan de la requête nommée sur `idx_cached_assets_corporation_item_name_key` (`EXPLAIN`, l'index existe en base de test) |
| `tests/Unit/Service/Assets/VisibleCorporationAssetsFinderNamedContainersTest` | container au hangar : 0 remontée ; container au niveau 1 : 1 remontée, contenu jusqu'au niveau 5 et pas 6 (E11) ; division masquée : `[]` ; flag hors `CorpSAG` : `[]` ; mémoire : 2 appels dans `within()` avec noms dans un autre ordre et une autre casse = 1 lecture, hors scope = 2 ; deux lecteurs = 2 lectures |
| `tests/Unit/Service/Industry/Project/ProjectContainerNamedReadCharacterizationTest` | E1, E2, E7, E8, E12 : mêmes `ProjectContainerReading`, `ProjectContainerStock`, `stockStations` que la lecture du hangar entier sur le même jeu (harnais `BuildsProjectContainerAssetCache`) ; `findByCorporationAndDivisions` jamais appelé |
| `tests/Functional/Api/Industry/Project/ProjectContainersReadQueryCountApiTest` | E3, E5 (station-quantities), E6 (overview à 2 propriétaires) : nombres de requêtes nommées et de hangar ; E1 : entités hydratées sur 10 000 actifs |
| `tests/Unit/State/Provider/Industry/Project/PerProjectReadScopeTest` | R1 : pour chacun des 4 providers, une mémoire posée pendant `provide()` est visible d'un second appel dans la même requête et vidée après (double de `ReadScopeMemory` réel, service lu deux fois) ; une exception du provider vide le scope |

E13 : `ProjectStationQuantitiesApiTest`, `ProjectTransportLegsApiTest`, `ProjectWorkStationsApiTest`, `ProjectSourcingDecisionsApiTest`, `ProjectOverviewApiTest`, `ProjectContainerReadingsApiTest`, tests de vérification de container restent verts sans modification.

## Mesure après

Harnais du rapport (`var/measure/` du checkout principal, gitignoré) : jeux S0 et S1 (52,7 k actifs), médiane de 3, cinq endpoints ; attendu S1 ≈ S0 pour `station-quantities`, `transport-legs`, `overview`.

## Doc

`docs/modules/industry.md` : lignes `ProjectContainerReadings` / `ProjectContainerService` (lecture ciblée par nom, `findVisibleNamedContainers`) et providers par projet (scope de lecture). Glossaire : rien. Rappel déploiement : la migration crée l'index en prod (`make db-migrate`), sans commande à relancer.
