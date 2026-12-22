# #1521 — L'onglet Projets charge lentement

Circuit `circuit:m`, mode nuit. Investigation chiffrée dans `.claude/tasks/loop-2026-12-22.md` (lignes `[#1521]`).

## Constat mesuré

| Constat | Preuve |
|---|---|
| Le préchargement de #1500 lit `GET /industry/projects` mais jette la liste (ids seulement, projets terminés filtrés) ; il ne lit ni `/industry/projects/available` ni `/industry/projects/overview`. L'onglet Projets ne profite donc jamais du préchargement, et le préchargement est optionnel. | `projectPreload.ts::loadActiveProjects`, `startupRefresh.ts` |
| `GroupIndustryList.fetchProjects` enchaîne en série `fetchMyProjects`, `fetchAvailableProjects`, `fetchProjectOverviews` : la durée est la somme des trois, `isLoading` reste vrai jusqu'à la dernière. | `GroupIndustryList.vue::fetchProjects` |
| `GET /industry/projects/overview` fait 1 034 requêtes SQL (600 à 790 ms) pour 12 projets de ~165 lignes BOM : 422 chargements paresseux de `IndustryProjectJobMatch` et 422 de `IndustryProjectBomLineMark`, un par ligne job (`LaunchJobActions::actionsOf` appelle `getCountedRuns`/`getDeliveredRuns`, par participant). Le nombre de requêtes croît avec les lignes BOM. | mesure locale base de test isolée |

## Règles

1. `ProjectOverviewCollectionProvider::provide` initialise, avant de calculer les aperçus, les collections `jobMatches` et `marks` de toutes les lignes BOM des projets du membre, avec une requête par collection quel que soit le nombre de projets ou de lignes (méthode `IndustryProjectParticipantRepository::loadBomLineCollections`, dépôt déjà injecté dans le provider, sur le modèle de `IndustryProjectParticipantRepository::loadListedCollections`).
2. Le nombre de requêtes SQL de `GET /industry/projects/overview` ne dépend plus du nombre de lignes job : pour un même nombre de projets, ajouter des lignes job à chaque projet n'ajoute aucune requête.
3. La réponse de `GET /industry/projects/overview` est strictement identique à celle d'avant (mêmes `flow`, `awaited`, `team`, mêmes comptes) : les tests existants `ProjectOverviewApiTest` et `ProjectOverviewCollectionProviderTest` restent verts sans modification d'assertion.
4. `GroupIndustryList.fetchProjects` lance les trois lectures (`fetchMyProjects`, `fetchAvailableProjects`, `fetchProjectOverviews`) en parallèle ; `isLoading` passe à `false` quand les trois sont terminées ; l'erreur affichée reste `myProjectsError ?? availableProjectsError` (la première non nulle dans cet ordre).
5. Les trois lectures partagent `groupProjectStore.error` et `loading` : une lecture en parallèle ne doit pas effacer l'erreur d'une autre. Les erreurs sont donc lues dans le résultat de chaque lecture, pas dans l'état partagé après coup (`fetchMyProjects` et `fetchAvailableProjects` renvoient l'erreur ou `null`).
6. Le bouton d'actualisation (`@click="fetchProjects"`) suit les mêmes règles.

## Exemples chiffrés

| Cas | Avant | Attendu |
|---|---|---|
| Overview, 12 projets, 4 lignes chacun | 234 SQL | borné, même ordre que 12 × constante |
| Overview, 12 projets, 165 lignes chacun | 1 034 SQL | égal au cas précédent à ±0 requête |
| Onglet, 3 lectures de 200, 150 et 600 ms | 950 ms | ~600 ms (la plus lente) |
| `fetchMyProjects` échoue, les deux autres réussissent | erreur de la liste affichée | idem, les deux autres résultats sont conservés |
| `fetchMyProjects` et `fetchAvailableProjects` échouent | erreur de la liste | erreur de la liste (la première) |

## Cas limites

- Aucun projet : le provider renvoie `[]` sans requête de chargement.
- Projet terminé ou brouillon : aucune ligne job active, le chargement groupé ne change pas la réponse.
- Ligne job sans match ni marque : collections vides, `getCountedRuns` renvoie 0 comme avant.

## Hors périmètre

- Le préchargement de #1500 ne garde pas la liste ni l'aperçu : pas de cache de liste au démarrage dans cette PR (le gain vient du serveur et du parallélisme, et le préchargement est optionnel).
- Les ~12 requêtes constantes par projet de l'overview (stations, transferts, lectures de containers) et le N+1 de 1 requête par projet de `GET /industry/projects` : mesurés (137 à 260 ms pour 12 projets), non traités.
- `GET /industry/projects/available` : 1 requête quand personne n'a de projet publié dans la corporation, non mesuré plus loin.

## Décisions ouvertes

Aucune. Mesure en production à faire par Sylvain après déploiement (une ligne dans « Actions Sylvain » du journal).
