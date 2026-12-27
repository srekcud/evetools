# 1828 - Station d'un container dans le stock perso

## Contexte

Un article rangé dans un container, un wrap ou un vaisseau perso a pour `location_id` l'`item_id` du contenant. Le départ de transport affiche un accès inconnu, sans système, et le transfert ne peut pas être déclaré.

## Règles

- R1. `getQuantitiesByUserWithLocations` rattache chaque asset au lieu racine : on remonte la chaîne tant que `location_type = item` et que le parent est un asset perso du même utilisateur, jusqu'à `CachedAssetRepository::MAX_CONTAINER_DEPTH` niveaux.
- R2. La ligne porte le `location_id`, le `location_name` et le `solar_system_name` de l'asset le plus haut de la chaîne (le nom de la station, sans le nom du container).
- R3. Les quantités d'un même type au même lieu racine sont additionnées (en vrac et en containers).
- R4. Un asset dont le parent n'est pas dans ses assets (objet posé directement dans une structure, `location_type = item`) garde son `location_id`.
- R5. L'exclusion Asset Safety de #1827 et les totaux par type sont inchangés.
- R6. Une seule définition d'un id de structure : `PurchaseOriginResolver` utilise `StructureIds::isStructure` ; son seuil privé `1_000_000_000` disparaît.

## Exemples

| Asset | location | quantité | lieu racine |
|---|---|---|---|
| Tritanium en hangar | station NPC S | 100 | S |
| container C | station NPC S | 1 | S |
| Tritanium dans C | item C | 5 | S |
| sous-container D dans C | item C | 1 | S |
| Tritanium dans D | item D | 7 | S |
| Tritanium posé dans une structure T hors liste d'assets | item T | 3 | T |

Tritanium : S = 112, T = 3, total 115.

## Cas limites

- Chaîne plus profonde que la borne, ou cycle : l'asset reste compté, au plus haut ancêtre atteint ; aucune boucle.
- Un parent appartenant à un autre utilisateur n'est pas suivi.

## Tests existants contredits

`tests/Unit/Service/Industry/Project/Courier/PurchaseOriginResolverTest.php` : frontière à 1e9, devient `StructureIds::FIRST_STRUCTURE_ID`.

## Hors périmètre

`AssetsService` (même valeur 1e12, inchangé), `userHasPersonalAssetAtLocation`, containers de corporation.
