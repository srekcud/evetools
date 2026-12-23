# Spec — Overlay de chargement : navigation et rechargements en place (#1578)

## Contexte

- Entre un clic de menu et la nouvelle page, rien ne bouge : chunk de route paresseux et garde d'authentification tournent avec l'ancienne page affichée.
- Sur un rafraîchissement ou un changement de filtre, des vues remplacent tout leur contenu par un `LoadingSpinner` : le tableau lu disparaît, le défilement est perdu, la mise en page saute.

## Règles

- **N1.** `composables/useNavigationPending.ts` : état de module partagé. `startNavigation()` lève `isPending` et arme un minuteur de `NAVIGATION_OVERLAY_DELAY_MS` (200) ; à l'échéance, `isOverlayVisible` devient vrai. `endNavigation()` baisse les deux et annule le minuteur. Un second `startNavigation()` pendant une navigation en cours ne réarme pas le minuteur.
- **N2.** `registerNavigationPending(router)` pose `beforeEach` (start, sans bloquer), `afterEach` (end) et `onError` (end). Une navigation annulée parce qu'une plus récente a démarré (`NavigationFailureType.cancelled`) ne lève pas l'état : la plus récente le fait. Une navigation avortée, dupliquée ou redirigée lève l'état comme une navigation réussie.
- **N3.** `router/index.ts` appelle `registerNavigationPending(router)` avant la garde d'authentification existante, qui reste inchangée.
- **N4.** `MainLayout` enveloppe la zone de page (le `div` du `slot`) dans `LoadingOverlay` avec `loading = isOverlayVisible`. Le header sticky, la sidebar et la palette de commandes restent cliquables.
- **L1.** `components/common/LoadingOverlay.vue` : props `loading: boolean`, `label?: string` ; le slot est toujours monté ; enveloppe `relative` avec `aria-busy="true|false"` ; sous le voile le contenu porte `pointer-events-none`.
- **L2.** Voile : `bg-slate-950/60`, `LoadingSpinner` `md+` cyan et libellé en police display majuscule (direction HUD), dans un conteneur `role="status"` monté seulement pendant le chargement (annoncé une fois). Le spinner porte `motion-reduce:animate-none` : sans rotation, le libellé reste.
- **L3.** Libellé par défaut : clé `common.loadingOverlay.label` (FR et EN) ; `label` le remplace.
- **V1.** Premier chargement (aucune donnée) : spinner actuel inchangé. Rechargement d'un contenu déjà affiché : `LoadingOverlay`, contenu conservé.
- **V2.** `IndustrySkills` : `fetchSkillGains` ne remet plus `skillGains` à `null` au démarrage ; la section est dans `LoadingOverlay :loading="skillGainsStore.isLoading"`. Le spinner ne reste que pour `skillGains === null` sans erreur.
- **V3.** `IndustryHangars` : `useCorporationAssetVisibility` expose `isLoading` (vrai pendant `fetchVisibility`) ; le contenu après le premier chargement est dans `LoadingOverlay :loading="isLoading"` (cas : rechargement après enregistrement).
- **V4.** `MarketBrowser` : le tableau de résultats est dans `LoadingOverlay :loading="marketStore.isLoading"` ; le spinner « Chargement » sous la liste ne reste que lorsqu'il n'y a aucun résultat affiché.
- **V5.** `SharedShoppingList` ne charge qu'au montage (aucun rechargement) : pas de changement, voir Décisions.

## Exemples (tests)

| # | Cas | Attendu |
|---|---|---|
| E1 | `startNavigation()` | `isPending` vrai, `isOverlayVisible` faux à 199 ms, vrai à 200 ms |
| E2 | `startNavigation()` puis `endNavigation()` à 100 ms | jamais visible, plus aucun minuteur |
| E3 | deux `startNavigation()` à 0 et 150 ms | visible à 200 ms (minuteur non réarmé) |
| E4 | navigation réussie | `isPending` vrai dans `beforeResolve`, faux après la résolution |
| E5 | garde qui lève une erreur | `isPending` faux après l'échec |
| E6 | garde qui annule (`false`) ou redirige | `isPending` faux à la fin |
| E7 | deux navigations enchaînées, la première annulée | `isPending` reste vrai jusqu'à la fin de la seconde |
| E8 | `LoadingOverlay loading=true` | slot monté, `aria-busy="true"`, voile et libellé présents |
| E9 | `LoadingOverlay loading=false` | slot monté, `aria-busy="false"`, aucun voile |
| E10 | `MainLayout`, navigation en cours depuis plus de 200 ms | contenu de page monté, voile présent, bouton de la palette présent |
| E11 | `IndustrySkills`, changement de personnage, réponse en attente | lignes précédentes encore affichées, `aria-busy="true"` |
| E12 | `IndustryHangars`, rechargement après enregistrement | tableau des divisions affiché, `aria-busy="true"` |
| E13 | `MarketBrowser`, détail en chargement avec des résultats | tableau de résultats monté sous voile |

## Cas limites

- Chunk de route en échec : `router.onError` lève l'état.
- Navigation qui se termine avant 200 ms : aucun voile, aucun clignotement.
- Échec d'un rechargement en place : l'erreur existante remplace le contenu (comportement inchangé).

## Accès et fraîcheur

Aucun changement : pas de nouvelle ressource, aucun appel API ajouté.

## Hors périmètre

- Autres vues utilisant `LoadingSpinner` (86 usages) : non migrées ; motif évident noté au journal plutôt qu'élargi.
- Changement global de `LoadingSpinner` sous `prefers-reduced-motion` (le test `reducedMotionStyle` garde les spinners animés ailleurs).
- Squelettes de premier chargement.

## Décisions

1. `SharedShoppingList` n'a pas de rechargement : le spinner de premier chargement reste, aucune migration.
2. `motion-reduce:animate-none` posé sur le spinner de l'overlay seulement, sans toucher `LoadingSpinner` ni `style.css`.
3. Pas d'`inert` sous le voile : un champ en cours de saisie ne doit pas perdre le focus pendant un rechargement.

## Glossaire

Aucun terme métier.
