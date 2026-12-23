# #1618 — Dashboard : grille des personnages à la place des cartes KPI

Source : `.claude/tasks/ux-audit-2026-12-23/shell-transverse.md` §7.1. Front seul, aucune migration, aucun changement backend (`/api/me/wallets` renvoie déjà `characterId` = `Character.id`, `balance` nullable, `incomplete`).

## Règles

1. `Dashboard.vue` supprime les deux cartes KPI (« Characters », « Wallet ») et les cartes personnage. Le bouton « Add character » et ses erreurs, la bannière d'erreur du wallet (avec Retry), la bannière Mercure, la zone « To do », BridgeProgress, BridgeBalance et le fil d'activité restent inchangés.
2. Nouveau composant `components/dashboard/CharacterGrid.vue` : un tableau, une ligne par personnage, principal en premier (ordre stable sinon). Colonnes : personnage, corporation, solde, jeton, fraîcheur, action. Légende de table lisible par lecteur d'écran (`<caption class="sr-only">`), `scope` sur les en-têtes.
3. Personnage : portrait `hud-hex` via `useEveImages().getCharacterPortraitUrl` et `@error="onImageError"` (comme `AccountMenu`), `alt=""`, nom tronqué avec `title`, mention texte « Main » pour le principal (pas d'étoile seule).
4. Corporation : nom ; l'alliance, si présente, en seconde ligne.
5. Solde : `IskAmount` pour une valeur connue. Inconnue : `UnknownValue` avec une raison. Raisons : chargement du wallet échoué → « wallet could not be loaded » ; pas d'entrée ou `balance` null avec jeton invalide → « token expired: re-authorise to read the balance » ; `balance` null avec jeton valide → « ESI did not return this balance ». En cours de chargement : `UnknownValue loading`.
6. Jeton : pastille + texte (« Valid » / « Expired »), jamais la couleur seule.
7. Fraîcheur : `DataFreshness` (source `assets`, la synchronisation des assets est la seule à écrire `Character.lastSyncAt`) alimentée par `syncedAtFreshness(character.lastSyncAt, null)`. `lastSyncAt` null s'affiche « unknown date » (valeur inconnue visible).
8. Action : un bouton « Re-authorise » (`btn-warning`) sur la ligne d'un personnage dont le jeton est invalide, absent sur les jetons valides. Il reprend le flux de `Characters.vue` (`/auth/eve/redirect`, `eve_oauth_action = reauthorize`, `eve_oauth_character_id = character.id`). Échec : bannière d'erreur `role="alert"`. Bouton désactivé pendant l'appel de sa ligne, `aria-label` « Re-authorise {name} ».
9. Pied de table : « Total » + somme. Total inconnu (`UnknownValue`, raison « no balance could be read ») si le wallet a échoué ou si `incomplete` et aucun solde connu. Somme partielle : valeur + ligne `dashboard.kpi.partialTotal` (« Partial total: N unknown balance »). `wallets` vide et `incomplete` faux : le total serveur s'affiche (cas actuel conservé).
10. Aucun personnage : une ligne « No characters linked yet » (pas `role="alert"`), le pied de table reste.
11. `AdminKpiGrid` : mêmes `props` (`stats`, `queues`, `scope`) mais chaque scope rend des `SummaryBand` (cellules `unit: 'count'`, `value: null` pour une donnée absente, avec `unknownReason`), plus de cartes à icône. Scope `operations` : 1 bande ; `users` : 2 bandes (comptes ; personnages et jetons) ; `statistics` : 3 bandes (plateforme ; notifications ; marché). Les libellés réutilisent `admin.kpi.*` ; nouveaux libellés de bande `admin.kpi.band.*`.
12. i18n en + fr pour toute clé ajoutée ; aucune clé existante retirée (les clés `dashboard.kpi.characters|linkedAccounts|wallet|iskTotal` deviennent mortes et sont conservées, question dans le journal).

## Exemples

| Entrée | Ligne / pied |
|---|---|
| Ilyra, jeton valide, solde 1 500 000,5 | solde « 1.50 M », jeton « Valid », pas de bouton |
| Doran, jeton invalide, `balance` null | solde `?` + raison « token expired… », jeton « Expired », bouton « Re-authorise Doran » |
| 2 personnages, 1 solde inconnu | pied : 1.50 M + « Partial total: 1 unknown balance » |
| wallet en erreur 500 | bannière + Retry, soldes `?`, total `?` |
| `lastSyncAt` null | « Assets · unknown date » |

## Hors périmètre

Page Characters, scopes manquants (le type `Character` du store n'a pas `hasMissingScopes`), fraîcheur propre à chaque donnée du personnage (wallet, skills) : seul l'horodatage de la synchronisation des assets existe sur le personnage.

## Décisions ouvertes (journal)

- Bouton de ré-autorisation seulement pour les jetons invalides.
- Clés i18n `dashboard.kpi.*` mortes conservées.
- La colonne Fraîcheur reflète la dernière synchronisation des assets du personnage (à la demande, donc `unknown date` tant qu'elle n'a pas eu lieu).
