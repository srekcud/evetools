# #1708 (suite) : les lectures secondaires de la page projet partent après l'aperçu

## Contexte

Reste de #1708 après la PR #1725 (lectures en vol partagées, invention lue une fois, vérification des containers lue à l'ouverture de la BOM). Spec précédente : `docs/specs/1708-project-page-read-bursts.md`.

Attendu de l'issue : l'aperçu de la page (en-tête, cockpit) visible en moins de 3 s, les lectures secondaires chargées une fois l'aperçu affiché ou à l'ouverture de leur section. Aujourd'hui `GroupIndustryDetail.vue` lance au montage, en même temps que le projet et le cockpit : `station-quantities`, `place-actions`, `sales`, `distribution` (via `refreshFlow`), puis `sell-forecast` (watcher) et `transport-legs` (watcher `transportShown`) dès que leurs données arrivent. Sous cette concurrence chaque lecture ralentit les autres (mesure prod du 2026-12-25).

Termes : **aperçu** = lectures du projet (`P`) et du cockpit. **Lectures secondaires** = `station-quantities`, `place-actions`, `sales`, `distribution`, `transport-legs`, `sell-forecast`. La BOM, les membres et l'invention restent lus au montage (hors périmètre de cette PR, déjà dédoublonnés par #1725).

## Règles

1. **Départ différé.** Au montage, aucune lecture secondaire ne part avant que les lectures du projet et du cockpit soient terminées (succès ou échec : un aperçu en erreur ne bloque pas les autres lectures).
2. **Une seule lecture par endpoint pour un chargement de page.** Après le départ différé, chaque endpoint secondaire est lu une fois : `transport-legs` une fois (une seule des deux sources, `refreshFlow` ou le watcher `transportShown`, déclenche la lecture), `sell-forecast` une fois (le watcher n'attend que la fin du premier lot secondaire, donc ni lecture à l'arrivée du projet seul, ni relecture à l'arrivée de la distribution ; si la carte de prévision de la section finances a déjà lu la prévision du projet, le départ du watcher ne la relit pas).
3. **Section ouverte au montage.** `?tab=distribution` charge `distribution` et `sales` immédiatement, avant l'aperçu, comme aujourd'hui, et le départ différé ne les relit pas (aujourd'hui `sales` est lue deux fois dans ce cas).
4. **Événement avant le départ différé.** Un événement Mercure, une reconnexion ou une sync `industry-project` reçu avant le départ différé ne lance pas les lectures du flux (le départ différé, postérieur à l'événement, lira une donnée au moins aussi récente). Les lectures d'aperçu de l'événement (projet, BOM, cockpit…) partent comme aujourd'hui.
5. **Événement après le départ différé.** Comportement inchangé : `refreshFlow` relit le flux, `groupProjectRefreshes.ts` n'est pas modifié, chaque lecture d'événement garde `fresh: true`. Aucune donnée affichée n'est plus vieille qu'un événement reçu.
6. **Section ouverte plus tard.** Ouvrir l'onglet `distribution` avant le départ différé charge ses données tout de suite (comportement actuel du watcher de l'onglet).

## Exemples (tests rouges)

Compte des appels `apiRequest` par chemin, page montée sans `?tab`, projet en cours sur plusieurs stations, réponses de `P` et du cockpit retenues puis libérées.

| Scénario | Endpoint | Attendu | Aujourd'hui |
|---|---|---|---|
| Lectures `P` et cockpit retenues | `station-quantities`, `place-actions`, `sales`, `distribution`, `transport-legs`, `sell-forecast` | 0 tant que retenues | 1 chacun, sauf les deux dernières (0, elles attendent le projet) |
| Seul le cockpit retenu (`P` lu) | idem | 0 | `sell-forecast` 1 (elle part dès que `P` est lu) |
| `P` et cockpit libérés | `station-quantities`, `place-actions`, `sales`, `distribution` | 1 chacun | 1 chacun |
| Même scénario | `transport-legs` | 1 | 1 |
| Même scénario | `sell-forecast` | 1 | 1 (garde) |
| Cockpit en échec | `station-quantities`, `distribution` | 1 chacun | 1 chacun |
| Montage avec `?tab=distribution`, `P` et cockpit retenus | `distribution`, `sales` | 1 chacun, avant la libération | `sales` 2 |
| Montage avec `?tab=distribution`, après libération | `sales` | 1 au total | 2 |
| `status_changed` reçu pendant que `P` est retenu | `station-quantities`, `transport-legs` | 0 avant libération, puis 1 chacun | 1 avant libération |
| `status_changed` reçu après le montage complet | `station-quantities`, `distribution` | 1 chacun de plus (relecture fraîche) | idem |

## Cas limites

- Projet en `draft` : pas de `transport-legs` (règle de `showsTransportSection`), inchangé.
- Projet à usage personnel : pas de `sell-forecast`, inchangé.
- Lecture d'aperçu qui échoue : le départ différé a lieu, aucune valeur plausible n'est inventée (les stores gardent leurs états d'erreur).
- `flowLoaded` passe à vrai à la fin du lot secondaire, plus à la fin du lot de montage.

## Accès et fraîcheur

Mêmes endpoints, mêmes contrôles côté API, aucun identifiant nouveau, aucune mise en cache : seul l'ordre des lectures change.

## Tests existants à vérifier

Les tests de vue `groupIndustryDetail*.spec.ts` qui comptent `station-quantities`, `distribution`, `sales`, `sell-forecast`, `transport-legs` après le montage (`SingleReads`, `EventCoalescing`, `TransportSection`, `SellForecast`, `SalesFetch`, `FreshReads`) : le montage complet (`mountCockpitDetail` vide les promesses) donne les mêmes comptes ; un test qui lit une valeur avant la fin de l'aperçu est à réécrire.

## Hors périmètre

- Temps de réponse côté serveur (#1569), nombre de workers.
- Différer BOM, membres, invention.
- Lire chaque section seulement à son ouverture (changement d'affichage de l'aperçu : le flux, la bande ISK et le transport s'affichent à l'ouverture de la page).
- Mesure prod (logs Caddy, workers/CPU) : après le déploiement de V0.37, l'issue reste ouverte.

## Décisions (mode nuit, 2026-12-26)

- Différer après l'aperçu plutôt qu'à l'ouverture de chaque section : le flux, la bande ISK et le transport sont affichés d'office, les replier ne les rend pas secondaires.
- Événement avant le départ différé : on n'ajoute pas de lecture, le départ différé suffit (option la plus prudente pour la fraîcheur : il part après l'événement).
- Aucune règle de `groupProjectRefreshes.ts` ne change ; glossaire : aucun terme ajouté.
