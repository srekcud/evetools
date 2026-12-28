# #1863 : lecture groupée des parts du plan d'un projet

## Contexte

La page projet lit les quantités par station et les courses de transport dans deux requêtes ; les courses recalculent les quantités. La page de préparation lit les stations de travail et les décisions d'approvisionnement dans deux requêtes parallèles qui relisent les mêmes données SDE. Un cache de plan entre requêtes est refusé (#1569, 2026-12-27).

Écart avec l'issue : aucune page n'appelle les quatre lectures à la fois. La page projet lit les quantités et les courses (et, dans son encart des choix de démarrage `ProjectStartupChoices.vue`, les stations et les décisions), la page de préparation les stations et les décisions. L'endpoint prend donc la liste des parts voulues : lire les quatre à chaque fois ajouterait du travail à chaque page.

Les décisions d'approvisionnement ne partent pas du même plan que les stations de travail (univers sans liste noire du projet, puis recalculs) : la lecture groupée partage les lectures, pas le résultat du plan.

Mesure locale avant (projet Nomad de 257 lignes, médiane chaude) : work-stations 679 ms, sourcing-decisions 437 ms, transport-legs 416 ms, station-quantities 344 ms.

## Règles

1. `GET /api/industry/projects/{projectId}/plan-reads?parts=a,b` renvoie `id`, `workStations`, `sourcingDecisions`, `stationQuantities`, `transportLegs`, `errors`.
2. Parts admises : `workStations`, `sourcingDecisions`, `stationQuantities`, `transportLegs`. Sans `parts`, les quatre. Un nom inconnu ou `parts=` vide : 400.
3. Une part non demandée vaut `null` et n'est pas calculée.
4. Une part demandée est identique au corps JSON de l'endpoint existant correspondant (`work-stations`, `sourcing-decisions` sans `buy` ni `build`, `station-quantities`, `transport-legs`), mêmes clés, mêmes valeurs, mêmes `null`.
5. Toutes les parts sont calculées dans une seule portée `ReadScopeMemory` de la requête. Aucun cache entre requêtes. `ProjectStationQuantities::of` est mémorisé dans cette portée (les courses le rappellent). Une erreur 500 d'une part fait échouer toute la réponse.
6. Si `workStations` ou `sourcingDecisions` répond 422 sur son endpoint, la lecture groupée répond 200, la part vaut `null` et `errors.<part>` porte le même message. Les autres parts sont rendues. `errors` est un objet vide sinon.
7. `transportLegs` demandé avec `stationQuantities` sur un projet dont les quantités citent moins de 2 `locationId` distincts non nuls : `null` sans calcul (même règle que `isMultiStation` du front). Demandé seul : toujours calculé.
8. Les quatre endpoints existants restent inchangés (compagnon, préchargement, vue station, rechargements d'une seule part les utilisent).

## Front

- Page de préparation : au chargement, un seul appel `plan-reads` avec `workStations,sourcingDecisions` (`workStations` seul en mode `edit=stations`). Les relectures (choix d'achat, changement de politique) gardent leurs endpoints. Les erreurs de `errors` alimentent les mêmes messages qu'aujourd'hui.
- Encart des choix de démarrage : un seul appel `plan-reads` avec `workStations,sourcingDecisions`, mêmes messages d'erreur par part.
- Page projet : quand la lecture du flux veut les quantités et que le statut montre la section transport (`showsTransportSection`), un seul appel `plan-reads` avec `stationQuantities,transportLegs`, sans second appel `transport-legs`. Sinon, endpoint `station-quantities` comme aujourd'hui. Un échec de la lecture groupée met les deux stores en erreur ; la section transport se masque alors, seul le message des quantités s'affiche (conséquence de la règle d'affichage actuelle).
- Une réponse dépassée par une lecture plus récente est ignorée, comme aujourd'hui.

## Exemples

| Entrée | Sortie attendue |
|---|---|
| `parts=workStations,sourcingDecisions` | les deux parts égales aux endpoints ; `stationQuantities` et `transportLegs` à `null` ; `errors` vide |
| `parts=stationQuantities,transportLegs`, projet à 2 stations | les deux parts égales aux endpoints |
| même demande, projet à 1 station | `stationQuantities` rendu, `transportLegs: null` |
| `parts=transportLegs`, projet à 1 station | part égale à l'endpoint |
| sans `parts` | les quatre parts |
| `parts=bom` | 400 |
| plan impossible à calculer, quatre parts | `workStations` et `sourcingDecisions` à `null` avec leur message dans `errors` ; les deux autres comme leurs endpoints |

## Accès et fraîcheur

`assertAcceptedMember`, comme les quatre endpoints : anonyme 401, non-membre et invitation en attente 403, projet inconnu 404, avant tout calcul. Aucune donnée nouvelle n'est exposée. Les courses restent calculées pour le lecteur connecté.

## Tests existants touchés

Tests front qui simulent `work-stations`, `sourcing-decisions`, `station-quantities` ou `transport-legs` au chargement des pages projet et préparation : adapter le bouchon pour répondre aussi à `plan-reads`, sans affaiblir les assertions.

## Hors périmètre

`bom`, `chain`, `cockpit`, `place-actions` (calculent aussi un plan), rafraîchissements Mercure (#1866), cible de 500 ms en prod.

## Décisions

- Paramètre `parts` plutôt que quatre parts imposées.
- Endpoints existants conservés.
- Latence de la page de préparation (deux lectures parallèles devenues séquentielles) : à mesurer après, chiffres dans la PR.
- Règle 7 reprise du front pour ne pas calculer les courses d'un projet à une station.
