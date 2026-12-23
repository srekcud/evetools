# #1545 — Vue d'ensemble de la chaîne : regrouper les cartes identiques

Statut : validée en autonomie (mode nuit, 2026-12-23). Front seul, aucun changement d'API.

## Contexte

`ProductionChainFlow.vue` affiche une carte `ProductionChainFlowNode` par nœud ouvert, dans chaque colonne
(`inventionMaterials`, `components`, `product`, `sale`). Un projet qui exige beaucoup de copies identiques
donne une pile de cartes identiques. Le clic sur une carte émet `select(nodeId)`, `ProductionChain.vue` bascule
alors sur la vue arbre avec ce nœud sélectionné (`openInTree`). Il n'existe pas de panneau de détail dans la vue d'ensemble.

## Règles

1. **Fonction pure** `groupChainNodes(nodes: ChainNode[]): ChainNodeGroup[]` dans
   `frontend/src/components/group-industry/chainNodeGrouping.ts`. Aucune logique de regroupement dans le gabarit.
2. **Clé de regroupement** : `stage`, `typeId`, `typeName`, `activity` et `runs` identiques. Le statut n'entre pas dans la clé.
   Deux nœuds dont un champ de la clé diffère ne fusionnent jamais (dont `runs` différent, `runs` nul contre non nul,
   `typeId` nul avec deux `typeName` différents).
3. **Forme** : `ChainNodeGroup = { id: string; nodes: ChainNode[]; statusCounts: { status: ChainStatus; count: number }[] }`.
   `id` = id du premier nœud du groupe, `nodes` dans l'ordre d'entrée, `statusCounts` triés par effectif décroissant puis
   par ordre de `CHAIN_STATUSES`, sans statut à zéro. Un nœud seul donne un groupe de un nœud.
4. **Ordre** : les groupes suivent l'ordre de première apparition de leur premier nœud dans l'entrée (l'ordre d'urgence de la colonne est conservé).
5. **Statut du filtre avant le regroupement** : `columns` filtre d'abord (`filterChainNodes`), sépare ensuite les ouverts des terminés,
   puis groupe chaque liste. Un groupe ne contient donc jamais un nœud exclu par le filtre, et le compte affiché est celui des nœuds retenus.
6. **Pli « Done: N »** : inchangé pour les colonnes `foldsDone` (N = nombre de **nœuds** terminés, pas de cartes) ; à l'intérieur du pli
   les nœuds terminés identiques sont eux aussi regroupés. Dans la colonne `sale` (pas de pli), le nœud de vente n'est jamais groupé avec un autre.
7. **Carte seule** : un groupe d'un nœud rend la carte actuelle (`ProductionChainFlowNode`, `data-testid="chain-node-<id>"`), sans changement.
8. **Carte groupée** (≥ 2 nœuds) : composant `ProductionChainFlowGroup.vue`, `data-testid="chain-group-<id du groupe>"`, un `button`
   (même gabarit visuel HUD que la carte nœud : icône du type, nom tronqué avec `title`, liseré de statut). Elle affiche :
   - le nom du type et l'icône (placeholder si `typeId` nul, comme la carte nœud) ;
   - l'activité si présente, puis le compte : `N jobs × R run(s)` (sans `× R run(s)` si `runs` est nul) ;
   - la répartition par statut : une pastille par entrée de `statusCounts` (`<libellé du statut> <effectif>`, classes de `chainStatusChipClass`),
     une seule pastille si tous les nœuds ont le même statut ;
   - le liseré gauche suit le premier statut de `statusCounts` (le plus nombreux).
9. **Clic sur une carte groupée** : émet `select` avec l'id du **premier nœud** du groupe. `title` du bouton : libellé existant
   `openInTree` complété par le compte (« Open in the job tree »). Le panneau de détail n'existe pas dans la vue d'ensemble : la vue arbre ouverte
   sur le premier nœud liste tous les nœuds du groupe, donc rien ne devient inaccessible (voir Décisions).
10. **i18n FR + EN** (`groupIndustry.chain.flow`) : `groupJobs` (« {count} jobs »), `groupRuns` (pluriel « {n} run | {n} runs »).
    Les libellés de statut et d'activité réutilisent `groupIndustry.chain.status.*` et `groupIndustry.chain.activity.*`.
11. **Noms longs** : le nom du type est tronqué sur une ligne (`truncate`, `title` complet), la carte garde la largeur de colonne (`w-64`),
    les pastilles de statut passent à la ligne (`flex-wrap`).
12. Les cartes matières du résumé (`ProductionChainMaterialsSummary`) et la vue arbre ne changent pas.

## Exemples

| Entrée (colonne composants, ouverts) | Cartes rendues |
|---|---|
| 12 copies du même type, 1 run chacune, toutes `todo` | 1 carte : « 12 jobs × 1 run », pastille « To do 12 » |
| 9 `todo` + 3 `active`, même type, activité, 1 run | 1 carte : « 12 jobs × 1 run », pastilles « To do 9 » puis « In progress 3 » |
| 3 copies du même type : 2 à 1 run, 1 à 5 runs | 1 carte « 2 jobs × 1 run » + 1 carte nœud seule (5 runs) |
| même type, copie et invention | 2 cartes distinctes (l'activité diffère) |
| 4 identiques dont 1 `done` (colonne `foldsDone`) | carte « 3 jobs » dans la colonne ; pli « Done: 1 » avec la carte nœud |
| filtre `[todo]`, 9 `todo` + 3 `active` | 1 carte « 9 jobs », pastille « To do 9 », aucune pastille « In progress » |
| nom de type de 100 caractères, 6 nœuds identiques | 1 carte, nom tronqué, `title` = nom complet |

## Cas limites

- Liste vide : tableau vide. Entrée non modifiée (fonction pure, pas de mutation des nœuds).
- Nœud sans `typeId` ni `typeName` : regroupé seulement avec un autre nœud sans type, même activité, mêmes runs.
- Statut `unknown` : compté comme n'importe quel statut, pastille « Unknown ».
- Les nœuds `material` ne passent pas par le regroupement (ils restent dans `ProductionChainMaterialsSummary`).

## Hors périmètre

- Panneau de détail listant les nœuds d'un groupe, cumul des coûts réels ou des quantités sur la carte groupée.
- Toute modification de l'API, du store `chain` ou de la vue arbre.
- Section Transport de `GroupIndustryDetail.vue`.

## Décisions

- Pas de panneau de détail dans la vue d'ensemble : détail du premier nœud (vue arbre) plus le compte sur la carte, comme le brief l'autorise.
- Le compte « Done: N » reste un compte de nœuds : il décrit le travail terminé, pas le nombre de cartes.
- Statut de la carte groupée : le plus nombreux donne le liseré, les autres figurent dans les pastilles.
