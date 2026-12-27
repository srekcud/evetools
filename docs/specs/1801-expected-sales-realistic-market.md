# #1801 — Expected sales on a market the product sells on in a reasonable time

Circuit `m`, mode nuit : décisions prises sur la recommandation prudente du lancement. **Première PR (#1812), front seulement** : la Bande ISK (`projectIskBand.ts`, `ProjectIskBand.vue`) calcule ses cellules depuis `SellForecast` (`GET /industry/projects/{projectId}/sell-forecast`), aucun endpoint ni migration. **Seconde PR (R7 à R10)** : la même règle côté PHP pour le profit prévisionnel de l'Atelier, sans endpoint ni migration. Montant affiché modifié : technicité 2 au moins (niveau 3 ici, code Industry).

## Contexte

La cellule **Ventes prévues** et la cellule **Profit estimé** valorisent la structure de vente du projet (`forecastNetRevenueOf`, `forecastProfitOf`). Depuis #1715 la cellule avertit (`SlowSale`, ambre) quand le plus long `daysToSell` de la structure dépasse 14 jours (`SLOW_SALE_DAYS_THRESHOLD`) et celui de Jita, mais le montant reste celui de la structure : 19,88 G pour une vente de 450 jours, 19,33 G à Jita en 12 jours.

## Règles

R1. Constante nommée `SLOW_SALE_JITA_RATIO = 3` (valeur proposée, à confirmer par Sylvain) dans `projectIskBand.ts`.

R2. Jita devient la valeur principale de **Ventes prévues** et de **Profit estimé** quand toutes ces conditions tiennent : un avertissement `SlowSale` existe (structure définie, délai de structure connu, supérieur à 14 jours et supérieur à celui de Jita) ; le délai de Jita (`jitaDays`) est connu ; le revenu net de Jita (`jitaNetRevenue`) est connu ; `structureDays > SLOW_SALE_JITA_RATIO × jitaDays` (strict).

R3. Alors : `amount` de **Ventes prévues** = `totals.jitaNetRevenue`, `market` = nul (la note affiche « Jita »), `amount` de **Profit estimé** = `totals.jitaProfit` moins le coût engagé, comme le profit de Jita d'un projet sans structure (`forecastProfitOf`). `slowSale` reste renseigné (même forme qu'avant).

R4. Les deux marchés restent visibles : la cellule **Ventes prévues** porte `jitaHeadline = {structureName, structureNetRevenue, structureDays, jitaDays}` (absent sinon). La vue remplace les deux lignes ambre de #1715 par : « Jita retenu, la structure de vente est trop lente · environ {jitaDays} j pour vendre » puis « {structureName} : {montant} en environ {structureDays} j » (montant inconnu : « inconnu »). Délais arrondis au jour supérieur.

R5. Sinon (condition de R2 non tenue) : comportement de #1715 inchangé, montants de la structure, avertissement ambre inchangé. Jamais de bascule sans délai de Jita ni sans revenu net de Jita connus ; aucune valeur par défaut.

R6. Seuls les projets avec structure de vente et prévision en attente de ventes sont concernés (la cellule **Encaissé** et le projet d'usage personnel n'ont pas de bascule).

## Exemples (plancher 14 j, N = 3)

| Structure | Jita | Résultat |
|---|---|---|
| 450 j | 12 j, 19,33 G | bascule : Ventes prévues 19,33 G « Jita », alternative structure 19,88 G en 450 j |
| 40 j | 12 j | bascule (40 > 36) |
| 36 j | 12 j | pas de bascule (36 = 3 × 12), avertissement ambre #1715 |
| 30 j | 40 j | aucun avertissement |
| 450 j | inconnu | pas de bascule, avertissement #1715 |
| 450 j | 12 j, revenu net Jita inconnu | pas de bascule |

R7. N = 3 confirmé par Sylvain (2026-12-27) et la même règle s'applique au profit prévisionnel de l'Atelier (`IndustryWorkshopProjectsProvider::profitOf`, `ViewerProfitShare::forecastOf`). Constat avant la PR : l'Atelier lisait Jita seul (`ProjectSellForecast::forecast(…, onJitaOnly: true)`, #570), donc la tuile divergeait de la bande dans l'autre sens (bande sur la structure quand elle n'est pas lente, Atelier toujours sur Jita).

R8. Une seule règle côté PHP, `ExpectedSaleMarket` (service pur) : `SLOW_SALE_DAYS_THRESHOLD = 14` et `SLOW_SALE_JITA_RATIO = 3`, mêmes noms et mêmes valeurs que `projectIskBand.ts`, figés par un test qui lit le fichier front. `sellsOnJita(SellForecast)` est vrai sans structure de vente, ou quand le plus long `daysToSell` de la structure (valeurs connues) est supérieur à 14, à `3 × jitaDays` (strict), avec `jitaDays` (plus long `daysToSell` connu de Jita) et `jitaNetRevenue` connus. Sinon la structure.

R9. Le profit prévisionnel de l'Atelier = revenu net du marché retenu (`ExpectedSaleMarket::netRevenueOf`) − coût du reste à produire − coût engagé. Revenu de la structure inconnu quand elle est retenue : `awaiting_sales` sans montant, jamais le revenu de Jita en repli. Projet sans structure de vente : Jita, comme avant.

R10. Exemples (plancher 14 j, N = 3) : structure 450 j / Jita 12 j → Jita ; 36 j / 12 j → structure ; 30 j / 40 j → structure ; 450 j / Jita inconnu → structure ; 450 j / 12 j sans revenu net Jita → structure ; sans structure → Jita.

## Hors périmètre

Carte `SellForecastCard`, onglet Finances, aide.

## Décisions

D1. N = 3 et plancher de 14 jours conservé (une structure de 6 jours contre 1 jour à Jita ne bascule pas).
D2. Bascule décidée sur le délai le plus long des produits de chaque marché, comme l'avertissement #1715.
D3. (remplacée) l'Atelier suit la même règle côté PHP, décision de Sylvain du 2026-12-27 (R7 à R10).
D4. Le calcul reste dupliqué PHP et front (deux contextes d'exécution), figé par un test de parité sur les deux constantes plutôt qu'une constante exposée par l'API.
D5. L'Atelier lit désormais le carnet de la structure de vente des projets qui en ont une (lecture en cache du comparateur de marchés, comme `sell-forecast`) : surcoût noté, à mesurer.
