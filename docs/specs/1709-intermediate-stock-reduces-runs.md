# #1709 — Le stock d'un intermédiaire dans le container réduit les runs de sa ligne et libère ses entrées

Circuit `l`, mode nuit : décisions prises sur la recommandation (section Décisions). Câblage : `.claude/tasks/1709-wiring.md`.

## Contexte

Projet de production en cours (3 vaisseaux capitaux, invention comprise). Un intermédiaire déjà dans le container du projet s'affiche couvert (1 080 / 1 080) mais sa ligne de job garde tous ses runs : ses entrées restent requises en entier, à acheter, et le cockpit demande de sourcer des millions d'unités inutiles.

**Cause racine** (vérifiée sur `origin/main` 49fc0e43e) :
- `IndustryProjectService::buildBom` et `::planOf` ne passent au plan comme stock de départ que les apports d'intermédiaire approuvés (`IndustryProjectContributionRepository::findIntermediateStockByTypeId`, #706). Le container n'entre jamais dans le plan.
- `ProjectLineFulfillments::fulfilledOf` pose le stock du container sur la seule ligne `component` (#1013 R1-R2, affichage). Ses entrées gardent leur `requiredQuantity` persistée, et `JobMaterialNeedsMapper` / `StartedJobConsumption` lisent les besoins aux runs persistés.
- Les runs ne baissent qu'après une réclamation approuvée (#1013 R7), puis un recalcul strict qui refuse dès qu'une feuille a reçu plus que son nouveau besoin (#706 R9b).

`git log -S findIntermediateStockByTypeId` : #706 (850598359) puis #1288 (0d28978df), aucun correctif depuis. Le noyau sait déjà réduire récursivement (`ProductionPlanner::plan`, R9 du noyau : `runs = ceil((demande − stock) / unités par run)`). Il ne manque que le stock.

**Preuves de l'issue** : Fernite Carbide 30,18 M à 10 000 par run = 3 018 runs, reste 1,72 M = 172 runs : juste. Fullerene Intercalated Graphite 1 080 à 120 par run = 9 runs × 100 Fullerite-C60 / C70 = 900 : juste (golden SDE). Fernite Alloy 341 400 → ~56 000, Pyerite, Vanadium, prochaine action : invérifiables (données de prod). Le ratio de Fernite Alloy (16 %, contre 5,7 % de runs) s'explique par un second consommateur (Plasmonic Metamaterials).

## Règles

R1. **Lecture, rien de persisté.** La réduction se calcule à chaque lecture, sur la BOM persistée. `buildBom`, les lignes, `fulfilledQuantity` et les chemins d'écriture restent inchangés (D1).

R2. **Stock externe d'un intermédiaire** T (type d'une ligne de job `component`, fabrication ou réaction) = `max(0, container(T) + consommé(T) − runs livrés(T) × unités par run(T))`. `container(T)` : même source que la quantité fournie effective (`ProjectContainerService::containerStockOf`, containers du projet additionnés). `consommé(T)` : consommation des jobs lancés qui consomment T (`StartedJobConsumption`). Runs livrés : `getDeliveredRuns()` des lignes de T. Ce que les jobs du projet ont produit ne compte donc pas comme stock (D2).

R3. **Plan net.** Plan du projet recalculé avec, pour stock de départ de chaque T, `max(apports d'intermédiaire(T), stock externe(T))` : le maximum, jamais la somme (#866 R2). Mêmes cibles, structures, blacklist et blueprints que `planOf`. Le stock d'un produit final n'est pas lu (D4).

R4. **Réduction.** Pour chaque type, réduction = plan brut (`planOf`) − plan net : runs des jobs du type pour une ligne de job, feuille du type pour une ligne matériau. Elle se retire des lignes persistées (D5), jamais sous 0.

R5. **Runs nets** d'une ligne de job `component` = runs persistés − sa part de réduction, jamais sous ses runs lancés (jobs liés hors `cancelled` / `reverted`, D3). Plusieurs lignes d'un type : la réduction se prend d'abord sur la ligne qui a le moins de runs (puis id).

R6. **Requis net** d'une ligne `component` = runs nets × unités par run, plus `consumedStock` du plan net sur la ligne de plus grands runs (règle #706 R4/R7). D'une ligne matériau : requis persisté − réduction de sa feuille. Les lignes `final`, `blueprint` (copie, invention) gardent runs et requis (D4).

R7. **Fourni, reste, couverture.** `fulfilledOf`, `remainingOf`, `percentOf`, `isFulfilled`, le stock non réclamé et `freeQuantity` se calculent sur le requis net. Le stock au-delà est non alloué : ni fourni, ni non réclamé.

R8. **Pas de réduction** (chiffres persistés, comportement actuel) si le container est `unknown` ou `none`, si le plan brut ou net ne peut pas être calculé, ou si aucun T n'a un stock externe supérieur au stock déjà consommé par le plan brut (D11). Dans ce dernier cas, le plan net n'est pas calculé (D7).

R9. **Surfaces** (une seule source, `ProjectContainerFulfillment`, une fois par requête) :
- `GET /industry/projects/{id}/bom` : `requiredQuantity`, `runs`, `estimatedTotal`, `fulfilledQuantity`, `remainingQuantity`, `fulfillmentPercent`, `isFulfilled`, `freeQuantity`, `unclaimedQuantity`, `unclaimedValue`. Aucun champ ajouté, front inchangé (D6).
- Cockpit du projet (`ProjectCockpitInputFactory`) : `CockpitBomLine` reçoit requis et runs nets, runs comptés plafonnés aux runs nets. Les compteurs de phase et la prochaine action suivent.
- `GET /industry/projects/{id}/intermediate-stock-proposal` (« Use my stock », #708, #1829) : mêmes chiffres nets. `demandQuantity` = requis net, `remainingQuantity` = reste net (`remainingOf`). Une ligne sans reste net n'est pas listée. `proposedQuantity` = min(stock disponible, requis net − `fulfilledQuantity` persisté, reste persisté) : la quantité déclarée reste le stock total (R3 prend le maximum, jamais la somme), et `submit` refuse au-delà du reste persisté. Le garde `OwnStockSupplyGuard` suit la même proposition.
- `GET /material-sourcing`, actions placées `SourceMaterialActions`, et `LaunchJobActions` (runs à lancer = runs nets − runs comptés).

## Exemples (golden SDE, `BuildsProjectServiceOnGoldenSde`)

Projet solo : Fernite Carbide (FC), final, 10 runs, ME 10, TE 20, sans structure. Plan brut (vérifié dans `IntermediateStockBomTest`) : Fernite Alloy (FA) 5 runs (200 par run), Ceramic Powder (CP) 5 runs, Hydrogen Fuel Block (HFB) 3 runs (40 par run, demande 50 + 25 + 25 = 100) ; Scandium 500, Vanadium 500.

| # | Container (aucun job lancé sauf mention) | FA runs / requis | Scandium | HFB runs / requis | Autre |
|---|---|---|---|---|---|
| 1 | vide | 5 / 1 000 | 500 | 3 / 120 | référence, rien ne change |
| 2 | FA 1 000 (100 %) | 0 / 1 000, fourni 1 000 | 0 (Vanadium 0) | 2 / 80, feuilles HFB à 2 runs | deux niveaux : FA couvert libère HFB ; CP inchangé |
| 3 | FA 300 (partiel) | 4 / 1 100, fourni 300, reste 800 | 400 | 3 / 120 | demande HFB 95 |
| 4 | FA 1 500 (surstock) | 0 / 1 000, fourni 1 000 | 0 | 2 / 80 | 500 FA non alloués, non réclamé ≤ 1 000 |
| 5 | HFB 30 (40 par run) | 5 / 1 000 | 500 | 2 / 110 | `ceil(70 / 40)` ; = un apport de 30 (#706) |
| 6 | HFB 61 | 5 / 1 000 | 500 | 1 / 101 | `ceil(39 / 40)` |
| 7 | FA 1 000 + HFB 40 | 0 / 1 000 | 0 | 1 / 80 | 3 consommateurs de HFB : 50 + 0 + 25 − 40 = 35 |
| 8 | FA 400, 2 runs FA livrés | 5 / 1 000 | 500 | 3 / 130 | stock externe FA 400 − 2 × 200 = 0 ; 10 HFB consommés par les jobs FA comptent (R2) |
| 9 | FA 600, 2 runs FA actifs | 2 / 1 000, fourni 600, 0 à lancer | 200, fourni 200 (consommé) | 2 / 90 | reste 400 = runs actifs ; 10 HFB consommés par les jobs FA comptent (R2), demande HFB 75 |
| 10 | FA 300, apport FA 300 approuvé | 4 / 1 100 | 400 | 3 / 120 | max(300, 300) : pas de double compte |
| 11 | FA 1 000, container illisible | 5 / 1 000 | 500 | 3 / 120 | R8 |

Proposition « Use my stock » (#1829), BOM persistée brute, FA requis 1 000 :

| Container | Personnel | Ligne FA listée | reste / proposé |
|---|---|---|---|
| 1 000 | 500 | non (reste 0) | — |
| 300 | 0 | oui | 800 / 300 |
| 300 | 500 | oui | 800 / 800 |
| 600 | 100 | oui | 400 / 700 |

Cas de l'issue (Produit ← Intermédiaire ← Brut) : lignes 2 (couvert, 0 run, Brut 0) et 3 (partiel, `ceil(reste / sortie)`).

## Cas limites

- 5 runs FA lancés et FA 1 000 externes : FA reste à 5 (R5). Scandium net 0, fourni plafonné à 0. Limite connue : les matières de runs lancés au-delà du besoin net ne sont pas rajoutées.
- Sortie d'un job livrée hors du container : le stock externe est sous-estimé (plancher 0), donc trop de runs, jamais trop peu.
- Une marque (« je m'en charge ») n'est pas un plancher : la ligne affiche ses runs nets, la marque reste.
- Type à la fois produit final et intermédiaire : stock non lu pour la cible (R3).
- Le recalcul strict d'une réclamation reste inchangé : il peut toujours refuser une feuille déjà achetée au-delà du nouveau besoin persisté (#706 R9b).

## Accès et fraîcheur

Aucun endpoint ni contrôle nouveau. Même accès que `GET /bom`. Stock lu dans les assets corporation visibles du propriétaire (#866 R8), aussi frais que leur dernière sync ; jobs liés aussi frais que la dernière sync des jobs.

## Tests existants contredits ou modifiés

Aucune assertion contredite attendue. Constructeurs à adapter (harnais) : `ProjectContainerFulfillment` (`ProjectContainerFulfillmentTest`, `ProjectBomProviderTest`, `ProjectCockpitProviderTest`, `ProjectChainProviderTest`, `Overview/BuildsOverviewReadGraph`) et `LaunchJobActions` (`LaunchJobActionsTest`, `BuildsOverviewReadGraph`). L'exemple 2 du tableau de #1013 (« runs 3 → 2 ») reste vrai pour les runs persistés ; le champ `runs` de `GET /bom` vaut désormais 0 dans ce cas.

## Hors périmètre

Quantités par station et étapes de transport (`StationQuantityCalculator`, modifié en parallèle par #1721), Atelier (`GET /industry/actions`), `RemainingBomCost` et prévision de vente, runs et requis affichés par les nœuds de la chaîne (`ProjectChainBuilder` lit encore le requis persisté, issue de suite), lignes de copie et d'invention d'un intermédiaire couvert (#1719, #1720), stock d'un produit final, gardes d'écriture (`UnclaimedStockGuard`, `ProjectContributionService::submit`), persistance de la réduction.

## Décisions (mode nuit)

- D1. Lecture plutôt que stock du container dans `buildBom` : le container bouge sans recalcul, la production du projet se compterait deux fois, et le mode strict ferait échouer des actions sans lien (poste de travail, décrypteur).
- D2. Stock externe = container + consommé − livré, au lieu du container brut : un job livré ne réduit pas ses propres runs.
- D3. Plancher = runs lancés, pas les runs marqués.
- D4. Lignes `final`, copie et invention inchangées (comme #1013).
- D5. Réduction = plan brut − plan net, calculée par type et retirée du persisté, plutôt qu'un remplacement par le plan net (robuste si la BOM persistée date d'un autre plan).
- D6. Valeurs nettes dans les champs existants, sans champ « prévu » : le front suit sans changement.
- D7. Le second plan ne se calcule que s'il y a quelque chose à réduire (coût d'un plan par requête).
- D10. Un job lancé au-delà du besoin net garde ses runs (R5) et le stock externe reste dans le requis net : limite connue, assertée.
- D11. Garde R8 : le plan net n'est calculé que si le stock externe dépasse le stock déjà consommé par le plan brut (plutôt que les apports seuls : même résultat, plan calculé en moins).
- D8. Stations hors lot : issue de suite à créer après #1721 (sinon BOM et Transport divergent).

## Glossaire

- **Stock externe d'un intermédiaire** (External intermediate stock) : R2. `ProjectStockNetting`.
- **Plan net** (Netted plan) : plan du projet dont le stock de départ de chaque intermédiaire est `max(apports d'intermédiaire, stock externe)` (R3), calculé à la lecture.
- **Requis net**, **runs nets** (Net required quantity, net runs) : R5-R6, lus par `ProjectLineFulfillments::requiredOf()` / `runsOf()`.
- Modifier **Quantité fournie effective** (« lignes de job exclues », périmé depuis #1013) et **Stock non réclamé** (plafonné au requis net).
