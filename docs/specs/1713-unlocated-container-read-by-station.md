# #1713 — Lire par station un container de projet sans lieu

Circuit `l`, mode nuit : décisions prises sur la recommandation (section Décisions). Décision de Sylvain : « lire par station », sans migration.

## Contexte

Un container nommé à la création du projet n'a pas de lieu (`IndustryProject::setContainerNames`, #1292 R7). `ProjectContainerReadings::readingOf` le lit par nom dans toutes les stations et rend une seule lecture `locationId = null` (#1293 R5). `StationQuantityCalculator::compute` (l. 57-68) : une lecture sans lieu fait passer toute station sans container localisé en `container_location_unknown`, `onSite`/`toBring` null ; `HaulLegsBuilder::build` range alors chaque station en illisible et ne calcule aucune étape (Transport vide, Flux « Inconnu », bande ISK « Sur place — »). `container-verification` découpe pourtant déjà ce stock par station (`ProjectContainerService::stockStationsByType`, via `AssetStations`). Preuves vérifiées sur `origin/main` (eb76a223b) ; dernier passage sur ce code : #1353 (8247672be), qui a introduit le motif, aucun correctif depuis.

## Règles

R1. **Lecture par station.** `ProjectContainerReadings::byStation(IndustryProject): list<ProjectContainerReading>` : au plus une lecture par lieu, plus au plus une lecture `locationId = null`. `of()` et `GET .../container-readings` restent une lecture par container (#1293 R1), sans changement.

R2. **Container localisé.** Sa lecture est celle de `of()`, inchangée (#1293 R2-R3, #1361 R6).

R3. **Container sans lieu trouvé.** Ses assets de même nom (`keyOf`) sont groupés par station résolue de chacun (`AssetStations::of`, même résolution que `container-verification`). Chaque station donne une lecture `known` : `locationId` = la station, `containerId`/`containerName` du container, contenu des seuls assets de cette station (sous-containers compris, divisions additionnées, #801).

R4. **Station non résolue.** Les assets de ce nom dont la station n'est pas résolue donnent une lecture `unknown`, `locationId = null`, raison `station_unresolved` ; les stations résolues gardent leur lecture (même priorité que #1293 R3).

R5. **Container sans lieu illisible.** Indisponibilité (`owner_without_corporation`, `no_director`, `corporation_assets_not_synced`, `no_visible_division`), `container_in_hidden_division`, `corporation_assets_stale` : lecture inchangée (`unknown`, `locationId = null`, sa raison). `container_not_found` : aucune lecture (le container n'est à aucune station).

R6. **Station du plan sans asset.** Si au moins un container sans lieu est trouvé (R3) et que `byStation` ne rend aucune lecture `locationId = null` (ni R4 ni R5), chaque station du plan (`ProjectContainerStations::of`, `locationId` non null) sans lecture reçoit une lecture `known`, `contents = []` (premier container sans lieu trouvé, ordre `keyOf`) : tous les assets de ce nom sont localisés et aucun n'y est.

R7. **Même lieu.** Une lecture localisée (R2) et des parts de containers sans lieu au même lieu (forcément d'un autre nom, `keyOf` unique par projet) : la part s'additionne au contenu si la lecture localisée est `known`, sinon la station reste `unknown` avec la raison du localisé. Deux parts de containers sans lieu au même lieu : contenus additionnés par type (id du premier container, ordre `keyOf`).

R8. **Calcul inchangé.** `StationQuantityCalculator` garde son code : une lecture `locationId = null` (désormais seulement R4/R5) donne `container_location_unknown` aux stations sans lecture ; sinon `no_container_at_station`. Une station hors plan lue (R3) entre dans l'entrée avec `needed = 0`, `onSite = 0`, `out` = stock (#1294 R6/R9), donc devient une source de `HaulLegsBuilder`.

R9. **Appelants.** Passent de `of()` à `byStation()` : `ProjectStationQuantities`, `ProjectHaulLegs`, `ProjectStationTransfersProvider`, `ProjectStationTransferItemProvider`, `DeclareStationTransferProcessor`, `ArriveStationTransferProcessor`, `StationTransferDeclarer` (tous indexent par lieu et ignorent `null` : en route, arrivée et référence de transfert lisent ainsi les mêmes stations que les quantités).

R10. **Message.** Texte de `groupIndustry.flow.unknownReasons.container_location_unknown` : FR « Lieu du conteneur inconnu : la station d'un conteneur du projet n'a pas pu être lue », EN « Container location unknown: the station of a project container could not be read ». Clé et motif inchangés, aucun autre changement front.

## Exemples (tests rouges)

Plan : station de réaction A (100), station de composants C (300). Hors plan : B (200), D (400). Container « Stock P » sans lieu, assets corporation synchronisés, director connecté, division 2 visible.

| # | Assets « Stock P » / plan | `byStation` | Quantités par station et Transport |
|---|---|---|---|
| 1 | A : 30 Tritanium ; B : 50 Tritanium ; job en A qui demande 100 Tritanium | A `known` {30}, B `known` {50}, C `known` [] | A : needed 100, onSite 30, toBring 70 ; B : needed 0, onSite 0, out 50, toBring 0 ; étape B → A, 50 Tritanium, source projet |
| 2 | A : 40 R (produit de réaction en A) ; job en C qui demande 40 R | A `known` {R 40}, C `known` [] | A : out 40 ; C : onSite 0, toBring 40 ; étape A → C, 40 R |
| 3 | A : 30 Tritanium ; B : 50 ; D : 10 ; job en C qui demande 100 | A, B, D `known`, C `known` [] | C : toBring 100 ; étapes A → C 30, B → C 50, D → C 10 ; 10 sans source projet |
| 4 | A : deux assets en divisions 2 et 3, 10 + 5 Tritanium | A `known` {15}, C `known` [] | A : raw 15 |
| 5 | A : 30 Tritanium ; un asset au bureau absent du cache, 50 | A `known` {30} ; `null` `station_unresolved` ; pas de C | A lisible ; C : `container_location_unknown`, onSite/toBring null ; Transport : C dans `unreadable` |
| 6 | aucun asset de ce nom | aucune lecture | A et C : `no_container_at_station`, onSite null |
| 7 | director absent | `null` `no_director` (inchangé) | A et C : `container_location_unknown` (inchangé) |
| 8 | « Mag A » localisé en A {20 Tritanium} ; « Stock P » en A {10}, en B {50} | A `known` {30}, B `known` {50}, C `known` [] | A : raw 30 |
| 10 | « Mag A » localisé en A, `unknown` `container_at_another_station` ; « Stock P » en A {10} | A `unknown` `container_at_another_station`, C `known` [] | A : raison du localisé |
| 11 | aucun container sans lieu, « Mag A » localisé en A | identique à `of()` | inchangé (pas de remplissage R6) |
| 12 | cas 1 avec un transfert déclaré B → A de 50, arrivé en A (A lu {80}) | A `known` {80} | état de transfert lu sur la lecture de A ; inTransit 0 |

`GET .../container-readings` sur le cas 1 : toujours une lecture `locationId = null`, 80 Tritanium (R1).

## Cas limites

- Asset de nom vide ou sans nom : ignoré, comme aujourd'hui.
- Station du plan à `locationId` null : aucune lecture R6 (l'entrée `station_unresolved` du calculateur reste).
- Projet terminé : `ProjectHaulLegs` rend toujours un Transport vide, sans lecture.
- Plusieurs containers sans lieu, l'un trouvé et l'autre `container_not_found` : R6 s'applique (le non trouvé ne rend rien).
- `typeName` null d'un article : reste null. Quantités additionnées en entier.

## Accès et fraîcheur

Inchangés : membre accepté ; assets corporation du propriétaire filtrés par ses divisions visibles, lus en cache (aucun appel ESI, aucune écriture, aucun message Mercure) ; `assetsSyncedAt` repris sur chaque lecture. `ProjectContainerStations::of` n'est lu que si R6 peut s'appliquer.

## Tests existants contredits

- Aucune assertion contredite. `StationQuantityCalculatorTest::testStationWithoutLocatedContainerIsUnknownBecauseAProjectContainerHasNoLocation`, `testContainerOfTheProjectWithoutLocationFeedsNoEntry`, `testStationWithALocatedContainerIsNotAffectedByAnUnlocatedContainer` restent vrais (R8) ; leur lecture `known` sans lieu n'est plus produite par `byStation`, sans incidence.
- `ProjectTransportLegsApiTest::testAcceptedMemberReadsTheHaulLegsWithNullsKeptInTheResponse` (`container_location_unknown`) : son projet n'a ni director ni assets, cas 7, reste vert.
- Harnais : le constructeur de `ProjectContainerReadings` reçoit `ProjectContainerStations` (voir `.claude/tasks/1713-wiring.md`).
- Docs à mettre à jour : #1294 R7 (fin), #1293 R5, glossaire « Container de projet » et « Lecture d'un container ».

## Hors périmètre

Copies et inventions dans la demande par station (#1721) ; achats non livrés (#1714) ; localisation automatique du container à la création ; action « placer le container » dans le message (`ProjectContainerPlacer`) ; `container-verification`, `containerStockOf` et la BOM ; migration des projets (#1320).

## Décisions

D1. Nouvelle méthode `byStation` plutôt que changer `of()` : le contrat de `container-readings` (#1293 R1) et ses tests restent ; seuls les appelants indexés par lieu basculent.
D2. Tous les appelants indexés par lieu basculent (R9), transferts compris : sinon l'en-route des quantités et les étapes de Transport liraient des stations différentes.
D3. `container_location_unknown` gardé, réservé aux stations qu'on ne peut pas exclure : station d'un asset non résolue, ou container sans lieu illisible (R5). Le calculateur ne change pas.
D4. Station du plan sans asset d'un container sans lieu trouvé = lue vide (R6) : le container sans lieu est « tous les assets de ce nom » (#801) ; sans ça, une station de composants sans boîte resterait `no_container_at_station` et le Transport vers elle vide, ce que l'issue demande de corriger.
D5. `container_not_found` : pas de lecture, donc `no_container_at_station` (inconnu, jamais 0), pas de remplissage R6.
D6. Message : texte seul (R10) ; l'action de placement de l'issue est reportée (une station non résolue ne se répare pas en plaçant le container).
D7. Collision au même lieu (R7) : un même nom ne peut être à la fois localisé et sans lieu (`keyOf` unique), seul le cas additif existe ; cas 9 retiré en phase rouge.
