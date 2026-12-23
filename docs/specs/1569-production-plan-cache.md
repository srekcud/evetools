# Spec 1569 : lectures du projet sans recalcul inutile (plan, conseil de stations, trajets)

Issue : #1569. Une PR. Niveau de technicité attendu : 3 (code Industry). Bloque #1572 (ligne en fin de spec).

## Contexte (mesuré, pas lu)

Harnais `var/measure/MeasurePlanTest.php` sur une copie jetable de la base de dev (`eve_app_testn1569`) : utilisateur de dev réel (159 structures, 74 blueprints possédés), 3 projets « 3 × Nomad » (250 lignes de BOM, 108 jobs), carnet Jita amorcé (5 609 types), catalogue de recettes mémoïsé comme en prod (en test, `BlueprintCatalog` est l'adaptateur SDE brut, sans mémoire), ESI simulée, une requête par noyau neuf, médiane de 3. Charge machine élevée : les durées varient du simple au double, les nombres de requêtes sont stables.

| Endpoint | Durée locale | Requêtes SQL | Dont plan | Prod (issue) |
|---|---|---|---|---|
| `overview` (3 projets) | 944 ms | 1 123 | 3 plans | 3,6 s |
| `work-stations` | 2 017 ms | 3 108 | 1 plan (~350 ms, 804 req.) | 2,2 s |
| `sourcing-decisions` | 596 ms | 925 | 2 plans (le 2e : ~10 ms) | 1,7 s |
| `transport-legs` | 1 166 ms | 2 191 | 1 plan | 1,45 s |
| `station-quantities` | 386 ms | 922 | 1 plan | 1,1 s |

Où va le temps (décomposition par service, même jeu) :
- **Le plan n'est calculé qu'une fois par endpoint** (deux pour `sourcing-decisions`, le second réutilise les lectures mémoïsées : ~10 ms). La cause supposée par l'issue (« le même plan recalculé dans cinq endpoints ») ne vaut qu'entre requêtes.
- Plan à froid : ~350 ms, 804 requêtes, presque toutes SDE (recettes et producteurs ~600, dogma des rigs 128+38). Plan à chaud dans la même requête : ~120 ms, 136 requêtes, dont 131 venant de `SdeRigCategories::categoryOf` (formule relue à chaque appel pour une réaction).
- `WorkStationAdvisor::advise` : ~1,6 s, 2 002 requêtes, dont 1 889 de `SdeRigCategories::categoryOf` (une par job × structure). Essai avec une mémoire de `categoryOf` : 138 requêtes, ~0,8 s restant, du calcul PHP (`breakdownOf` pour chaque job × structure, prix pondérés recalculés).
- `ProjectHaulLegs` : 392 + 392 requêtes `character_structure_access` / `cached_industry_jobs` (`statusOf` par personnage × lieu) et 250 `industry_project_purchases` (achats chargés ligne par ligne).
- `ProjectStationQuantities` : 108 requêtes `industry_project_job_matches` (liens chargés ligne par ligne) ; `ProjectWorkStations::lockOf` : 185 + 63 (liens et achats, par type de travail).
- Aucun appel ESI dans ces cinq lectures une fois le carnet Jita en cache.

Essai « mémoire de `categoryOf` » seule : overview 538 ms / 673 req., work-stations 1 121 / 1 050, sourcing 444 / 755, transport 841 / 2 022, station-quantities 353 / 728.

## Règles

1. **Catégorie de rig mémorisée par requête** : `SdeRigCategories::categoryOf(type, activité)` ne lit le SDE (formule, type) qu'une fois par couple dans une requête ; `reset()` (`kernel.reset`) vide cette mémoire et la carte des catégories par groupe. Même résultat, même exception pour une réaction sans formule (jamais retenue).
2. **Conseil de stations sans calcul répété** : dans un appel de `WorkStationAdvisor::advise`, le coût matières d'un job n'est calculé qu'une fois par (produit, activité, runs, multiplicateur de matériaux de la structure) et la valeur estimée (EIV) qu'une fois par (produit, activité, runs). Coût d'installation, transport et classement restent par structure. Mémoire locale à l'appel, jamais conservée entre deux appels (les prix changent toutes les heures).
3. **Accès aux structures des trajets en une lecture** : `ProjectHaulLegs` lit les preuves d'accès des personnages du lecteur une fois (`CharacterStructureAccessReader::proofsOf`, 2 requêtes) et calcule chaque statut en mémoire ; un lieu qui n'est pas une structure (`StructureIds::isStructure` faux) reste `Granted` sans lecture, comme `statusOf`.
4. **Collections des lignes chargées en une fois** : les providers `work-stations` (liens de jobs, achats), `station-quantities` (liens) et `transport-legs` (liens, achats) chargent ces collections pour toutes les lignes du projet, une requête par collection, avant tout parcours (`IndustryProjectParticipantRepository::loadBomLineCollections` reçoit la liste des collections ; par défaut liens et marques, l'aperçu ne change pas). Une collection déjà initialisée n'est pas relue.
5. **Pas de cache de plan entre requêtes** : le plan reste calculé à chaque lecture à partir de l'état courant ; aucune clé de version, aucun pool, aucune migration.
6. **Résultat identique** : mêmes réponses JSON des cinq endpoints, champ à champ, avant et après, sur les jeux des tests d'API existants.
7. Donnée manquante (prix, indice de coût, volume, formule) : même `Cost::unknown` ou même exception qu'aujourd'hui, jamais une valeur par défaut retenue en mémoire à la place.

## Exemples chiffrés (tests de compte, doubles comptants)

| # | Jeu | Avant | Après |
|---|---|---|---|
| E1 | `categoryOf(Fernite Carbide, réaction)` appelé 3 fois | 3 lectures de formule | 1 |
| E2 | E1 puis `reset()` puis un 4e appel | 4 | 2 |
| E3 | `categoryOf(Hail L, fabrication)` et `(Fernite Carbide, réaction)` | 1 + 1 | 1 + 1 (clés distinctes) |
| E4 | `advise` : 2 jobs du produit P à 10 runs, 4 structures aptes dont 3 au même multiplicateur | `MarketPrices::unitPricesFor` 8 appels | 2 |
| E5 | même jeu, recette de 3 matériaux | `AdjustedPrices::adjustedPriceOf` 24 appels | 3 |
| E6 | trajets : lecteur à 3 personnages, 4 structures + 1 station NPC | 24 requêtes d'accès | 2 ; station NPC `Granted` |
| E7 | `station-quantities` d'un projet à 108 lignes de job | 108 requêtes `industry_project_job_matches` | 1 |
| E8 | `transport-legs` d'un projet à 250 lignes | 250 requêtes `industry_project_purchases` | 1 |
| E9 | `work-stations`, 5 types de travail | 248 requêtes liens + achats | 2 |
| E10 | les cinq endpoints sur les jeux de leurs tests d'API | réponse R | R identique |

## Cas limites

- Réaction sans formule dans le SDE : l'exception remonte à chaque appel, rien n'est retenu (E1 ne s'applique pas).
- Deux structures de même type et mêmes rigs mais de sécurités différentes : multiplicateurs différents, deux calculs.
- Structure sans système (`solarSystemId` nul) : coût matières mémorisé, installation et transport inconnus comme aujourd'hui.
- Lecteur sans personnage : aucune lecture d'accès, `accessOf` vide comme aujourd'hui.
- Projet terminé : `ProjectHaulLegs` ne lit rien (inchangé).
- Deux requêtes successives dans le même worker : la seconde repart de mémoires vides.

## Accès et fraîcheur

Aucune donnée ne survit à la requête : mémoires réinitialisées par `kernel.reset` ou locales à un appel. Le plan, les prix, les indices de coût, les structures et le stock sont lus à chaque requête, donc jamais périmés. Les clés des mémoires ne portent que des données SDE ou de calcul, rien qui dépende du lecteur ; les preuves d'accès sont celles des personnages du lecteur seulement. Droits inchangés (`assertAcceptedMember`).

## Tests existants contredits

- `ProjectHaulLegsTest` (helper l. 210-213) : le stub `CharacterStructureAccess::statusOf` (tout `Granted`) ne sert plus ; le harnais doit fournir `proofsOf` avec des preuves `Granted` pour ses personnages (identifiant requis par `CharacterStructureProofs::keyOf`). Attendus inchangés.
- Aucun autre : `SdeRigCategoriesTest` (carte lue une fois), `WorkStationAdvisorTest` et ses scénarios (constructeur inchangé), `ProjectOverviewQueryCountApiTest` restent valables.
- Les comptes de requêtes en test fonctionnel ne reflètent pas la prod pour les recettes (alias `when@test` sur `SdeBlueprintCatalog`) : E7 à E9 ne comptent que des tables hors SDE.

## Hors périmètre

- Cache du plan entre requêtes (pool Redis, clé de version du projet) : voir Décisions.
- Cache inter-requêtes des lectures SDE (recettes, producteurs, dogma) : suite possible, voir Décisions.
- #1572 (création, setup en arrière-plan), `buildBom`, les processeurs.
- Mesure en production après déploiement (à faire par Sylvain, script du harnais).

## Décisions (mode nuit)

- **D1 — Pas de cache de plan par version de projet.** Le plan dépend de 13 entrées qui changent sans que le projet change : produits (runs, ME, TE), blacklist du projet ou achats décidés, politique hors système favori, stations choisies, stock d'intermédiaires (apports), blueprints possédés (sync horaire, divisions corpo visibles, personnages), structures du propriétaire (rigs, sécurité, système, suppression), systèmes favoris et hub de courrier, indices de coût (2 h), prix ajustés (24 h), carnet Jita (1 h, quand la politique accepte hors système), distances de saut, SDE et version du code. Une empreinte de ces entrées coûte presque la lecture qu'elle évite (structures et SDE) et un oubli afficherait des quantités périmées. Retenu : mémoires par requête et correction des points chauds (règles 1-4), sans migration ni risque de périmé.
- **D2 — Objectif < 500 ms.** Estimation locale après les règles 1-4 : work-stations ~0,6 s, transport-legs ~0,5 s, sourcing ~0,45 s, station-quantities ~0,33 s, overview ~0,5 s ; le plancher est le plan à froid (~250-350 ms, ~600 requêtes SDE). Le rapport prod / local varie de 1,2 à 2,8 selon l'endpoint : [À CONFIRMER par la mesure prod]. Si la prod reste au-dessus de 500 ms, ouvrir une issue « lectures SDE en cache entre requêtes, clé = build SDE importée (`SdeBuildState`) » : sans risque de périmé, mais un couplage Redis du SDE à décider à part.
- **D3 — Pas de nouvelle mémoire de plan par requête** dans les providers : chaque endpoint calcule déjà au plus un plan complet.

## #1572

#1572 peut compter sur des lectures `work-stations` et `sourcing-decisions` toujours à jour, sans cache à préchauffer ni à invalider, mais pas sur un plan déjà calculé à la création : le gain de « Valider et démarrer » reste à son propre lot.
