# #1721 — Les lignes de copie et d'invention apportent leur demande aux quantités par station

Circuit `m`, mode nuit : questions tranchées sur la recommandation (section Décisions). Remplace la phrase « Les lignes de job `blueprint` (copie, invention) n'apportent pas de besoin » de #1294 R3. Base : branche de #1713 (`ProjectContainerReadings::byStation`).

## Contexte

`StationQuantityCalculator` ne construit la demande que des lignes de job `component` et `final` (`JOB_GROUPS`, l. 19, filtre l. 110). Les besoins par ligne viennent de `JobMaterialNeedsMapper::map`, qui ne connaît que les jobs du plan (fabrication, réaction). Sur un projet T2, datacores et décrypteur sont des lignes matières sans station de demande, et aucun blueprint (BPO à copier, BPC T1 copié, BPC T2 inventé) n'a d'entrée : les lignes de copie et d'invention portent le `typeId` du produit, pas celui du blueprint. Ni « Sur place », ni le flux par station, ni le Transport ne les routent.

Preuves vérifiées (`git log -S JOB_GROUPS` : seul 7c045ce5c, #1294, exclusion voulue ; aucun correctif depuis) :

| Preuve de l'issue | Verdict |
|---|---|
| `JOB_GROUPS = ['component', 'final']`, lignes `blueprint` ignorées | Vraie |
| Datacores et décrypteurs absents des quantités par station | Vraie en partie : ils ont une entrée (lignes matières) mais aucune demande, donc aucune station hors stock lu ; les BPC n'ont aucune entrée |
| 2 × 1 024 datacores, 16 décrypteurs | Donnée d'un projet joueur, non vérifiable ici |
| « Invention planifiée à la station A » | Fausse aujourd'hui : une ligne d'invention a toujours `plannedStructureId = null` (`IndustryProjectService::replaceT2BlueprintCopiesByInventions`) ; seules les copies prennent la station du type de travail `blueprints`. Le test se pose au niveau du calculateur |

## Règles

R1. **Station d'une ligne blueprint.** Même règle que #1294 R2 : `plannedStructureId` → `locationId` de la configuration du propriétaire ; sinon station non résolue (`station_unresolved`). Une ligne d'invention tombait donc en station non résolue (D1) ; depuis #1720 elle reçoit la structure prévue des copies.

R2. **Ligne de copie.** Demande à sa station 1 BPO du blueprint copié (`typeId` du blueprint qui fabrique le produit de la ligne). Un BPO par type de blueprint et par station, quel que soit le nombre de lignes de copie. Le BPO n'est jamais consommé (`consumed = 0`, job démarré ou non).

R3. **Ligne d'invention** (runs = tentatives, recette `InventionCatalog::inventionOf(produit, relique choisie)`, décrypteur choisi du produit). Demande à sa station : chaque datacore × tentatives ; le décrypteur × tentatives s'il y en a un ; la source : relique × tentatives (#1473), sinon les BPC T1 copiés (R4).

R4. **BPC copiés.** Les lignes de copie d'un produit T1 source d'une ligne d'invention du projet alimentent l'invention : leur nombre (un BPC par ligne) est demandé, au `typeId` du blueprint T1, à la station de la ligne d'invention de ce T1 qui a le plus de tentatives (égalité : plus petit id). Les autres lignes de copie d'un produit alimentent sa fabrication : leur nombre est demandé, au `typeId` du blueprint du produit, à la station de la ligne de fabrication de ce produit qui a le plus de runs (égalité : plus petit id).

R5. **BPC inventés.** Pour chaque produit P inventé (une seule demande par produit, quel que soit le nombre de ses lignes d'invention, pour ne pas compter deux fois) : `⌈runs à inventer / runs d'un BPC inventé⌉` BPC, au `typeId` du blueprint T2 de P, demandés à la station de la ligne de fabrication de P qui a le plus de runs (égalité : plus petit id). Runs à inventer = runs de fabrication de P − `min(runs de BPC T2 déclarés, runs de fabrication)` ; runs d'un BPC inventé = runs de base de la recette modifiés par le décrypteur (`InventionOutcome`).

R6. **Consommé.** Datacores, décrypteur, relique et BPC T1 : formule de #1294 R4 appliquée aux runs démarrées de la ligne d'invention. BPC consommés par une fabrication (R4 dernière phrase, R5) : même formule sur les runs démarrées de la ligne de fabrication qui porte la demande. BPO : jamais (R2).

R7. **Agrégation.** Ces demandes s'ajoutent au `needed` du type à la station, comme les autres (#1294 R3) : un même `typeId` demandé deux fois à une station (BPO et BPC T1 copiés à la même station, R2 + R4) s'additionne. Stock lu, sorti, à apporter, en route : règles de #1294 R6-R9 et #1713 inchangées, le stock d'un container compte (un BPO et un BPC du même type ne se distinguent pas dans un container).

R8. **Entrées.** Un type de blueprint demandé sans ligne de BOM de ce type a sa propre `TypeStationQuantities` : `typeName` du SDE, `lineIds = []`. Une relique est déjà une ligne matière : sa demande va dans l'entrée existante. Chaque ligne de BOM reste dans exactement une entrée (#1294 R1).

R9. **En fabrication.** Une ligne blueprint n'a jamais d'`inProduction` (inchangé, `isManufacturingOrReactionJob`).

R10. **Besoin inconnu.** Une ligne blueprint dont la demande ne se calcule pas (recette, blueprint ou décrypteur absents du SDE) n'apporte aucune demande ; si elle a des runs démarrées, toutes les entrées passent en `consumption_unknown` (#1294 R10). Jamais de quantité par défaut.

R11. **Rien de non planifié.** Seules les lignes blueprint de la BOM créent une demande : invention exclue (#806), BPC T2 déclarés couvrant tout, ligne à 0 run : aucune demande. Aucun montant, aucune écriture, aucun appel ESI.

## Exemples (tests rouges)

Stations A (100), B (200), C (300) du plan, containers vides sauf mention. Produit T2 P, fabrication 20 runs en B ; invention de P : 16 tentatives, datacores D1 et D2 à 8 par tentative, décrypteur K, 5 runs par BPC inventé ; T1 source S, copies T1 [8, 8] en C. Blueprints : `bpS` (T1), `bpP` (T2).

| # | Situation | Attendu |
|---|---|---|
| E1 | Invention en A (test de l'issue) | A : D1 128, D2 128, K 16, `bpS` 2 ; B : `bpP` 4 ; C : `bpS` 1 (BPO) |
| E2 | Copies T1 aussi en A | A : `bpS` 3 (1 BPO + 2 BPC), C : aucune entrée `bpS` |
| E3 | E1, container de A : 100 D1 | A D1 : onSite 100, toBring 28 |
| E4 | E1, 8 tentatives démarrées | A : D1 consumed 64, K 8, `bpS` 1 ; toBring D1 64 |
| E5 | E1, copie T1 active 8 runs | C `bpS` : needed 1, consumed 0 |
| E6 | Invention sans station (cas réel) | entrée `locationId = null` : D1 128, K 16, `bpS` 2, `station_unresolved` ; B : `bpP` 4 |
| E7 | Invention et fabrication en A | A : `bpP` 4, aucune demande en B |
| E8 | Invention terminée, container de A : 4 `bpP` | A `bpP` : needed 0, out 4 ; B : toBring 4 ; étape de Transport A → B, 4 |
| E9 | Invention depuis une relique R | A : R 16, aucune demande `bpS`, aucune copie |
| E10 | BPC T2 déclarés : 10 runs | B : `bpP` 2 |
| E11 | Produit X fabriqué 28 runs en B, copies [10, 9, 9] en C, sans invention | C : `bpX` 1 ; B : `bpX` 3 |
| E12 | Invention exclue | aucune ligne blueprint, résultat identique à aujourd'hui |
| E13 | Ligne d'invention démarrée, recette absente du SDE | toutes les entrées : `stations = null`, `consumption_unknown` |

## Cas limites

- Lignes de fabrication de P à plusieurs stations : tous les BPC vont à la station de la plus grande (R4, R5) ; limite connue, plus rare qu'un type de travail par produit.
- T1 à la fois fabriqué et source d'invention : ses copies vont à l'invention (R4), limite de #1204 reprise (la ligne ne porte pas son origine).
- Deux produits T2 du même T1 : les copies T1 vont à l'invention qui a le plus de tentatives.
- `typeName` d'un blueprint absent du SDE : erreur explicite, pas de nom inventé.

## Accès et fraîcheur

Inchangés (#1294) : membre accepté, configurations de structure et assets du propriétaire. Recette, blueprint et décrypteur viennent du SDE ; décrypteur, relique et BPC T2 déclarés du projet.

## Tests existants contredits

- `StationQuantityCalculatorTest::testBlueprintJobLineBringsNoNeedAndIsNotInProduction` : fige #1294 R3 ; à réécrire (la copie demande 1 BPO, pas d'`inProduction`).
- Harnais `BuildsOverviewReadGraph` et `UnlocatedContainerHaulLegsTest::stationQuantities` si `ProjectStationQuantities` gagne une dépendance.
- `ProjectReadCollectionsQueryCountApiTest` (lecture `station-quantities`) si les lectures SDE ajoutent des requêtes.

## Hors périmètre

- Donner une station à la ligne d'invention (D1, issue de suite à ouvrir).
- Consommation globale et `fulfilledQuantity` des datacores par une invention démarrée (`JobMaterialNeedsMapper`, `StartedJobConsumptionReader`, `ProjectContainerFulfillment` restent `component`/`final`).
- `inProduction` des copies et inventions ; blueprints possédés d'une fabrication sans ligne de copie (blueprint d'étape, #1296) ; écran : aucun changement front attendu, une entrée sans ligne s'affiche déjà par `typeId`.

## Glossaire

Ajouté : « Ligne d'invention ». « Quantité par station » (symboles `BlueprintLineDemand`, `BlueprintStationNeeds`), « Ligne de copie », « Relique », « BPC T2 déclaré » couvrent le reste.

## Décisions

D1. Pas de station inventée pour l'invention : elle reste non résolue tant que sa ligne n'a pas de structure prévue ; lui donner la station du type de travail `blueprints` touche le rapprochement, la chaîne et la migration, hors circuit `m`.
D2. Demande des lignes blueprint calculée pour les seules quantités par station, sans toucher le mapper partagé (comptabilité globale inchangée).
D3. BPO demandé (comme le dit l'issue), 1 par station, jamais consommé.
D4. Blueprints comptés en objets (un BPC par ligne de copie, BPC inventés au nombre nécessaire), pas en runs : c'est ce que lit un container.
D5. BPC de copie de fabrication routé vers la fabrication, par symétrie avec les BPC inventés.
D6. Station unique par demande de BPC (plus grande ligne consommatrice) plutôt qu'une répartition.
D7. Une seule demande de BPC inventés par produit P, pas une par ligne d'invention : plusieurs lignes d'invention du même produit (tentatives découpées) comptaient deux fois les mêmes BPC.
