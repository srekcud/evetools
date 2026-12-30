# #2064 — Reload only the project panels that an event changes

Front only, no API or migration. Mode nuit : questions tranchées sur la recommandation (section Décisions).

## Contexte

La page projet filtre ses rechargements par action (`groupProjectRefreshes.ts`, `flowReadsFor`). Les neuf panneaux de `components/group-industry/` ne le font pas : chacun s'abonne à `useCoalescedGroupProjectEvents` avec un callback qui relit tout quelle que soit l'action, et possède un second `watch` sur la synchro `industry-project` qui relit sans coalescence et sans pause onglet caché. Les stores `workshopProjects` et `actions` relisent aussi à chaque synchro `industry-project`, même page non affichée.

Panneaux concernés (identifiant de panneau) : `sourcing` (MaterialSourcing), `mineralPlan` (MineralPlanPanel), `courier` (ProjectCourier), `purchases` (ProjectPurchasesToDeliver), `chain` (ProductionChain, relit chaîne, synchro des jobs et « à fournir »), `research` (ProjectResearch), `planning` (ProjectFlowPlanning), `reactionSteps` (ProjectReactionSteps), `stockProposal` (IntermediateStockProposal).

## Règles

1. `groupProjectRefreshes.ts` exporte `ProjectPanel` (les neuf identifiants), `EVERY_PROJECT_PANEL` et `panelsToReloadOn(actions: string[]): ProjectPanel[]` : union dédoublonnée des panneaux de chaque action.
2. Une action absente de la table recharge `EVERY_PROJECT_PANEL` (même défaut sûr que `flowReadsFor`). Une liste vide d'actions renvoie une liste vide.
3. Table (action → panneaux) :
   - `sale_recorded`, `sale_updated`, `sale_deleted`, `fees_updated`, `transfer_received`, `structure_access_changed`, `member_joined`, `member_accepted` : aucun panneau (ces écrans ne montrent ni ventes, ni frais, ni règlement) ;
   - `station_transfer_changed` : `courier`, `planning`, `purchases` ;
   - `line_reserved` : `sourcing`, `planning`, `courier`, `purchases` ;
   - `member_left`, `contribution_*` (submitted, approved, rejected, updated, withdrawn, synced, valued), `unclaimed_stock_allocated`, `surplus_stored`, `jobs_detected`, `jobs_finished`, `line_blueprint_changed`, `status_changed` : tous les panneaux.
4. Un composable `useProjectPanelReload(projectId, panel, reload)` (dans `composables/`) remplace, dans chacun des neuf panneaux, l'appel à `useCoalescedGroupProjectEvents` et le `watch` sur `industry-project`. Il s'appuie sur `useCoalescedGroupProjectEvents` (fenêtre de 3 s, pause onglet caché, un seul rechargement en vol) :
   - un lot d'actions ne déclenche `reload` que si `panelsToReloadOn(lot)` contient le panneau ;
   - une synchro `industry-project` dont `data.projectId` est celui du projet entre dans la même file via `enqueue('industry_project_synced')`, et recharge tous les panneaux ; une synchro d'un autre projet est ignorée.
5. `reload` d'un panneau garde ce qu'il lisait avant (ex. `chain` : chaîne, synchro des jobs, « à fournir »). Les `watch` sur `market-structure`, `character-assets`, `corporation-assets` et `useRefetchOnReconnect` ne changent pas.
6. Store `actions` (badge de la navigation, lu sur toutes les pages) : la synchro `industry-project` passe par `useCoalescedGroupProjectEvents(() => null, …)` + `enqueue` : une lecture par fenêtre de 3 s, aucune lecture onglet caché, reprise à la visibilité. `fetchActions` garde son partage de lecture en vol.
7. Store `workshopProjects` : une synchro `industry-project` pose `isStale = true` et ne lit pas. `fetchWorkshopProjects` remet `isStale` à `false` au début de la lecture. `IndustryWorkshop.vue` (page affichée) relit quand `isStale` passe à `true`, et lit déjà au montage. Rouvrir l'atelier après une synchro manquée lit donc une seule fois.
8. `IndustryTodo.vue` et `StationView.vue` gardent leur watcher : leur page est montée, donc affichée. Hors périmètre.

## Exemples chiffrés (ce seront les tests rouges)

| Entrée | Sortie attendue |
|---|---|
| `panelsToReloadOn(['sale_recorded'])` | `[]` |
| `panelsToReloadOn(['sale_updated', 'fees_updated', 'member_joined'])` | `[]` |
| `panelsToReloadOn(['station_transfer_changed'])` | `courier, planning, purchases` |
| `panelsToReloadOn(['line_reserved', 'station_transfer_changed'])` | `sourcing, planning, courier, purchases` (sans doublon) |
| `panelsToReloadOn(['contribution_approved'])` | les neuf panneaux |
| `panelsToReloadOn(['sale_recorded', 'an_unknown_action'])` | les neuf panneaux |
| `panelsToReloadOn([])` | `[]` |
| panneau `sourcing` monté, événement `sale_recorded` | 0 lecture `material-sourcing` |
| panneau `sourcing` monté, événement `contribution_approved` | 1 lecture |
| panneau `courier` monté, événement `line_reserved` puis synchro `industry-project` du projet dans la fenêtre de 3 s | 1 lecture (première immédiate), la seconde attend la fin de la fenêtre |
| panneau monté, synchro `industry-project` d'un autre projet | 0 lecture |
| onglet caché, trois synchros du projet, puis retour visible | 0 lecture cachée, 1 lecture à la visibilité |
| store `actions`, 3 synchros en 1 s | 1 lecture immédiate, 1 à la fin de la fenêtre de 3 s ; onglet caché : 0 lecture, 1 à la reprise |
| store `workshopProjects`, synchro | 0 lecture, `isStale === true` ; `fetchWorkshopProjects()` → `isStale === false` |
| atelier monté, synchro | 1 lecture `workshop-projects` ; atelier non monté : 0 |

## Cas limites

- Événement de groupe et synchro dans la même fenêtre : un seul lot, une seule lecture par panneau.
- Lecture en vol au moment de l'événement : l'événement attend la fin (comportement existant du coalesceur), pas de lecture parallèle.
- Changement de `projectId` du panneau : le filtre lit l'identifiant courant à chaque événement.
- Synchro `industry-project` sans `data.projectId` : ignorée par les panneaux (comportement actuel), lue par les stores.

## Accès et fraîcheur

Aucun nouvel endpoint, aucune donnée nouvelle : mêmes lectures, moins fréquentes. Fraîcheur : un panneau dont l'action ne le concerne pas reste sur sa dernière lecture, rafraîchie au retour sur la page, à la reconnexion Mercure ou au prochain événement qui le concerne. Écran « atelier » : lu au montage et à chaque synchro tant qu'il est affiché.

## Tests existants contredits ou modifiés

- `tests/stores/industryWorkshopProjects.spec.ts` « reloads the rows when the industry project event is received » : devient « marks the rows stale and does not read until the workshop is shown » (la lecture à la synchro n'a plus lieu hors page affichée) ; l'assertion de relecture se déplace dans un test sur `IndustryWorkshop`.
- Les specs de panneaux qui émettent une synchro `industry-project` et attendent une lecture (`productionChainRealtime`, `intermediateStockProposalRefresh`, etc.) restent vraies : la première lecture de la fenêtre est immédiate.

## Hors périmètre

Page projet principale (`useGroupIndustryDetailRefresh`, déjà filtrée), `IndustryTodo`, `StationView`, `GroupCompanionHost`, fenêtre de coalescence (3 s inchangée), backend (la synchro `industry-project` reste générique : le filtrer par cause demande un champ d'action côté Mercure, voir #1866).

## Décisions (nuit)

- Table conservative : tout ce qui touche au stock, aux jobs, aux blueprints ou aux membres partants recharge tout ; seules les actions sans lien avec ces panneaux n'en rechargent aucun.
- `member_left` recharge tout (retrait de contributions possible) ; `member_joined` et `member_accepted` aucun.
- Store `actions` non rendu paresseux : son compteur est affiché dans la navigation de toutes les pages ; coalescé et mis en pause caché seulement.
- Aucun réglage, champ ni écran retiré.

## Termes du glossaire

Aucun ajouté : « panneau » reste un terme d'interface, sans entrée du glossaire.
