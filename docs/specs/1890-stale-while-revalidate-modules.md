# #1890 (lot 2) : dernières données tout de suite, autres modules

## Contexte

Le lot 1 (`docs/specs/1890-stale-while-revalidate.md`, PR #1957) a posé `services/keptAnswers.ts` et `composables/useKeptAnswer.ts` et les a branchés sur l'atelier Industrie et le résumé Assets. Ses règles 1 à 8 (réponse gardée par clé en mémoire et en `sessionStorage`, liée au jeton, effacée à la déconnexion et au 401, `sessionStorage` indisponible toléré, entrée illisible effacée, relecture toujours lancée, échec de relecture = comportement d'erreur actuel et entrée effacée) s'appliquent telles quelles à ce lot. Aucune règle de stockage n'est modifiée.

## Périmètre de ce lot

- Tableau de bord : `/me/wallets` et `/me/net-worth`.
- Planétaire (PI) : `/planetary` (colonies), `/planetary/stats`, `/planetary/slots`.
- Revenus PVE : `/pve/stats/grid?days=N`, affichés par `PveRevenueGrid`.

## Règles

1. À l'ouverture de la page, la réponse gardée de chaque lecture du périmètre est affichée avant toute réponse du serveur ; la lecture est toujours relancée.
2. Tableau de bord : tant qu'une des deux réponses (portefeuilles, patrimoine) affichée est une réponse gardée, `data-testid="dashboard-refreshing"` affiche « Mise à jour… » (`dashboard.refreshing`). La carte patrimoine n'affiche plus son indicateur de chargement pour la lecture dont la réponse gardée est affichée.
3. Planétaire : `data-testid="planetary-refreshing"` affiche « Mise à jour… » (`planetary.refreshing`) tant qu'au moins une des trois réponses affichées est gardée. Le spinner plein écran n'apparaît que sans colonie à montrer (condition actuelle inchangée).
4. Revenus PVE : la grille gardée n'est affichée que pour les mêmes `days` (la clé contient la requête). `data-testid="pve-revenue-refreshing"` affiche « Mise à jour… » (`revenue.pve.refreshing`) tant que la grille affichée est gardée. Une grille déjà chargée dans le store (autre période comprise) garde le comportement actuel : elle reste affichée pendant la relecture, sans marqueur. `BalanceRevenueGrid` ne montre jamais de grille gardée (elle combine plusieurs sources).
5. Sans réponse gardée : le spinner habituel, aucun marqueur.
6. Relecture réussie : données remplacées, marqueur disparu. Relecture en échec : l'état d'erreur actuel de la page (indicateurs `…Failed`, bandeau `error` du store, lignes vidées là où le code les vide déjà), la réponse gardée n'est plus affichée, son entrée est effacée, et la date de dernière synchronisation des colonies revient à sa valeur d'avant le gardé.
7. Une réponse gardée affichée n'écrase jamais des données déjà chargées dans le store (la mémoire de la page prime) : le marqueur ne s'affiche que si les données montrées viennent de la réponse gardée.
8. Le calcul dérivé d'une réponse (dernière synchronisation des colonies, totaux, séries) est identique, qu'elle vienne du gardé ou du frais.

## Exemples

| Situation | Entrée | Attendu |
|---|---|---|
| Retour sur le tableau de bord | patrimoine 1,2 Md et portefeuilles gardés, serveur muet | 1,2 Md affiché, marqueur visible, pas de spinner dans la carte |
| Patrimoine relu | le serveur répond 1,3 Md | 1,3 Md, marqueur disparu |
| Patrimoine en échec | 500 sur `/me/net-worth` | indicateur d'échec existant, ancien chiffre non affiché, entrée effacée |
| Retour sur PI | 2 colonies gardées | 2 colonies affichées, marqueur visible, pas de spinner |
| PI en échec | 500 sur `/planetary` | bandeau d'erreur du store, aucune colonie gardée affichée |
| PVE 30 jours gardée, page ouverte pour 7 jours | clé `days=30` seule gardée | spinner, rien de la période 30 affiché |
| Première visite | rien de gardé | spinner, aucun marqueur |
| Autre session | gardé sous le jeton A, jeton B | spinner, rien de A |

## Cas limites

- PI : un `/planetary` gardé vide (aucune colonie) ne bascule pas l'onglet : l'aiguillage vers le planificateur reste décidé après la lecture fraîche, comme aujourd'hui.
- Dashboard : `totalBalance` absent de la réponse reste `null` (inconnu), jamais 0.
- Les lectures `production`, `input-needs`, `revenue`, `production-profit` de PI et les sources de la liste « À faire » du tableau de bord (`useTodoItems`) ne sont pas gardées dans ce lot.

## Invalidation

Inchangée : relecture à chaque ouverture, abonnements Mercure existants (`syncCompleted`) conservés. Pas de TTL (décision du lot 1).

## Décisions (mode nuit)

- Lot borné à trois écrans lourds au montage ; le reste des modules (Minage, Marché, Contrats, Balance, liste Industrie de groupe, sous-pages Industrie) reste pour un lot suivant, l'issue reste ouverte.
- Un store `pve` unique : la grille gardée n'est montrée que par l'appel explicite de `PveRevenueGrid`, pas par `fetchGrid` (règle 4).

## Hors périmètre

`KeepAlive` (#1891), préchargement au survol (#1895), mise à jour optimiste, rendu par bloc (#1894), squelettes (#1892).
