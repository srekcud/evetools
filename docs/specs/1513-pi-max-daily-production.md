# Spec #1513 : bouton « Production maximale » du Planificateur PI

Mode nuit : validée en autonomie, décisions en bas. Circuit m. Front seul, aucune migration, aucun endpoint : le calcul réutilise `buildPlanetPlan` (#1403) et les emplacements du compte (`GET /planetary/planner/account`).

## Contexte

Chaque **production planifiée** a un objectif par jour saisi à la main. Un nouveau joueur ne sait pas ce qui est raisonnable et ne voit pas le profit d'une installation pleine. Le bouton fixe, pour chaque production, le plus haut objectif que les planètes du compte peuvent porter, puis le joueur ajuste.

## Règles

1. Budget de planètes = `accountMaxPlanets` du plan des planètes (somme des `maxPlanets` des personnages, #1403 règle 10). Les colonies déjà installées (`usedPlanets`) ne sont pas soustraites : même lecture que la barre des emplacements.
2. Les objectifs sont cherchés à proportion constante : l'objectif de la production `i` vaut `max(1, ⌊défaut_i × m⌋)`, où `défaut_i` est `defaultTargetPerDay` de sa recette (sortie d'une usine pendant un jour) et `m` un facteur réel commun. Les objectifs déjà saisis ne comptent pas.
3. On retient le plus grand `m` pour lequel `buildPlanetPlan(...).totalPlanets ≤ budget`, avec le mode de planètes, les choix produire/acheter, les réglages et les rendements saisis du moment. Recherche : doublement de `m` depuis 1 jusqu'à dépasser le budget (au plus 64 doublements, sinon erreur explicite), puis dichotomie (60 itérations). Le plan retenu est toujours revérifié : jamais de total au-dessus du budget.
4. Fonction pure `maximumProduction(productions, catalog, choices, settings, account, overrides, planetMode)` dans `frontend/src/utils/planetaryPlanets.ts`, résultat `{ status: 'applied', targets: number[], totalPlanets, budget }` ou `{ status: 'noProductions' | 'unknownBudget' | 'incomplete' | 'doesNotFit' }`.
   - `noProductions` : aucune production ;
   - `unknownBudget` : `accountMaxPlanets` inconnu (compte non chargé, ou un personnage sans `maxPlanets`) ;
   - `incomplete` : le plan courant a une ligne de planètes inconnue (rendement d'extraction manquant, volume SDE inconnu, « ne tient pas ») : aucun nombre de planètes fiable, rien n'est deviné ;
   - `doesNotFit` : même avec `m = 0,001` le plan dépasse le budget.
5. Store `planetaryPlanner` : action `applyMaximumProduction()` qui renvoie le résultat de la règle 4 et n'écrit les objectifs (via `setTarget`) que pour `applied`. Les autres statuts ne changent rien.
6. Écran : un bouton `data-testid="planner-max-production"` en tête du bloc Productions (`PiPlannerProductions.vue`). Désactivé, avec la raison dessous (`data-testid="planner-max-reason"`, `data-reason` = `noProductions`, `unknownBudget` ou `incomplete`), quand la disponibilité de la règle 4 l'impose. Au clic, `doesNotFit` affiche la même zone avec `data-reason="doesNotFit"`.
7. Sous le bouton, quand le budget est connu et qu'il y a des productions : ligne `data-testid="planner-max-usage"` (`data-planets`, `data-budget`) « N planètes sur M disponibles · profit par jour », profit = `summary.totalProfitPerDay`, marqué incomplet quand `profitIncomplete`. Elle suit le plan en direct (pas d'état propre) ; les colonnes « Planètes ajoutées » et « Profit par jour » de chaque ligne montrent le détail, et chaque objectif reste modifiable ensuite.
8. Textes en anglais et en français (`pi.planner.productions.*`), sans valeur codée en dur.

## Exemples chiffrés (futurs tests rouges)

Fixture `planetaryPlannerFixtures.ts` : Coolant P2 (défaut 120/jour), Mechanical Parts P2 (120), Robotics P3 (défaut 72), Broadcast Node P4 ; mode `perTier`, `daysBetweenRounds` 4, `PLANNER_ACCOUNT` avec `withMaxPlanets` pour fixer le budget. Les nombres d'usines par planète se calculent depuis `bestLayout` des fixtures (à dériver à la main par le test-writer, pas lus dans le code).

| # | Cas | Attendu |
|---|---|---|
| M1 | Coolant seul, budget 10 | objectif 15 600 si 13 usines tiennent par planète (130 usines × 120) ; 15 601 donnerait 11 planètes ; `totalPlanets` 10 |
| M2 | Coolant + Mechanical Parts, budget 10 | les deux P2 partagent les usines du tier : 7 800 chacun (65 usines chacun) |
| M3 | Coolant (défaut 120) + Robotics (défaut 72) | rapports `objectif / défaut` égaux à un arrondi entier près ; `totalPlanets ≤ budget` et un objectif + 1 sur la production la plus lente à saturer dépasse |
| M4 | Compte sans `maxPlanets` pour un personnage, ou compte absent | `unknownBudget`, objectifs inchangés |
| M5 | Rendement d'extraction absent pour un P0 d'un P1 fabriqué | `incomplete`, objectifs inchangés |
| M6 | Aucune production | `noProductions` |
| M7 | Budget 0 | `doesNotFit`, objectifs inchangés |
| M8 | Objectifs saisis avant le clic (ex. 5 000) | écrasés par le résultat |
| M9 | Écran : clic puis modification d'un objectif | la ligne d'usage suit (`data-planets` change), le bouton reste actif |
| M10 | Écran : bouton désactivé | `data-reason` correspond au statut, aucun objectif modifié au clic |

## Cas limites

Production dont tous les P1 sont achetés (aucune planète d'extraction) : le budget ne porte que sur les planètes d'usines. Mode `auto` : le mode effectif peut changer avec `m` ; le plan final est revérifié avec le mode courant. Même produit ajouté deux fois : deux productions, même facteur `m`.

## Accès et fraîcheur

Aucun identifiant reçu, aucune nouvelle donnée : emplacements du compte à la dernière lecture de `/planetary/planner/account` (skills synchronisés ; valeur absente = inconnue).

## Tests existants touchés

Aucun prévu (ajout d'un bouton et d'une action). À vérifier en phase rouge : tests de `PiPlannerProductions`/`PiPlannerTab` qui comptent des boutons ou des `data-testid`.

## Hors périmètre

Maximiser le profit plutôt que les planètes ; répartition inégale entre produits ; soustraire les colonies existantes du budget ; bouton « annuler » (le joueur ressaisit les objectifs).

## Décisions (mode nuit, 2026-12-22)

Budget = emplacements du compte (règle 1) ; proportion constante à partir des objectifs par défaut (règle 2) plutôt que des objectifs saisis, pour un résultat indépendant de l'état courant ; objectifs entiers.

## Glossaire

Ajout : **Production maximale** (Maximum production).
