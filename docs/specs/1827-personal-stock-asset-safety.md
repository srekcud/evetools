# 1827 - Asset Safety hors du stock perso lu par l'industrie

## Contexte

Les objets en Asset Safety sont comptés comme stock perso prêt à transporter. Ils ne sont pas utilisables sans livraison Asset Safety.

## Règles

- R1. Le stock perso lu par `PersonalStockReader` exclut tout asset perso dont `location_flag = AssetSafety`.
- R2. Il exclut aussi tout asset perso rangé, directement ou indirectement, dans un tel asset (chaîne `location_type = item`, `location_id` = `item_id` du parent, assets perso du même utilisateur, profondeur `CachedAssetRepository::MAX_CONTAINER_DEPTH`).
- R3. Les quantités par type et la ventilation par lieu suivent la même exclusion.
- R4. Valeur nette (`NetWorthCalculator`) et `OreSaleService` sont inchangés : ils comptent encore l'Asset Safety.

## Interface

- `getAggregatedQuantitiesByUser(User $user, bool $excludeAssetSafety = false)` : `PersonalStockReader` passe `true`.
- `getQuantitiesByUserWithLocations(User $user)` exclut toujours (seul appelant : `PersonalStockReader`).

## Exemples

Un utilisateur, type Tritanium :

| Asset | flag | quantité | stock perso | valeur nette |
|---|---|---|---|---|
| hangar en station | Hangar | 100 | compté | compté |
| wrap (autre type) | AssetSafety | 1 | exclu | compté |
| dans le wrap | Unlocked | 200 | exclu | compté |
| dans un container du wrap | Unlocked | 40 | exclu | compté |
| vrac posé en Asset Safety | AssetSafety | 7 | exclu | compté |
| dans un container du hangar | Unlocked | 5 | compté | compté |

Stock perso : 105. Valeur nette : 352.

## Cas limites

- Un flag `NULL` n'est pas Asset Safety : l'asset reste compté.
- Les assets d'un autre utilisateur n'ont aucun effet.

## Hors périmètre

Containers de stock perso (assets de corporation), affichage de l'inventaire, résolution de la station d'un container (#1828).
