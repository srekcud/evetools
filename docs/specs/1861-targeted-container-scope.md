# #1861: the container scope reads only what it names

## Measured (local, 24,168 synthetic corporation assets, 4 active projects, warm median)

| Endpoint | 168 assets | 24,168 assets | Full hangar reads |
|---|---|---|---|
| BOM of a project with linked jobs | 224 to 371 ms | 925 to 1112 ms | 1 |
| place-actions | 396 ms | 474 ms | 0 |
| overview | 478 ms | 497 ms | 0 |

Only the BOM is confirmed. Place actions and overview stay below the 30 % threshold and are out of scope.

## Rules

1. `ProjectContainerService::containerScopeOf` never loads the whole corporation hangar.
2. It returns the project containers, their contents and parents, plus the assets the caller asks for by item id.
3. An asked asset is returned only if the project owner can see it: a visible division flag, on the asset or on a parent at most `CachedAssetRepository::MAX_CONTAINER_DEPTH` levels up.
4. `containerItemIds`, `unknownReason` and `missingContainerNames` are unchanged.
5. Job locations in the BOM and in the chain are identical to before.

## Out of scope

`BlueprintStationLocator`, `PersonalStockReader`, `ProjectStationMigration` and the asset pages still read the whole hangar.
