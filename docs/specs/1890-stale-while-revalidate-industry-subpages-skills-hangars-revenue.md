# #1890 (lot 6) : dernières données tout de suite, Compétences, Hangars, Revenus Industrie

## Contexte

Les lots précédents (`docs/specs/1890-stale-while-revalidate*.md`) ont posé `services/keptAnswers.ts`, `composables/useKeptAnswer.ts` et `services/keptEndpoints.ts`. Leurs règles (réponse gardée par clé en mémoire et `sessionStorage`, liée au jeton, copie profonde, effacée à la déconnexion et au 401, relecture toujours lancée, échec de relecture = comportement d'erreur actuel et entrée effacée, pas de TTL, Mercure inchangé) s'appliquent telles quelles. Patron : `stores/industry/blueprints.ts` (`showKeptLibrary`, `dropKeptLibrary`, `isShowingKept`).

## Périmètre

| Page | Lecture gardée | Clé |
|---|---|---|
| Compétences (`IndustrySkills.vue`) | gains de compétences d'un personnage | `/me/characters/{characterId}/skill-gains` |
| Hangars (`IndustryHangars.vue`) | visibilité des hangars de la corporation | `/me/corporation/assets/visibility` |
| Revenus Industrie (`IndustryRevenue.vue`) | rapport de revenus par période | `/ledger/industry?days={n}` |

## Exclus et restes

- `/me/bridge/acknowledgements` n'est jamais gardé : sa suppression, lancée depuis une valeur gardée, serait destructive. `useTodoItems` (sources « À faire » du tableau de bord) reste lu en direct : chaque ligne d'extracteur ou d'alerte de prix y est masquée tant que les acquittements ne sont pas lus, garder les autres sources n'afficherait rien de plus.
- `/ledger/dashboard` (sélecteur de période de Revenus Industrie) n'est pas gardé, comme pour la Balance. La Balance reste exclue.
- Restent pour un lot suivant : onglets d'Analyse (calculs à la demande selon des filtres) et panneau de configuration.

## Règles

1. À l'ouverture de la page, la réponse gardée est affichée avant toute réponse du serveur ; la lecture est toujours relancée.
2. Marqueurs « Mise à jour… » (FR) / « Updating… » (EN) : `skills-refreshing` (`industry.skillGains.refreshing`), `hangars-refreshing` (`industry.hangars.refreshing`), `industry-revenue-refreshing` (`revenue.industry.refreshing`). Visible tant que la donnée affichée vient du gardé ; sans gardé : affichage actuel (squelette), aucun marqueur.
3. Une réponse gardée n'écrase jamais des données déjà chargées dans le store (compétences : seulement si les gains affichés ne sont pas ceux du personnage demandé).
4. Relecture réussie : données remplacées, marqueur disparu. Relecture en échec : comportement d'erreur actuel (`error` du store, `loadFailed` des Hangars), gardé retiré, entrée effacée. Un gardé vide ne montre pas « aucun résultat » : Compétences sans ligne, Revenus sans mois et Hangars sans division attendent la lecture fraîche (squelette).
5. Compétences : un gardé par personnage. Changer de personnage montre le gardé de ce personnage s'il existe ; sinon le squelette, jamais les gains d'un autre personnage sous un marqueur « Mise à jour… ».
6. Hangars : le panneau d'édition de la visibilité (directeur) n'apparaît que sur une donnée fraîche. Un enregistrement relit la visibilité (comportement actuel) et met à jour la réponse gardée. `Assets.vue` et `AccountSettings.vue` (même composable) n'affichent jamais de gardé.
7. Revenus Industrie : une réponse gardée par nombre de jours ; au montage, seul le gardé de la période affichée est montré. Un changement de période garde le comportement actuel.
8. Le voile de chargement (`LoadingOverlay`) n'est pas posé sur une donnée gardée (il masque le gain).
9. À la fermeture de la page, les réponses gardées encore affichées sont retirées de l'état ; mémoire et `sessionStorage` restent.
10. `DataFreshness` et les autres lectures de ces pages ne sont pas modifiés.

## Exemples

| Situation | Entrée | Attendu |
|---|---|---|
| Retour sur Compétences | gains gardés du personnage A, serveur muet | tableau, marqueur, pas de squelette |
| Bascule vers B sans gardé | gains A gardés affichés | squelette, aucun gain de A ; des gains A frais restent sous le voile de chargement (comportement existant, #1578) |
| Revenus 90 jours | rapport gardé de 3 mois | 3 lignes, marqueur ; 30 jours gardé ignoré |
| Revenus gardé sans mois | `months: []` | squelette jusqu'à la lecture fraîche |
| Hangars directeur | visibilité gardée | tableau et marqueur, pas de panneau d'édition ; panneau après lecture fraîche |
| Hangars en échec | 500 | `loadFailed`, gardé retiré |
| Acquittements | tableau de bord ouvert | `/me/bridge/acknowledgements` jamais dans les réponses gardées |
| Première visite | rien de gardé | affichage actuel, aucun marqueur |

## Décisions (mode nuit)

- 9 fichiers de production : `keptEndpoints.ts`, `skillGains.ts`, `IndustrySkills.vue`, `useCorporationAssetVisibility.ts`, `IndustryHangars.vue`, `ledger.ts`, `IndustryRevenue.vue`, `en.json`, `fr.json`.
- Pas de TTL ; pas de mise à jour optimiste ; Mercure inchangé.

## Hors périmètre

`KeepAlive` (#1891), rendu par bloc (#1894), squelettes (#1892), Analyse, configuration, Balance, acquittements.
