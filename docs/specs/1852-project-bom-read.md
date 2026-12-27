# #1852 — Lecture de la BOM d'un projet

## Constat (mesuré)

`GET /api/industry/projects/{id}/bom`, projet de 257 lignes avec 90 jobs liés : 546 requêtes à chaud, dont 520 répétées par ligne.

| Source | Requêtes |
|---|---|
| `IndustryProjectBomLine::getPurchases()` chargé ligne par ligne | 257 |
| `IndustryProjectBomLine::getJobMatches()` chargé ligne par ligne | 145 |
| `IndustryActivityProductRepository::findBlueprintForProduct` (`PlanningBlueprintNames::byKey`) | 118 |

## Règles

1. La réponse ne change pas : mêmes lignes, mêmes champs, mêmes valeurs, mêmes achats, jobs liés et noms de blueprint.
2. Les achats, les jobs liés et les marques de toutes les lignes du projet sont chargés en un nombre de requêtes indépendant du nombre de lignes (`ProjectBomProvider`, avant toute lecture des lignes par `ProjectContainerFulfillment`).
3. Les blueprints des lignes à fabriquer sont résolus en une requête par activité (manufacturing, reaction), quel que soit le nombre de produits : `IndustryActivityProductRepository`, nouvelle méthode « blueprint type id par produit ».
4. Choix du blueprint inchangé : plusieurs blueprints pour un produit, la plus grande quantité produite gagne, et un warning est journalisé avec produit, activité, nombre et quantité retenue.
5. Un produit sans blueprint reste sans nom (clé absente).

## Cas limites

- projet sans ligne : aucune erreur, liste vide ;
- ligne sans achat ni job lié : tableaux vides ;
- même produit sur plusieurs lignes : chaque ligne reçoit le nom.

## Hors périmètre

`ProjectContainerFulfillment`, `LaunchedJobNeeds`, `ProjectJobLocationResolver`, plan de production, front, ordre de chargement de la page.
