# #1890 (lot 4) : dernières données tout de suite, Marché, Contrats, liste Industrie de groupe

## Contexte

Les lots 1 à 3 (`docs/specs/1890-stale-while-revalidate*.md`) ont posé `services/keptAnswers.ts`, `composables/useKeptAnswer.ts` et `services/keptEndpoints.ts`. Leurs règles de stockage et d'erreur (réponse gardée par clé en mémoire et en `sessionStorage`, liée au jeton, copie profonde à l'écriture et à la lecture, effacée à la déconnexion et au 401, relecture toujours lancée, échec de relecture = comportement d'erreur actuel et entrée effacée, pas de TTL, Mercure inchangé) s'appliquent telles quelles. Aucune règle de stockage ne change. Patron : `stores/ledger.ts` (`showKeptMining`, `isShowingKeptMining`) et son marqueur dans `MiningTab`.

## Périmètre

- Marché (`MarketBrowser`, store `market`) : `/market/favorites` et `/market/alerts`.
- Contrats (`ContractsTab`, page `Contracts`) : `/contracts?status=…[&availability=…]` (clé = adresse complète, filtres compris).
- Liste Industrie de groupe (`GroupIndustryList`, store `group-industry/project`) : `/industry/projects` (déjà gardé par le store, jamais affiché par la liste), `/industry/projects/overview` et `/industry/projects/available`.

## Règles

1. À l'ouverture de la page, la réponse gardée de chaque lecture du périmètre est affichée avant toute réponse du serveur ; les lectures sont toujours relancées.
2. Marqueurs « Mise à jour… » : `data-testid="market-refreshing"` (`market.refreshing`), `contracts-refreshing` (`contracts.refreshing`), `group-industry-refreshing` (`groupIndustry.refreshing`), FR « Mise à jour… », EN « Updating… ». Un marqueur reste visible tant qu'une réponse affichée vient du gardé ; sans réponse gardée : squelette ou spinner habituel, aucun marqueur.
3. Une réponse gardée n'écrase jamais des données déjà chargées dans le store ou le composant (la mémoire de la page prime) : n'est montrée depuis le gardé que la lecture dont l'état est vide. Le marqueur ne dit vrai que pour les données venues du gardé.
4. Relecture réussie : données remplacées, marqueur disparu (par lecture). Relecture en échec : comportement d'erreur actuel de la page (bandeau `error`, état d'erreur de la liste), réponse gardée plus affichée (liste vidée), entrée effacée.
5. Marché : favoris et alertes gardés s'affichent dans l'onglet Parcourir et l'onglet Alertes (compteur d'alertes actives compris). Les prix gardés (`jitaSell`, `jitaBuy`, `currentPrice`, `change30d`) sont ceux de la réponse gardée, jamais recalculés ; un prix `null` reste `null`, jamais 0. `/market/groups`, `/me/settings`, la recherche, le détail d'un type et l'historique ne sont pas gardés. Un favori ou une alerte ajouté, modifié ou supprimé met à jour l'état affiché et ne modifie pas la réponse gardée en mémoire (copie).
6. Contrats : la réponse gardée n'est montrée que pour les mêmes `status` et `availability` (la clé contient la requête). Elle porte les contrats, `publicComparisonAvailable` et le nombre de contrats inconnus (`incomplete`), calculés comme avec une réponse fraîche. Un changement de filtre ou le bouton de synchronisation garde le comportement actuel (données affichées gardées pendant la relecture, marqueur tant qu'elles viennent du gardé).
7. Liste de groupe : l'onglet « Mes projets » montre les projets gardés (`/industry/projects`) et leurs aperçus gardés (`/industry/projects/overview`) ; l'onglet « Disponibles » montre les projets gardés de `/industry/projects/available`. Le squelette d'un onglet n'est affiché que si aucune réponse gardée ne l'alimente. Les compteurs d'onglet et les cartes KPI utilisent les données affichées.
8. Liste de groupe, aperçus : une erreur de relecture des aperçus garde l'état actuel (`projectOverviewsError`), aperçus gardés retirés et entrée effacée.
9. La date de fraîcheur (`DataFreshness`) et les autres lectures de ces pages (sources « À faire », `UnassignedJobsPanel`) ne sont pas gardées ni modifiées par ce lot.
10. À la fermeture de la page, les réponses gardées encore affichées sont retirées de l'état du store (Marché, liste de groupe) ; les réponses en mémoire et en `sessionStorage` restent pour la visite suivante.

## Exemples

| Situation | Entrée | Attendu |
|---|---|---|
| Retour sur Marché | 2 favoris et 1 alerte gardés, serveur muet | favoris et alerte affichés, marqueur visible |
| Favoris relus | le serveur répond 3 favoris | 3 favoris, marqueur disparu |
| Alertes en échec | 500 sur `/market/alerts` | bandeau d'erreur existant, alertes gardées retirées, entrée effacée |
| Retour sur Contrats | 4 contrats gardés pour `status=outstanding` | 4 contrats, marqueur visible, pas de squelette |
| Filtre gardé différent | gardé pour `outstanding`, page ouverte pour `finished` après un changement | squelette tant que rien de `finished` n'est gardé |
| Contrats incomplets | `incomplete: true`, 2 inconnus gardés | l'avertissement de 2 contrats inconnus s'affiche |
| Retour sur la liste de groupe | 3 projets gardés | 3 cartes, compteur 3, marqueur visible, pas de squelette |
| Aperçus en échec | 500 sur `/industry/projects/overview` | `projectOverviewsError` posé, aperçus gardés retirés |
| Première visite | rien de gardé | squelette, aucun marqueur |
| Autre session | gardé sous le jeton A, jeton B | squelette, rien de A |

## Cas limites

- `/industry/projects` gardé vide (aucun projet) : l'état vide ne s'affiche qu'après la lecture fraîche, comme aujourd'hui.
- `/industry/projects` est aussi gardé par l'atelier Industrie (même clé, même réponse) : la liste de groupe lit et alimente la même entrée.
- `BalanceRevenueGrid` et la Balance ne sont pas touchées.

## Décisions (mode nuit)

- Lot borné à trois écrans. Restent après ce lot : sous-pages Industrie et sources « À faire » du tableau de bord ; l'issue reste ouverte. Balance exclue volontairement (commentaire du 2026-12-29).
- Pas de TTL, relecture à chaque ouverture (décision des lots 1 à 3).
- Le réchauffage au survol (#1895) n'est pas étendu à ces pages.

## Hors périmètre

`KeepAlive` (#1891), mise à jour optimiste, rendu par bloc (#1894), squelettes (#1892).
