# #1890 (lot 3) : dernières données tout de suite, Minage

## Contexte

Les lots 1 et 2 (`docs/specs/1890-stale-while-revalidate.md`, `docs/specs/1890-stale-while-revalidate-modules.md`) ont posé et étendu `services/keptAnswers.ts` et `composables/useKeptAnswer.ts`. Leurs règles de stockage et d'erreur (réponse gardée par clé en mémoire et en `sessionStorage`, liée au jeton, effacée à la déconnexion et au 401, entrée illisible effacée, relecture toujours lancée, échec de relecture = comportement d'erreur actuel et entrée effacée, pas de TTL) s'appliquent telles quelles. Ce lot ne change aucune règle de stockage, sauf la règle 6.

## Périmètre de ce lot

Onglet « Registre » de Mon minage (`MiningTab`), store `ledger` :
- `/ledger/mining/entries?days=N` (lignes du tableau, jour actif, système principal) ;
- `/ledger/mining/stats?days=N` (cartes de statistiques) ;
- `/ledger/mining/stats/grid?days=N` (grille de revenus `MiningRevenueGrid`).

## Règles

1. À l'ouverture de l'onglet, la réponse gardée de chacune des trois lectures (clé = adresse complète, `days` compris) est affichée avant toute réponse du serveur ; les trois lectures sont toujours relancées.
2. `data-testid="mining-refreshing"` affiche « Mise à jour… » (`ledger.mining.refreshing`, FR « Mise à jour… ») tant qu'au moins une des trois réponses affichées est gardée. Sans réponse gardée : le squelette et les indicateurs de chargement habituels, aucun marqueur.
3. Tant que la lecture est en cours et qu'une réponse gardée est affichée avec des statistiques non nulles, les cartes de statistiques montrent ces chiffres (pas d'indicateur de chargement à leur place) ; sans statistiques à montrer, l'indicateur de chargement reste ; `iskPerActiveDay` et `activeDays` sont calculés comme avec une réponse fraîche (règle 8 du lot 2).
4. Une réponse gardée n'écrase jamais des données déjà chargées dans le store (la mémoire de la page prime) : une lecture n'est montrée depuis le gardé que si le store n'a rien pour elle (lignes vides, statistiques ou grille à `null`). Le marqueur ne s'affiche que si les données montrées viennent du gardé.
5. Relecture réussie : données remplacées, marqueur disparu (par lecture). Relecture en échec : comportement d'erreur actuel (bandeau `error` du store), la réponse gardée n'est plus affichée (lignes vidées, statistiques ou grille à `null`), son entrée est effacée.
6. Une réponse gardée n'est jamais partagée avec l'état affiché : `rememberAnswer` garde une copie profonde et `recallAnswer` en rend une copie. Muter l'état affiché (par exemple `updateMiningEntryUsage` qui remplace une ligne) ne modifie ni la mémoire gardée ni `sessionStorage` (suggestion du lot 2 : `fetchColonyDetail` mutait l'objet gardé des colonies).
7. Un changement de période après ouverture garde le comportement actuel : les données déjà affichées restent pendant la relecture ; tant qu'elles viennent du gardé, le marqueur reste visible (il dit vrai : la lecture est en cours).
8. La grille de revenus du Balance (`BalanceRevenueGrid`) n'affiche jamais de réponse gardée : seul `MiningTab` appelle l'affichage du gardé. Ses lectures de la grille Minage alimentent néanmoins la mémoire gardée (même clé, même réponse).
9. `DataFreshness` de l'onglet reste calculé sur `settings.lastMiningSyncAt` lu en frais : aucune réponse gardée n'en fournit la valeur.
10. À la fermeture de l'onglet, les réponses gardées encore affichées sont retirées de l'état du store (rien de gardé n'est visible ailleurs, Balance compris) ; les réponses gardées en mémoire et en `sessionStorage` restent pour la visite suivante.

## Exemples

| Situation | Entrée | Attendu |
|---|---|---|
| Retour sur Mon minage après navigation | 3 lignes, stats 1,2 Md et grille gardées pour `days=30`, serveur muet | 3 lignes, 1,2 Md et grille affichés, marqueur visible, aucun spinner |
| Relecture réussie | le serveur répond 4 lignes et 1,3 Md | 4 lignes, 1,3 Md, marqueur disparu |
| Une seule lecture revenue | stats fraîches, lignes et grille encore attendues | stats fraîches, marqueur toujours visible (lignes et grille gardées) |
| Lignes en échec | 500 sur `/ledger/mining/entries?days=30` | bandeau d'erreur existant, lignes gardées retirées, entrée effacée |
| Période gardée différente | gardé pour `days=30`, page ouverte pour `days=7` | spinner, rien de 30 jours affiché |
| Première visite | rien de gardé | spinner, aucun marqueur |
| Autre session | gardé sous le jeton A, jeton B | spinner, rien de A |
| Mutation d'une ligne affichée | usage d'une ligne gardée passé de `unknown` à `sold` | la ligne affichée change ; la réponse gardée rappelée reste `unknown` |

## Cas limites

- `totalValue` de statistiques à `null` reste `null` (inconnu) dans la réponse gardée et ne devient jamais 0.
- `typeId` et `usage` de `fetchMiningEntries` font partie de la clé : une lecture filtrée n'est jamais servie par la réponse non filtrée.
- Les lectures `/ledger/dashboard`, `/ledger/settings`, `/ledger/mining/stats/daily` et `/ledger/mining/stats/by-type`, l'onglet Saison, Gisements, Lunes et Valeur du minerai ne sont pas gardés dans ce lot.

## Invalidation

Inchangée : relecture à chaque ouverture, pas de TTL, abonnements Mercure existants conservés. Une mutation ou une synchronisation n'invalide rien à part : la page relit à l'ouverture suivante et le gardé ne sert qu'à l'attente.

## Décisions (mode nuit)

- Lot borné au registre de minage (une page, un store, trois lectures). Restent après ce lot : Marché, Contrats, Balance, liste Industrie de groupe, sous-pages Industrie, sources « À faire » du tableau de bord ; l'issue reste ouverte.
- Le tableau de bord Balance n'est pas gardé : sa seule lecture propre (`/ledger/dashboard`) ne nourrit que le sélecteur de période, sa grille combine plusieurs sources (règle 8).
- Pas de TTL, relecture à chaque ouverture (décision des lots 1 et 2).

## Hors périmètre

`KeepAlive` (#1891), préchargement au survol (#1895), mise à jour optimiste, rendu par bloc (#1894), squelettes (#1892).
