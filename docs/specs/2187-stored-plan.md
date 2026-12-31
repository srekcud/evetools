# #2187 — Plan stocké : calculer une fois, resservir tant que les entrées ne changent pas

Statut : spec rédigée en mode nuit le 2026-12-31. Stockage Redis retenu par Sylvain le 2026-12-31. Phase rouge après la fusion de #2185 et #2186.

## Contexte
Sur un projet de réactions de 400 items (18 produits), mesuré le 2026-12-31 (#2182) : 1 570 requêtes par calcul de plan, `sourcing-decisions` (deux plans) 2 834 requêtes et environ 1,65 s à chaud. #2185 en retirerait environ 1 100 par plan (estimation de la mesure) : il resterait de l'ordre de 470 requêtes par plan.

## Écarts avec l'issue (vérifiés dans le code)
- Les compétences n'entrent pas dans le plan (`ProductionPlanRequest` n'en a pas).
- Les achats n'entrent pas dans le plan ; `sourcing-decisions` passe une liste de types à acheter (paramètres `buy`/`build`) à la place de la blacklist.
- La durée maximale de job n'entre pas dans `planOf` : elle découpe les lancements après coup (`LaunchJobSplitter`, `JobRunCaps`). À revérifier après #2186.
- `bom` et `place-actions` ne calculent le plan que si le projet a des jobs lancés.

## Règles
- R1. Périmètre : projets en **runs fixes** (#2186) dont `acceptsOutsideFavoriteSystem` est faux. Tout autre projet se comporte comme aujourd'hui.
- R2. L'invalidation est une **empreinte du plan**, pas des événements : à chaque lecture, la requête de plan (`ProductionPlanRequest`) est reconstruite, puis son empreinte cherche le plan stocké. Empreinte différente : le plan est calculé et stocké.
- R3. L'empreinte couvre toute la requête, la build SDE importée, la version de l'application (date du conteneur compilé) et l'indice de coût de **copie** des systèmes des structures du propriétaire (système favori de fabrication pour une structure sans système). Sans build SDE connue, rien n'est stocké. Le plan est compressé en Redis.
- R4. Un plan servi depuis le stock est égal au plan calculé avec les mêmes entrées (jobs, intermédiaires, feuilles, surplus, choix de structure, structure de copie). Aucune valeur affichée ne change.
- R5. Le point d'accès unique est `ProjectProductionPlanning` (`plannedProductionWithBlacklistOf`) : `planOf`, `planWithPurchasesOf` et la reconstruction de la BOM en profitent, lectures et écritures.
- R6. Stock, achats, contributions non approuvées, jobs, matches, prix et transport restent lus en direct : seul le plan est repris.
- R7. Un calcul qui échoue n'est pas stocké : la même erreur remonte à la lecture suivante.
- R8. Un plan stocké illisible est recalculé et remplacé, avec un log `warning` ; il ne fait pas échouer la lecture.
- R9. Au plus 4 plans stockés par projet (et propriétaire), dans une seule entrée du pool ; le plus ancien est évincé. Le seed des catégories de rigs et l'import SDE, même en échec, vident le pool.

## Entrées du plan et ce qui les change
| Entrée de la requête | Changée par |
|---|---|
| Cibles : produit, runs, ME, TE | lignes du projet, apports d'intermédiaire, option runs fixes (#2186) |
| Blacklist résolue | types et groupes du projet, contenu des groupes (SDE), `buy`/`build` |
| Stock de départ | contributions `material` approuvées sur des lignes de job |
| Structures | configurations du propriétaire (rigs, taxe, système, sécurité), suppression, SDE |
| Systèmes favoris et hub de courrier | réglages Industrie du propriétaire |
| Politique de sélection | options du projet (hors site, économie minimale) |
| Blueprints possédés | sync blueprints personnels et corpo, visibilité corpo, personnage principal |
| Stations par type de travail | réglages du projet |
| Runs des copies inventées | invention exclue, BPC déclarés, décrypteur, source d'invention, SDE |
| Recettes (hors requête) | import SDE |
| Indices de coût (hors requête) | sync toutes les 2 h |

## Exemples
| # | Situation | Attendu |
|---|---|---|
| E1 | Projet en périmètre, deux lectures sans changement | un seul calcul, deux plans égaux |
| E2 | Runs d'une ligne 196 → 200 entre deux lectures | recalcul, plan à 200 runs |
| E3 | Contribution approuvée de 500 unités d'un intermédiaire | recalcul, demande réduite de 500 |
| E4 | Taxe d'une structure du propriétaire 1 % → 3 % | recalcul |
| E5 | Sync blueprints : un original ME 10 apparaît | recalcul |
| E6 | Indice de coût de copie d'un système de structure 0,04 → 0,05 | recalcul |
| E7 | Nouvelle build SDE ou nouvelle version de l'application | recalcul, dans la même entrée du projet (R9) |
| E8 | Projet sans runs fixes, deux lectures | deux calculs, rien de stocké |
| E9 | Runs fixes avec `acceptsOutsideFavoriteSystem` vrai | deux calculs, rien de stocké |
| E10 | `sourcing-decisions` lu deux fois avec le même `buy=34` | deux calculs au premier appel, zéro au second |
| E11 | Même projet, `buy=34` puis `buy=35` | plans distincts, jamais l'un pour l'autre |
| E12 | Aucune structure de réaction configurée, puis une ajoutée | recalcul, le choix de structure apparaît |

## Cas limites
- Runs fixes activés ou désactivés : la requête change, ou le projet sort du périmètre.
- Deux lectures simultanées sans plan stocké : deux calculs, la dernière écriture gagne (résultats égaux).
- Projet supprimé : l'entrée expire seule.
- Cinquième plan d'un projet (runs, `buy`/`build`) : le plus ancien est évincé, et recalculé s'il est redemandé.
- Stockage indisponible : la lecture calcule comme aujourd'hui.

## Accès et fraîcheur
- Les contrôles d'accès restent dans les providers, avant toute lecture du plan (`assertAcceptedMember`). Le plan est celui du propriétaire, identique pour tous les lecteurs autorisés.
- La clé inclut le projet et le propriétaire ; aucune entrée n'est lisible par un identifiant venu de la requête HTTP.
- Ex-membre de corporation : ses blueprints corpo sortent de la requête comme aujourd'hui (`Character.corporationId`, rafraîchi à la connexion), donc l'empreinte change en même temps que le calcul direct.

## Tests existants
Aucune assertion ne change. `tests/Unit/Service/Industry/Project/ProjectServiceFactory.php` construit `ProjectProductionPlanning` et devra fournir la nouvelle dépendance.

## Hors périmètre
Projets sans runs fixes ou avec choix hors système favori (prix dans la sélection), Stockpile, lectures de prix, précalcul en tâche de fond, cache des réponses API.

## Décisions
- D1 (tranchée le 2026-12-31 : **A**) : où stocker le plan.
  - A, recommandée : pool Redis dédié, clé = projet + propriétaire, plans indexés par empreinte (R9), TTL 7 jours, `PlannedProduction` sérialisé. Pas de migration ; une perte de cache ne coûte qu'un recalcul.
  - B : table PostgreSQL (une ligne par projet et empreinte, payload, date). Survit au redémarrage de Redis ; demande une migration, une purge et une suppression avec le projet et le compte.
- D2 : empreinte plutôt qu'événements (environ dix sources d'écriture à câbler, un oubli servirait un plan faux). Retenue.
- D3 : périmètre R1. Retenu (recommandation de la session principale, plus l'exclusion hors système favori).
- D5 (tranchée le 2026-12-31 : **A** sans heure de calcul, aucun changement à l'écran) : ce que « plan figé » montre, maquette `docs/design/mockups/project-frozen-plan.html`. A, recommandée : mise à jour automatique (R1 à R8), heure du calcul en option. B : plan figé jusqu’à « Recalculer le plan » avec bandeau ; remplace R2 et impose le stockage en base (D1-B).
- D4, à vérifier avant la phase rouge : mesurer après #2185 le coût restant d'un plan et celui de la construction de la requête. Sylvain lance le lot malgré un gain attendu faible ; la mesure sert de référence avant/après.
