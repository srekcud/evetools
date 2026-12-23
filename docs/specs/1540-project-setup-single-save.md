# Spec — « Valider et démarrer » en un seul appel (#1540)

## Contexte

Mesure locale avant (copie jetable de la base dev, projet brouillon de 140 lignes dont 56 matière, 10 marchés, 3 passes) : une validation de l'Assistant de démarrage coûte 3,1 à 4,0 s. `PATCH workStations` 2,4 à 3,4 s (`planOf` + conseil `adviceOf` + `buildBom`), `PATCH blacklistTypeIds` inchangée 0,31 à 0,39 s (un `buildBom` pour rien), `GET bom` 0,15 à 0,21 s, 10 `POST sourcing-market` 72 à 109 ms au total. `saveSetup()` (`frontend/src/stores/group-industry/projectSetup.ts`) enchaîne N + 3 appels et deux reconstructions de la BOM.

## Règles

- **R1. Liste de blocage inchangée, pas de reconstruction.** `UpdateProjectProcessor::changeTheBlacklist()` compare, avant `buildBom()`, les types (ordre indifférent, doublons ignorés) et les groupes résolus (`IndustryBlacklistService::resolveGroupIds`, ordre indifférent) à ceux du projet. Si rien ne change : rien n'est écrit, aucun `buildBom()`. Les refus de statut (projet terminé, groupes hors brouillon) restent contrôlés avant la comparaison, comme aujourd'hui.
- **R2. Nouvelle opération** `POST /industry/projects/{projectId}/setup`, ressource `ProjectSetupResource` (`shortName: 'ProjectSetup'`, tag `Group Industry - Setup`), `uriVariables` avec `Link(fromClass: IndustryProjectResource::class)`, `status: 200`, `security: is_granted('ROLE_USER')`, input `SaveProjectSetupInput`, processeur `SaveProjectSetupProcessor`. Les endpoints existants (PATCH du projet, POST et DELETE `sourcing-market`) restent tels quels.
- **R3. Input.** `workStations` : tableau `WorkType` → id de structure ou `null` (mêmes contraintes que `UpdateProjectInput::$workStations`, `[]` accepté = aucune station). `blacklistTypeIds` : liste d'entiers positifs ou `null` (= inchangée), au plus `UpdateProjectInput::MAXIMUM_BLACKLIST_ENTRIES`. `markets` : objet type id (entier positif) → `jita` ou `structure`, au plus 500 entrées, valeur hors enum = 422 de validation. Les trois champs sont facultatifs (défauts : `[]`, `null`, `[]`).
- **R4. Accès.** Un seul contrôle de projet : propriétaire ou administrateur accepté. L'opération appelle `ProjectAccessChecker::assertAdminOrOwner` (comme `UpdateProjectProcessor`) puis `SourcingMarketAccess::assertMayChoose` (comme `ChooseSourcingMarketProcessor`) ; 404 si le projet n'existe pas (`UuidOrNotFound`), 401 sans utilisateur. Projet terminé : 400 « The setup of a completed project cannot be saved ».
- **R5. Une seule transaction, une seule reconstruction.** Dans `EntityManager::wrapInTransaction` :
  1. les stations sont posées par `ProjectWorkStationChoices` sans reconstruire (nouvelle méthode qui renvoie si quelque chose a changé ; `change()` existant = cette méthode puis `buildBom()`, comportement inchangé pour le PATCH) ;
  2. la liste de blocage de types est posée si `blacklistTypeIds` est non nul et diffère de celle du projet (règle R1) ; refus de statut : projet terminé = 400, comme aujourd'hui ;
  3. si les stations ou la liste ont changé : **un seul** `buildBom($project, $owner, refuseToDropWorkedLines: statut ≠ brouillon)` ; sinon aucun ;
  4. après cette reconstruction, chaque entrée de `markets` est posée sur **toutes** les lignes matière du projet (`!isJob()`) de ce type id (`setSourcingMarket`) ;
  5. un seul `flush`.
- **R6. Tout ou rien.** Une station refusée (`InvalidArgumentException`) = 422 avec le message, comme le PATCH ; un `RuntimeException` de `buildBom` = 400 avec le message ; un type id de `markets` sans ligne matière dans la BOM reconstruite = 422 « No material line of the project buys the type {id} » (jamais ignoré). Dans tous ces cas, rien n'est persisté et rien n'est publié.
- **R7. Une publication Mercure.** Après le `flush`, une seule publication du topic `industry-project` par membre accepté (`BomLineMarkNotifier::notifyProjectChanged`, nouvelle méthode statique, données `{projectId}` sans `lineId`), au lieu d'une par ligne. Aucune publication si l'appel est refusé.
- **R8. Réponse.** `ProjectSetupResource` : `id` (id du projet), `bomRebuilt` (bool), `marketsApplied` (nombre de lignes matière dont le marché a été posé).
- **R9. Front.** `saveSetup(projectId, input)` n'envoie plus qu'un `POST /industry/projects/{id}/setup` avec `{ workStations, blacklistTypeIds (omis si null), markets }` où `markets` est l'objet `{ [typeId]: market }` construit depuis `input.markets` ; plus de `PATCH`, de `GET bom` ni de `POST sourcing-market`. Le type `SetupSaveInput` et ses appelants (`ProjectSetup.vue`, deux appels) ne changent pas. Échec : `saveError` reçoit le message de l'erreur (message générique `saveFailed` conservé), `saving` revient à `false`, retour `false`. `SetupLineNotFoundError` devient inutile (la ligne manquante est un 422 serveur).
- **R10. Point 4 de l'issue** (conseil limité aux types changés) : hors de cette spec. Décidé après la mesure de la nouvelle opération (journal) : seulement si `adviceOf()` domine encore et que le changement reste dans `ProjectWorkStationChoices::change()`.

## Exemples (tests rouges)

| # | Cas | Attendu |
|---|---|---|
| E1 | Blocage `[10, 20]` envoyé, projet à `[20, 10]` | aucun `buildBom`, rien écrit |
| E2 | Blocage `[10, 20]`, projet à `[20]` | écrit, un `buildBom` |
| E3 | Groupes envoyés identiques aux groupes du projet, types absents | aucun `buildBom` |
| E4 | Projet terminé, types seuls envoyés | 400 inchangé |
| E5 | Setup : stations changées + blocage changé + 3 marchés | un seul `buildBom`, 3 marchés posés, un flush, une publication par membre accepté |
| E6 | Setup : stations identiques, blocage `null`, marchés `{}` | aucun `buildBom`, `bomRebuilt: false`, `marketsApplied: 0` |
| E7 | Setup : stations identiques, blocage identique, 2 marchés | aucun `buildBom`, 2 marchés posés |
| E8 | Setup : marché pour un type id absent de la BOM | 422 « No material line… », aucun marché posé, aucun flush, aucune publication |
| E9 | Setup : station refusée (structure d'un autre propriétaire) | 422, rien d'écrit |
| E10 | Setup : `buildBom` lève (limite de lignes) | 400 avec le message, rien d'écrit |
| E11 | Setup sur un projet terminé | 400 |
| E12 | Setup par un membre simple, ou un tiers | 403 |
| E13 | Setup, type id présent sur deux lignes matière | les deux lignes reçoivent le marché |
| E14 | Setup, marché `"moon"` | 422 de validation |
| E15 | Front : `saveSetup` avec stations, blocage `[5]`, marchés `[{typeId 5, structure}, {typeId 7, jita}]` | un seul `POST /industry/projects/{id}/setup` avec `{ workStations, blacklistTypeIds: [5], markets: {"5": "structure", "7": "jita"} }` |
| E16 | Front : blocage `null`, marchés `[]` | un seul POST sans `blacklistTypeIds`, `markets: {}` |
| E17 | Front : le POST échoue (422) | retour `false`, `saveError` = message, `saving` `false` |

## Accès et fraîcheur

Mêmes contrôles que les deux processeurs d'origine (R4), plus le scoping de `markets` au projet : les lignes sont lues sur le projet de l'URL seulement, jamais par id de ligne reçu. Les structures de `workStations` restent contrôlées contre celles du propriétaire (`ProjectWorkStationChoices::choiceOf`). Aucune donnée d'un autre utilisateur n'est lue ou renvoyée.

## Tests existants contredits ou modifiés

- `tests/Unit/State/Processor/Industry/Project/UpdateProjectProcessorTest.php` : les tests de blocage qui attendent `buildBom` avec une liste identique (règle R1) changent leur donnée ou leur attente ; ceux qui envoient une liste différente restent.
- `frontend/tests/stores/groupProjectSetup.spec.ts` : les deux tests de `saveSetup` décrivent l'ancien enchaînement ; ils passent à E15 à E17.

## Hors périmètre

- Retirer les endpoints existants ; modifier le gabarit de `ProjectSetup.vue` (autre thread, #1539) au-delà de l'appel de sauvegarde.
- Conseil limité aux types changés (R10) ; mesure en production (action Sylvain).
- Publication Mercure `group-project` (topic `/group-project/{id}/events`) : non utilisée ici.

## Termes du glossaire

« Assistant de démarrage » : ajouter que la validation écrit stations, blocage et marchés par un seul appel `POST /industry/projects/{id}/setup` (une reconstruction de BOM).
