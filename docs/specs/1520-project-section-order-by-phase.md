# #1520 — Ordre des sections de la page projet selon la phase

Base `origin/main` (afc9891d8), circuit `m`, mode nuit. Front seul, aucun changement d'API ni de back-end.

## Contexte

`GroupIndustryDetail.vue` rend huit `ProjectSection` (accordéon, une seule ouverte à la fois, `openTab`) dans un ordre fixe : `bom` (« Sourcing »), `contributions`, `distribution`, `sales`, `chain`, `invention`, `journal`, `members`. En phase de vente, ce que le joueur cherche (ventes, répartition) est après le sourcing.

## Règles

R1. **Ordre par phase.** Fonction pure `sectionOrderOfStatus(status)` dans `projectDetailTabs.ts`, qui renvoie les huit onglets (`ProjectDetailTab`) dans l'ordre d'affichage, sans doublon ni oubli :

| Statut | Phase | Ordre |
|---|---|---|
| `draft`, `published` | démarrage | `bom`, `contributions`, `members`, `invention`, `chain`, `distribution`, `sales`, `journal` |
| `in_progress` | production | `chain`, `bom`, `contributions`, `invention`, `journal`, `members`, `sales`, `distribution` |
| `selling`, `completed` | vente | `sales`, `distribution`, `journal`, `contributions`, `chain`, `members`, `invention`, `bom` |

R2. **Rendu.** La page rend les sections dans l'ordre de R1, en filtrant `hiddenTabs` (règles de masquage existantes : équipe seule, invention absente, usage personnel). Le DOM est réordonné (pas de CSS `order`), pour que l'ordre de tabulation suive l'ordre visuel.

R3. **Aucune section n'est masquée par la phase.** Le sourcing en phase de vente reste accessible, replié par défaut et placé en dernier : une donnée n'est jamais cachée (surplus du projet terminé, achats à livrer). Le masquage reste celui de `hiddenTabs`.

R4. **Ouverture inchangée.** L'onglet ouvert vient toujours de `?tab=` (`useOptionalTabQuery`) ; sans paramètre, tout est replié comme aujourd'hui. Le changement de statut réordonne les sections en place sans changer l'onglet ouvert.

R5. **Statut inconnu.** Un projet non chargé (`project = null`) ne rend aucune section (comportement actuel, le template est sous `v-else-if="project"`).

## Exemples (tests)

| # | Entrée | Attendu |
|---|---|---|
| E1 | `sectionOrderOfStatus` pour chaque statut | permutation des huit onglets de `DETAIL_TABS` |
| E2 | `selling` | `sales` avant `distribution`, `bom` en dernier |
| E3 | `in_progress` | `chain` en premier |
| E4 | `draft` | `bom` en premier |
| E5 | page, projet `selling` | ordre des `data-section` dans le DOM : `sales` avant `bom` |
| E6 | page, projet `draft` | `bom` avant `sales` |
| E7 | page, projet `selling` solo | `contributions` et `members` toujours absents (`hiddenTabs`) |
| E8 | page, projet `selling` avec `?tab=bom` | la section `bom` est ouverte, en dernière position |

## Cas limites

- `completed` partage l'ordre de `selling` : le surplus (`ProjectSurplus`, dans `bom`) reste atteignable en fin de liste.
- `personalUse` masque `sales` : l'ordre de vente commence alors par `distribution`.

## Hors périmètre

Ouverture automatique d'une section selon la phase, mémorisation d'un ordre choisi par le joueur, réordonnancement du bloc Flux et des bandeaux au-dessus des sections, back-end.

## Décisions ouvertes

Aucune. Choix pris en nuit : ordre seulement, sans masquage par phase (R3), la donnée reste accessible.
