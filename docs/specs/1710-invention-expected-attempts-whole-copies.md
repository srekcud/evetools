# Spec #1710 : tentatives d'invention attendues sur des BPC entiers

Issue : #1710 (circuit:m, groupe `nomad-audit`). Mode nuit : décisions tranchées sur recommandation.

## Contexte

`GET /api/industry/projects/{id}/invention` (et l'analyse de marge) lit `InventionCost::$expectedAttempts` et
`InventionCost::$total` calculés par `InventionExpectation::expectedAttempts()` :
`runs T2 voulus / (probabilité × runs du BPC obtenu)`. Quand le besoin est plus petit que les runs d'un BPC
(décrypteur multi-runs), le résultat tombe sous 1 : 1 run voulu avec un BPC de 8 runs à 16,2 % donne 0,77
tentative. Un BPC est un objet entier : il en faut au moins un, donc au moins `1 / probabilité` tentatives.
Le coût d'invention (`attemptCost × attempts`), le coût par unité et le classement des décrypteurs en héritent.

Un seul point de calcul : `InventionExpectation::expectedAttempts()` (appelé par
`ProductionCostCalculator::inventionCost()`, lu par `ProfitMarginService::inventionDetails()` et
`ProjectInventionComparator`). Les formules voisines sont hors périmètre (voir plus bas).

## Preuves de l'issue (vérifiées)

| Preuve | Vérifiée |
|---|---|
| formule `needed / (p × runs)` | oui, `InventionExpectation::expectedAttempts()` |
| 0,62 / 0,93 / 0,77 pour 1 run (5 runs, 0,324 ; 10 runs, 0,108 ; 8 runs, 0,162) | oui : 1/(0,324×5), 1/(0,108×10), 1/(0,162×8) |
| attendu 3,09 / 9,26 / 6,17 | oui : 1/0,324, 1/0,108, 1/0,162 |
| 16 runs avec 8 runs/BPC : 2 BPC, 12,35 tentatives | oui : 2 / 0,162 |
| « −179 M par unité, coût sous-estimé environ 8x » | chiffres de production, non rejouables ; le rapport 8x = runs du BPC, cohérent |

## Règles

1. **R1.** Le nombre de BPC voulus est `⌈runs T2 voulus / runs du BPC obtenu⌉` (au moins 1 pour au moins 1 run voulu).
2. **R2.** Les tentatives attendues sont `BPC voulus / probabilité` : espérance sans arrondi sur les tentatives (règle R8 du noyau conservée), arrondi seulement sur les objets.
3. **R3.** Le coût d'invention reste `coût d'une tentative × tentatives attendues` (`costForRuns`) : il suit R2.
4. **R4.** `costPerSuccessfulCopy()` est inchangé (`coût d'une tentative / probabilité`).
5. **R5.** Probabilité inconnue : `expectedAttempts()` reste `null` et les coûts inconnus (aucun 0).
6. **R6.** Le tableau des décrypteurs (`options[].expectedAttempts`, `inventionCost`, `costPerUnit`, écart, classement) se déduit de R2 sans autre changement ; `manufacturingJobs` (`⌈runs / runs du BPC⌉`) est déjà cohérent avec R1.

## Exemples chiffrés (tests rouges)

Probabilité et runs sont ceux du BPC obtenu (décrypteur appliqué).

| Cas | Runs voulus | Runs/BPC | Probabilité | BPC | Tentatives attendues | Avant |
|---|---|---|---|---|---|---|
| Optimized Augmentation (issue) | 1 | 8 | 0,162 | 1 | 6,172839506 | 0,772 |
| Même décrypteur, besoin de 16 | 16 | 8 | 0,162 | 2 | 12,345679012 | 12,346 |
| Attainment (issue) | 1 | 5 | 0,324 | 1 | 3,086419753 | 0,617 |
| Augmentation (issue) | 1 | 10 | 0,108 | 1 | 9,259259259 | 0,926 |
| Multiple exact des runs d'un BPC | 10 | 10 | 0,464666… | 1 | 2,152080344 | 2,152080344 |
| Hobgoblin sans décrypteur | 25 | 10 | 0,464666… | 3 | 6,456241032 | 5,380200861 |
| Hobgoblin, Attainment | 25 | 14 | 0,8364 | 2 | 2,391200383 | 2,135000342 |
| Réussite certaine (P = 1) | 25 | 10 | 1 | 3 | 3 | 2,5 |
| Un run voulu, BPC d'un run | 1 | 1 | 0,34 | 1 | 2,941176471 | inchangé |
| Probabilité inconnue | 25 | 10 | `null` | n/a | `null`, coût inconnu | inchangé |

Coût : tentatives attendues × coût d'une tentative. Exemple Hobgoblin sans décrypteur, 25 runs, tentative à 184 000 ISK :
6,456241032 × 184 000 = 1 187 948,35 ISK (avant 989 956,96).

## Cas limites

- Besoin supérieur aux runs d'un BPC sans être un multiple : arrondi au BPC supérieur (25 runs, 10 par BPC : 3 BPC).
- 0 run voulu : hors cas, `Runs` refuse déjà 0.
- Produit à plusieurs unités par run : les runs voulus sont déjà des runs T2 de la requête, aucun changement.
- Décrypteur sans effet sur les runs (Process : +0) : même règle, la correction joue quand même si le besoin est sous les runs de base du BPC.
- Coût de tentative inconnu : tentatives connues, coût inconnu (R10 du noyau, test existant conservé).

## Accès et fraîcheur

Aucun changement : pas de nouvel identifiant reçu, pas de donnée de corporation, pas d'endpoint ni de ressource nouvelle.

## Tests existants contredits ou modifiés

| Fichier | Raison |
|---|---|
| `tests/Unit/Industry/Domain/InventionExpectationTest.php` : `testExpectedAttemptsAndCostForWantedT2RunsUseTheRunsOfEachT2BlueprintCopy`, `testDecryptorChangesTheProbabilityTheRunsPerCopyAndTheAttemptCost`, `testCertainInventionCostsOneAttemptPerCopy`, `testUnknownAttemptCostKeepsTheExpectedAttemptsKnown` | 25 runs sur BPC de 10 ou 14 runs : 3 ou 2 BPC au lieu de 2,5 ou 1,79 |
| `tests/Unit/Service/Industry/ProfitMarginGoldenCharacterizationTest.php` (runs 1, 11, 25) : `expectedAttempts` des options (`1 / (p × runs)`), constantes `HAIL_L_ONE_RUN_*` et lignes `assertDecryptorOptions` (coûts d'invention et totaux) | ces valeurs figent le défaut : recalculées avec R1 et R2 |
| `tests/Unit/Industry/Application/ProductionCostCalculatorTest.php` | 10 runs sur BPC de 10 runs (2,152 et 1,956) : inchangés, à confirmer |
| Tests de `ProjectInventionComparator`, `ProfitMarginService`, API fonctionnels sur `invention` | recalcul seulement si une valeur d'`expectedAttempts` ou de coût dépend d'un besoin sous les runs du BPC |

Ces modifications d'assertion rendent le lot de niveau 3 (déjà acquis : code Industry).

## Hors périmètre

- `InventionAttempts::needed()` (tentatives entières planifiées dans la BOM du projet) : même défaut possible (1 run, BPC de 8 runs à 16,2 % : `⌈0,77⌉ = 1` tentative planifiée), mais c'est un nombre à lancer, pas une espérance. À traiter avec #1717 (lignes de copie) ; noté au journal.
- `InventionService::expectedCostPerRun()` (coût moyen par run, `coût d'une tentative / (probabilité × runs du BPC)`, lu par `PivotAdvisorService` et `BatchProfitScannerService`) : moyenne amortie sur un BPC entièrement consommé pour classer des produits, pas une espérance pour un besoin donné ; laissée telle quelle, notée au journal.
- `InventionService::getInventionData()` historique (`⌈désiré / probabilité⌉`, Hail marge Hobgoblin) : formule différente, déjà arrondie au supérieur.
- Chance d'obtenir assez de BPC (#1718), inventeur et compétences du plan (#1711).
- Front : aucun changement, le champ `expectedAttempts` garde son type (`?float`).

## Décisions (mode nuit)

- D1 : arrondir les BPC et non les tentatives (recommandation de l'issue ; garde l'espérance du noyau R8).
- D2 : `costPerSuccessfulCopy()` inchangé, c'est un coût par BPC.
- D3 : pas de nouveau terme de glossaire ; mise à jour de l'entrée « Tentative (d'invention) » et de l'ambiguïté associée.

## Glossaire

« Tentative (d'invention) » : nombre attendu pour N runs T2 = `⌈N / runs du BPC obtenu⌉ / probabilité` (BPC entiers, tentatives sans arrondi).
