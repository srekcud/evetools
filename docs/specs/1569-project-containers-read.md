# Spec 1569 (lot 2) : lire les seuls containers du projet, un scope de lecture par requête

Issue : #1569, suite de la PR #1629 (`docs/specs/1569-production-plan-cache.md`). Une PR. Niveau 3 (code Industry). Mode nuit.

## Contexte (mesuré : rapport de profilage du 2026-12-25, preuves revérifiées sur `49fc0e43e`)

Pour trouver quelques containers nommés, les lectures de container chargent tout le hangar de corporation visible en entités Doctrine : `ProjectContainerReadings.php:83`, `ProjectContainerService.php:86` (vérification), `:166` (scope), `:208` (stock) appellent `VisibleCorporationAssetsFinder::findVisibleAssets` (`:37`), qui lit `CachedAssetRepository::findByCorporationAndDivisions` (`:227`) puis `findContentsOfContainers` (`:275`) avec une liste `IN` de tous les identifiants du hangar. `ReadScopeMemory` ne retient rien hors `within()`, ouvert seulement par l'aperçu (`ProjectOverviewCollectionProvider.php:45`) et `UserActionReader` : `transport-legs` lit le hangar 3 fois (`ProjectStationQuantities` → `byStation`, `ProjectHaulLegs.php:62` → `byStation`, `:93` → `PurchasesToDeliverBuilder` → `containerStockOf`).

| Actifs de corporation visibles | 168 | 31 168 | 52 668 | Pente |
|---|---|---|---|---|
| `station-quantities` | 407 ms | 1 531 | 2 050 | +31 ms par millier |
| `transport-legs` | 574 ms | 3 036 | 4 527 | +75 ms par millier (3 lectures) |
| `overview` (4 projets, 1 propriétaire) | 678 ms | 1 756 | 2 476 | +34 ms par millier |

Essais du rapport à 52,7 k actifs : `within()` seul, `transport-legs` 4 527 → 2 234 ms ; lecture ciblée (= jeu à 168 actifs) : `station-quantities` 407, `transport-legs` 574, `overview` 678. Prod estimée à ~20 k actifs, une lecture par propriétaire distinct dans l'aperçu.

Mesure de la requête ciblée (base jetable, 52 623 actifs de corporation, supprimée ensuite) : nom sans index 13 ms (parcours de l'index `corporation_id`, 52 621 lignes filtrées) ; avec un index partiel `(corporation_id, lower(btrim(item_name)))` 0,2 à 0,5 ms, construit en 140 ms pour 86 k lignes, 224 kB. Contenu par `location_id IN` : 0,2 ms (index existant). Remontée par `item_id IN` : 12 ms (pas d'index, déjà payé aujourd'hui par `AssetStations`).

## Règles

1. **Scope de lecture par requête** : les providers `work-stations`, `sourcing-decisions`, `transport-legs` et `station-quantities` exécutent tout `provide()` dans `ReadScopeMemory::within`, comme l'aperçu. Les mémoires de scope (plan de `ProjectJobMaterialNeedsLoader`, `ProjectContainerFulfillment`, lectures d'actifs) valent pour la requête et sont vidées à sa fin.
2. **Lecture ciblée des containers** : `ProjectContainerReadings` (`of`, `byStation`), `ProjectContainerService::containerStockOf` et `verifyContainer` ne lisent plus le hangar entier. Ils lisent le **sous-ensemble nommé** : les actifs de corporation dont la clé de nom (`IndustryProjectContainer::keyOf`, minuscules et espaces de bord retirés) est une clé des containers du projet, qui sont visibles, plus leur chaîne de parents jusqu'à l'objet de hangar et leur contenu récursif.
3. **Visibilité inchangée** : un actif est visible s'il porte le flag `CorpSAG{N}` d'une division visible du propriétaire, ou s'il est contenu, à 5 niveaux au plus (`MAX_CONTAINER_DEPTH`), dans un tel actif. Le contenu d'un container nommé s'arrête à la même profondeur totale de 5 sous l'objet de hangar. Un container de corporation dans un hangar sans flag `CorpSAG` (livraisons, vaisseau) reste introuvable.
4. **Même résultat** : sur ce sous-ensemble, les calculs existants (`walkNamedContainers`, `contentsOfContainers`, `AssetStations`, fusion par station) donnent les mêmes lectures, stocks, stations et noms manquants qu'aujourd'hui, champ à champ. Les containers de même nom dans plusieurs stations ou divisions s'additionnent comme avant (décision #801).
5. **Contrôles avant lecture inchangés** : propriétaire sans corporation, pas de directeur (`CorporationDirectorAccess`), actifs jamais synchronisés, aucune division visible : même raison, aucune lecture d'actif nommé.
6. **Division masquée ciblée** : `isNamedInAHiddenDivision` cherche le nom avec la même lecture ciblée sur les divisions masquées au lieu du hangar de ces divisions ; même statut `container_in_hidden_division`.
7. **Lecture retenue dans le scope** : la lecture ciblée est retenue par (corporation, ensemble trié des clés de nom, lecteur des divisions). Dans `transport-legs`, les deux `byStation` et `containerStockOf` d'un même projet partagent une lecture.
8. **Index** : une migration crée l'index d'expression `idx_cached_assets_corporation_item_name_key` sur `lower(btrim(item_name, ' \t\n\r\v'))` (sans colonne ni `WHERE` : DBAL introspecte un index mêlant colonne et expression et le ferait supprimer par `schema:validate`) ; la requête emploie la même expression, filtre la corporation ensuite, et la clé est revérifiée en PHP par `keyOf`.
9. Les autres lecteurs du hangar entier gardent `findVisibleAssets` (voir hors périmètre).

## Exemples chiffrés

Jeu commun J : corporation C, division 2 visible du propriétaire, bureau à la station A ; 10 000 objets en vrac en division 2 et 300 containers d'autres noms ; container « Proj » (division 2, station A) : Tritanium 100, Pyerite 50 et un sous-container « Sub » qui tient Tritanium 20.

| # | Cas | Avant | Après |
|---|---|---|---|
| E1 | `of()`, container « Proj » localisé en A | known, [Trit 120, Pye 50] ; 10 306 entités `CachedAsset` hydratées | même lecture ; ≤ 6 entités (Proj, Sub, 3 contenus, bureau) |
| E2 | `containerStockOf` sur J | {34: 120, 35: 50}, 4 `contentItemIds` | identique, `findByCorporationAndDivisions` 0 appel |
| E3 | `GET transport-legs` sur J | `findByCorporationAndDivisions` 3 appels | lecture nommée 1 appel, hangar 0 |
| E4 | règle 1 seule (lecture actuelle) sur J | 3 lectures du hangar | 1 |
| E5 | `GET station-quantities`, puis `overview` avec 3 projets du même propriétaire, même nom de container | 1 lecture du hangar chacun | 1 lecture nommée chacun |
| E6 | `overview`, 2 projets de 2 propriétaires de C | 2 lectures du hangar | 2 lectures nommées |
| E7 | « Proj » en A (Trit 100) et en B (Trit 30), container du projet sans lieu | `byStation` : A 100, B 30 ; stock 130 | identique |
| E8 | « Proj » en division 5 masquée seulement | `container_in_hidden_division` | identique, 0 lecture de hangar |
| E9 | nom stocké « PROJ » | trouvé | trouvé (clé), requête en `lower(btrim(...))` |
| E10 | actif perso « Proj » et actif « Proj » d'une autre corporation | ignorés | ignorés |
| E11 | « Proj » rangé dans un container du hangar (niveau 1), chaîne de 5 niveaux sous le hangar | contenu jusqu'au niveau 5 compté, niveau 6 non | identique ; 1 remontée de parent |
| E12 | pas de directeur | `no_director` | identique, 0 lecture nommée |
| E13 | les cinq endpoints et `container-readings`, `container-verification` sur les jeux de leurs tests d'API | réponse R | R identique |

## Cas limites

- Containers imbriqués de même nom : chaque objet compté une fois (`testContainerOfTheSameNameInsideTheContainerIsCountedOnce`).
- Container introuvable parmi deux noms : `missingContainerNames` identique ; `byStation` ne donne aucune lecture pour lui (#1713).
- Même nom visible en division 2 et masqué en division 5 : seul le visible compte, statut connu.
- Container dont la station ne se résout pas (bureau absent) : `station_unresolved` comme avant ; la chaîne de parents lue suffit à `AssetStations`.
- Nom dont la minuscule diffère entre `mb_strtolower` et `lower()` PostgreSQL (lettres hors latin courant, ex. `İ`) : introuvable après ; voir D4.
- Lecteur d'un projet de groupe : la visibilité reste celle du propriétaire du projet (inchangé).
- Deux requêtes successives dans le même worker : la seconde relit (scope vidé, `kernel.reset`).

## Accès et fraîcheur

Même source (`cached_assets`, sync à la demande), même fraîcheur (`assetsSyncedAt`, seuil de 48 h de `corporation_assets_stale`). Aucune donnée ne survit à la requête. Filtres de la requête : `corporation_id` de la corporation du propriétaire et `is_corporation_asset` ; les parents sont lus par `findCorporationByItemIds` (même filtre). La corporation vient de `User::getCorporationId()` du propriétaire, rafraîchie à la connexion : défaut préexistant, non traité ici. Droits inchangés (`assertAcceptedMember`).

## Tests existants contredits ou modifiés

- Harnais qui posent le hangar par les stubs `findByCorporationAndDivisions` et `findContentsOfContainers` : `BuildsProjectContainerAssetCache` (`ProjectContainerReadingsTest`, `UnlocatedContainerHaulLegsTest`), `ProjectContainerServiceTest`, `ProjectContainerServiceStockStationsTest`, `ProjectContainerServiceContainerStockTest`, `StagesCorporationAssets` (deux tests `IntermediateStockProposer*`), `BuildsOverviewReadGraph`. Ils doivent répondre aussi à la lecture nommée ; attendus inchangés.
- `BuildsOverviewReadGraph` : le compteur `assets` compte la lecture nommée et la lecture du hangar ; `OverviewReadCountsTest` et `UserActionReaderOfProjectReadCountsTest` gardent leurs nombres (même nom de container dans tous les projets du harnais).
- `ProjectContainerReadingsTest::testStructureParentsOfOfficesAreReadInOneLookup` (≤ 2 lectures par `item_id`) reste vrai : un container rangé au niveau du hangar ne coûte aucune remontée.

## Hors périmètre

- `containerScopeOf` (`ProjectContainerService.php:166`) : `ProjectJobLocationResolver.php:95` cherche la sortie et le blueprint d'un job dans tout le hangar visible (`visibleAssetsByItemId`), pas seulement dans les containers du projet.
- Autres lecteurs de `findVisibleAssets` : stock perso, `BlueprintStationLocator`, `ProjectStationMigration`, `PinnedContainerCatalog`, `ResolveAssetItemNameProcessor`, minage, page des actifs de corporation.
- Mémoire du contrôle de directeur, index sur `item_id`, `ANALYZE` SDE (#1728), cache SDE (#1729), carnet Jita (#1730), log d'échec de plan (#1731), cache de plan (refusé), `breakdownOf`.

## Décisions (mode nuit)

- **D1 — `verifyContainer` entre, `containerScopeOf` non.** `verifyContainer` n'emploie le hangar que pour `walkNamedContainers` et `AssetStations`, comme le stock : même lecture, sans risque. `containerScopeOf` expose le hangar entier à la résolution des lieux de job.
- **D2 — Index partiel créé dans ce lot.** Sans lui, la lecture ciblée reste linéaire en taille de hangar (~0,25 ms par millier d'actifs, 13 ms à 52 k, par lecture et par propriétaire). Coût : une migration, 224 kB, 140 ms de création sur 86 k lignes, maintenance limitée aux actifs nommés. Pas d'entrée dans le mapping (DBAL ne modélise pas les index d'expression, précédent `Version20261008090000`) ; la base de test est construite par les migrations (`make test-db`).
- **D3 — Expression `lower(btrim(item_name, ' \t\n\r\v'))`, pas `lower(item_name)`** comme l'écrivait le rapport : `keyOf` retire aussi les espaces de bord (`trim`), un nom stocké « Proj␠» doit rester trouvé.
- **D4 — Divergence de casse hors latin courant acceptée.** Base en `en_US.utf8` (`lower('ÉTÉ')` = `été`, vérifié) ; seules quelques lettres à casse spéciale diffèrent de `mb_strtolower`. Une colonne de clé calculée en PHP à la sync coûterait une migration de données et un changement de sync.
- **D5 — Clé de la mémoire par lecteur (`spl_object_id`), comme `findVisibleAssets`**, pas par liste de divisions : deux propriétaires distincts gardent deux lectures (E6), chacune bornée par les containers nommés.
- **D6 — La branche de travail a été avancée sur `origin/main` (`49fc0e43e`, avance rapide, aucun commit propre)** pour que les lignes citées soient celles du code à modifier ; elles concordent avec le rapport (`ef015bf1c`).

Glossaire : aucun terme ajouté (« Container », « Container de projet », « Division », « Lecture d'un container » couvrent le sujet).
