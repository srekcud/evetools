# #1708 : la page projet ne lit chaque endpoint qu'une fois par besoin

## Contexte

Mesure en prod (V0.36, 2026-12-25) sur la page d'un projet en cours : environ 15 lectures partent au montage, puis un second lot presque complet 8 s plus tard. Sous cette concurrence, chaque lecture ralentit les autres (`transport-legs` 7,4 s seul, 27 s dans le second lot ; `cockpit` 2,6 s puis 25,7 s). Triage : `.claude/tasks/1708-triage.md` (rapport de l'auditor, recopié dans le journal).

Causes retenues :
- `cockpit` est relu deux fois à 30 ms d'écart : l'action de l'utilisateur (`advanceStatus`, `onContributionSubmitted`, `onBlacklistSaved`, `@marked`) le relit elle-même, et l'événement Mercure qu'elle provoque le relit aussi. `fetchCockpit` ne réutilise pas une lecture en cours.
- `invention` est lue deux fois au montage : `GroupIndustryDetail.vue` (`onMounted`) et `ProjectInventionView.vue` (watcher immédiat).
- `container-verification` est lue au montage alors que seul `BomTable` (section BOM, fermée par défaut) l'affiche.
- Le second lot correspond à `status_changed` (règle par défaut + `refreshFlow`) après un changement de statut par l'utilisateur. Hypothèse compatible au milliseconde près, non confirmée par les logs d'accès.

La lenteur de chaque endpoint côté serveur relève de #1569.

## Règles

1. **Lecture en cours réutilisée.** Pour un même projet, un appel à `fetchCockpit`, `fetchInvention`, au chargement des `transport-legs`, de `P` (détail du projet) ou de la BOM, pendant qu'une lecture identique est en cours, ne lance pas de nouvelle requête : il attend la lecture en cours et en partage le résultat. Une fois la lecture terminée (succès ou échec), l'appel suivant relance une requête.
2. **Changement de projet.** Une lecture en cours pour le projet A n'est jamais réutilisée pour le projet B.
3. **Échec partagé.** Si la lecture en cours échoue, chaque appelant qui l'attendait reçoit le même état d'erreur que s'il avait lancé la requête ; aucune valeur précédente n'est présentée comme fraîche.
4. **Invention lue une fois.** Au montage de la page, `/invention` n'est lue qu'une fois, quel que soit le nombre de composants qui en ont besoin (vue, `ProjectInventionView`, `ProjectInvention` si l'onglet est ouvert).
5. **Vérification des containers à l'ouverture.** `container-verification` n'est lue qu'à la première ouverture de la section BOM (ou au montage si `?tab=bom`), puis sur les événements qui la rafraîchissent aujourd'hui tant que la section est ouverte.
6. **Règles de rafraîchissement inchangées.** `REFRESHES_BY_ACTION`, `DEFAULT_REFRESHES` et `refreshFlow` ne changent pas : un changement de statut relit toujours le flux. Seuls les doublons disparaissent.

## Exemples (tests rouges)

Compte des appels `apiRequest` par chemin, page montée sans `?tab`, projet en cours sur plusieurs stations, bloc transport déplié.

| Scénario | Endpoint | Attendu | Aujourd'hui |
|---|---|---|---|
| Montage | `/invention` | 1 | 2 |
| Montage | `/container-verification` | 0 | 1 |
| Montage puis ouverture de la section BOM | `/container-verification` | 1 | 1 |
| Montage avec `?tab=bom` | `/container-verification` | 1 | 1 |
| Montage avec `?tab=invention` | `/invention` | 1 | 3 |
| Montage, `advanceStatus` brouillon → en cours, puis `status_changed` reçu avant la réponse du cockpit | `/cockpit` après le montage | 1 | 2 |
| Même scénario | `/transport-legs` après le montage | 1 | jusqu'à 2 |
| Montage, contribution soumise puis `contribution_submitted` reçu pendant les relectures | `P`, `/bom`, `/cockpit` après le montage | 1 chacun | 2 chacun |
| Store : deux `fetchCockpit(A)` simultanés | requêtes `/cockpit` | 1, même résultat pour les deux | 2 |
| Store : `fetchCockpit(A)` terminé, puis `fetchCockpit(A)` | requêtes | 2 | 2 |
| Store : `fetchCockpit(A)` et `fetchCockpit(B)` simultanés | requêtes | 2 (une par projet) | 2 |
| Store : deux `fetchCockpit(A)` simultanés, la requête échoue | état des deux appelants | erreur pour les deux, cockpit non remplacé par une valeur plausible | — |

## Cas limites

- Lecture en cours puis navigation vers un autre projet : la réponse du projet A ne s'affiche pas sur la page du projet B (règle 2 ; comportement actuel des stores à conserver).
- Événement reçu juste après la fin d'une lecture : c'est une nouvelle lecture (règle 1), pour ne jamais garder une donnée antérieure à l'événement.
- Onglet caché : la fenêtre de regroupement des événements (`useCoalescedGroupProjectEvents`) ne change pas.

## Accès et fraîcheur

Aucun nouvel identifiant reçu, aucune donnée nouvelle : mêmes endpoints, mêmes contrôles côté API. La réutilisation est limitée à une lecture **en cours** : aucune réponse n'est mise en cache au-delà de sa durée de vol.

## Tests existants contredits ou modifiés

- `tests/views/GroupIndustry/groupIndustryDetailContainerVerification.spec.ts:126-143` fige la lecture au montage sans clic : contredit par la règle 5, à réécrire pour l'ouverture de la section.
- `tests/views/GroupIndustry/groupIndustryDetailEventCoalescing.spec.ts:63` (cockpit 1, distribution 2 après un événement) : reste valable, à vérifier.
- `tests/views/GroupIndustry/groupProjectRefreshes.spec.ts` : inchangé (règle 6).

## Hors périmètre

- Temps de réponse de chaque endpoint côté serveur, nombre de workers FrankenPHP : #1569.
- Différer `transport-legs` quand le bloc est replié, ou `sell-forecast`, `members` : changement d'affichage possible, non demandé.
- Confirmer le déclencheur du second lot par les logs d'accès Caddy (prod, à Sylvain).
- Objectif « vue d'ensemble sous 3 s » : se mesure en prod après déploiement, pas en test.

## Décisions (mode nuit, 2026-12-25)

- Réutiliser la lecture en cours dans les stores plutôt que retirer chaque relecture explicite des actions : couvre tous les appelants (statut, contribution, liste noire, marquage) en un seul endroit.
- Pas de changement des règles de rafraîchissement (le second lot reste légitime après un changement de statut).
- Glossaire : aucun terme ajouté.
