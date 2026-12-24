# #1570 — Lecture d'invention d'un projet : sans ESI dans la requête, sans recalcul inutile

Issue : `GET /api/industry/projects/{id}/invention` (3 s médian, pointe à 25 s en prod). Circuit m, niveau 3 (code Industry).

## Constat (code lu)

- `ProjectInventionComparator::compare` appelle `ProfitMarginService::analyze` par produit. `analyze` calcule aussi les prix de vente (Jita avec repli ESI à la demande, structure, contrats), le volume journalier (historique ESI à la demande), les marges, les matériaux et les étapes d'installation. La lecture n'en garde que le bloc `invention`, et retire `bestMargin` de chaque option.
- `inventionDetails` lance un `costOf` complet pour l'option sans décrypteur et pour chaque décrypteur. Chaque `costOf` relit la recette d'invention dans le SDE (4 requêtes) ; `Decryptors::all()` relit les attributs dogma de chaque décrypteur pour chaque produit.
- Les décrypteurs et les reliques ne sont pas dans le carnet Jita synchronisé (`getIndustryMaterialTypeIds`) : leur prix passe par `fetchOnDemandOrderBooks` (ESI dans la requête, cache de 5 min), d'où la pointe à 25 s.

## Règles

R1. La lecture d'invention n'appelle jamais l'ESI : ni prix Jita à la demande, ni historique de volume. Elle n'appelle plus `getWeightedSellPricesWithFallback`, `getAverageDailyVolumes`, ni les prix de structure ou de contrat.

R2. `ProfitMarginService::analyzeInvention` renvoie le bloc `invention` (mêmes clés que `analyze`, sans `bestMargin` dans les options) sans calculer vente, volume, marges, matériaux ni étapes d'installation. `analyze` reste inchangé pour ses autres appelants.

R3. Prix des matériaux de cette lecture : carnet Jita synchronisé seul (`getWeightedSellPrices`). Un type absent du carnet est un prix inconnu (`MissingData::marketPrice`, `unknownReason: missing_market_price` déjà géré par le front), jamais 0 ni une valeur par défaut. Un nouveau port `CachedJitaMarketPrices` (implémente `MarketPrices`) porte ce comportement ; `ProductionCostRequest::$cachedPricesOnly` le sélectionne, `ProductionCostCalculator` reçoit ce port en dernier argument optionnel (`$cachedMarketPrices`).

R4. Chaque type absent du carnet est demandé en différé : `MissingJitaPriceRefresher::request` poste un message `RefreshJitaPrices` (transport `async`) portant les typeIds, au plus une fois par type et par fenêtre de 5 min (même durée que le cache à la demande). Le gestionnaire appelle `JitaMarketService::refreshPricesForTypes`, qui fusionne les carnets dans le cache principal. La lecture suivante lit le prix.

R5. La synchronisation du carnet Jita inclut les décrypteurs (groupe 1304) et les reliques (blueprints d'invention sans fabrication), pour que ces types ne soient plus jamais « absents » après la synchronisation horaire.

R6. La recette d'invention d'un produit est lue une fois par produit (`ProductionCostCalculator::inventionRecipeOf`), transmise aux 9 `costOf` par `ProductionCostRequest::$inventionRecipe`. La liste des décrypteurs est lue une fois par lecture, pas par produit (le comparateur la passe à `analyzeInvention`).

R7. Sortie de l'API inchangée : mêmes champs, mêmes valeurs quand tous les prix sont dans le carnet.

## Exemples

| Cas | Résultat |
|---|---|
| Matériau dans le carnet | prix pondéré comme avant, `unknownReason` null |
| Décrypteur absent du carnet | `decryptorCost` null, `inventionCost` null de l'option, `unknownReason` `missing_market_price`, message `RefreshJitaPrices` posté avec son typeId |
| Même type absent deux lectures de suite dans les 5 min | un seul message |
| 17 tentatives d'invention planifiées, 3 runs | une lecture de recette d'invention par produit, une lecture des décrypteurs |

## Hors périmètre

- Les autres lectures (marges, achat contre fabrication, sourcing) gardent le repli ESI à la demande : `JitaMarketPrices` et `analyze` inchangés.
- Pas de notification Mercure : le rafraîchissement n'est pas une action de l'utilisateur, la lecture signale déjà l'inconnu et la suivante lit le prix.
- La cible de 500 ms n'est pas mesurable en local (pas de SDE complet) : à mesurer en prod après la mise en ligne.
- Partage de la mémoire des recettes entre options (déjà couvert par `MemorizedBlueprintCatalog`).

## Décisions ouvertes (tranchées en autonomie, au journal)

1. Pas de Mercure pour le rafraîchissement différé.
2. `JitaMarketPrices` reste avec repli ESI pour les autres lectures (changement global reporté, il invalide dix tests de l'adaptateur et change le comportement de pages non visées).
