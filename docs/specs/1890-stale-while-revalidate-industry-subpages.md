# #1890 (lot 5) : dernières données tout de suite, sous-pages Industrie (Usine, À faire, bibliothèque de blueprints)

## Contexte

Les lots 1 à 4 (`docs/specs/1890-stale-while-revalidate*.md`) ont posé `services/keptAnswers.ts`, `composables/useKeptAnswer.ts` et `services/keptEndpoints.ts`. Leurs règles de stockage et d'erreur (réponse gardée par clé en mémoire et en `sessionStorage`, liée au jeton, copie profonde, effacée à la déconnexion et au 401, relecture toujours lancée, échec de relecture = comportement d'erreur actuel et entrée effacée, pas de TTL, Mercure inchangé) s'appliquent telles quelles. Patron : `stores/market.ts` (`showKeptMarket`, `dropKeptMarket`, `isShowingKeptMarket`).

## Inventaire des sous-pages Industrie

Déjà gardées : atelier (lot 1), créneaux, stock cible (lot 1, stores `slots` et `stockpile`), revenus du Minage (lot 3). Lues sans cache avant ce lot : Usine (`/industry/factory/stations`, `/industry/factory/project-stock`, `/industry/settings/personal-stock-containers`), bibliothèque de blueprints (`/industry/blueprints`, onglet Production et section Usine), À faire (`/industry/place-actions`), Compétences, Hangars, Revenus Industrie, onglets d'Analyse, configuration.

## Périmètre de ce lot

Usine (3 lectures), bibliothèque de blueprints (1 lecture, partagée), page À faire (1 lecture, tous projets). Restent après ce lot : Compétences, Hangars, Revenus Industrie, Analyse, configuration, sources « À faire » du tableau de bord (`/me/bridge/acknowledgements` : une suppression d'acquittement lancée depuis une valeur gardée serait destructive, à traiter à part). Balance exclue.

## Règles

1. À l'ouverture de la page, la réponse gardée de chaque lecture du périmètre est affichée avant toute réponse du serveur ; les lectures sont toujours relancées.
2. Marqueurs « Mise à jour… » : `factory-refreshing` (`industryFactory.refreshing`, page Usine), `blueprints-refreshing` (`industry.blueprints.refreshing`, `BlueprintLibraryTab`), `industry-todo-refreshing` (`industryTodo.refreshing`, page À faire) ; FR « Mise à jour… », EN « Updating… ». Un marqueur reste visible tant qu'une donnée affichée vient du gardé ; sans gardé : l'affichage actuel (texte « Chargement », squelette), aucun marqueur. Le marqueur de l'Usine couvre aussi `slots.isShowingKept` et `stockpile.isShowingKept` quand ces stores montrent du gardé.
3. Une réponse gardée n'écrase jamais des données déjà chargées dans le store (la mémoire de la page prime) : n'est montrée du gardé que la lecture dont l'état est vide (`null` pour l'Usine et la bibliothèque, liste vide pour À faire).
4. Relecture réussie : données remplacées, marqueur disparu (par lecture). Relecture en échec : comportement d'erreur actuel (`error` du store, état d'erreur de la page), réponse gardée plus affichée, entrée effacée. Un état vide gardé (`[]`) ne montre « aucun résultat » qu'après la lecture fraîche.
5. À faire : seule la lecture tous projets (`/industry/place-actions`) est gardée ; la lecture d'un projet (`/industry/projects/{id}/place-actions`) et le compteur du menu ne le sont pas. Une lecture d'un chemin de projet n'affiche jamais le gardé de tous projets. Le résumé (actions, projets) et le nombre de lieux utilisent les actions affichées.
6. Usine : un conteneur déclaré ou retiré relit la liste (comportement actuel) ; la réponse gardée en mémoire n'est pas modifiée par la mutation.
7. La clé de la bibliothèque est la même pour l'onglet Production et la section Usine : l'une alimente l'autre.
8. À la fermeture de la page, les réponses gardées encore affichées sont retirées de l'état du store ; les réponses en mémoire et en `sessionStorage` restent.
9. `DataFreshness`, `/industry/place-actions` côté station (`stationView`) et les autres lectures de ces pages ne sont pas modifiées.

## Exemples

| Situation | Entrée | Attendu |
|---|---|---|
| Retour sur l'Usine | 2 stations gardées, serveur muet | 2 lignes, marqueur visible, pas de « Chargement » |
| Stock relu | le serveur répond 1 ligne | 1 ligne, marqueur disparu |
| Stations en échec | 500 sur `/industry/factory/stations` | `error` du store affiché, stations gardées retirées, entrée effacée |
| Retour sur À faire | 3 actions gardées | 3 actions, résumé calculé, marqueur visible, pas de squelette |
| À faire gardé vide | `[]` gardé | squelette jusqu'à la lecture fraîche |
| Bibliothèque | gardée avec 4 blueprints | tableau affiché, marqueur visible, pas de squelette |
| Première visite | rien de gardé | affichage actuel, aucun marqueur |
| Autre session | gardé sous le jeton A, jeton B | rien de A |

## Décisions (mode nuit)

- Lot borné à Usine, bibliothèque et À faire (9 fichiers de production avec les clés i18n). Le reste de l'inventaire est commenté sur l'issue, qui reste ouverte.
- Pas de TTL ; réchauffage au survol (#1895) non étendu ; une mutation ne met pas à jour la réponse gardée.

## Hors périmètre

`KeepAlive` (#1891), mise à jour optimiste, rendu par bloc (#1894), squelettes (#1892).
