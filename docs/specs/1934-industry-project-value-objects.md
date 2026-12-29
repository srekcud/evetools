# #1934 — Value objects dans IndustryProject à la place des setters

Mode nuit : spec validée en autonomie, questions tranchées sur la recommandation (section Décisions).

## Contexte

`IndustryProject` a 98 méthodes publiques dont une majorité d'accesseurs. Des champs liés (vente, réglages de production, calcul du plan) sont des colonnes plates modifiées de l'extérieur par `UpdateProjectProcessor`, `IndustryProjectService::createProject`, `ProjectWorkStationChoices`, `ComputeProjectPlanHandler`. Les invariants vivent dans ces appelants (ex. `ProjectFees` côté entrée API) et le retour arrière après un échec de `buildBom` se fait en rappelant deux setters avec les valeurs précédentes.

## Périmètre du lot (trois concepts)

Chaque concept devient un embeddable Doctrine **immuable**, avec `columnPrefix: false` : les noms de colonnes, types et défauts restent ceux d'aujourd'hui. **Aucune migration**, aucune donnée touchée ; `doctrine:schema:validate` et `doctrine:migrations:diff` restent sans écart.

| Concept (glossaire) | Colonnes reprises |
|---|---|
| **Réglages de vente** (`ProjectSaleSettings`) | `sellStructureId`, `sellStructureName`, `brokerFeePercent`, `salesTaxPercent` |
| **Réglages de production** (`ProjectProductionSettings`) | `workStations`, `acceptsOutsideFavoriteSystem`, `minimumOutsideSaving`, `excludesInvention`, `producerCharacterIds`, `blacklistGroupIds`, `blacklistTypeIds`, `lineRentalRatesOverride` |
| **Calcul du plan** (`ProjectPlanComputation`) | `planStatus`, `planError`, `pendingPlan` |

`inventionInventor` reste sur l'entité (association, un embeddable ne porte pas d'association). Les colonnes DQL et les requêtes qui nomment ces champs sont migrées vers le chemin embarqué (`p.saleSettings.brokerFeePercent`).

## Règles

1. **Immuabilité par l'API** : un embeddable n'a aucun setter, classe `final`, constructeur privé, propriétés non `readonly` (Doctrine `refresh()` réécrit l'embeddable ; `readonly` lèverait une `LogicException`). Chaque changement renvoie une nouvelle instance et l'entité remplace la propriété. Le retour arrière d'un échec devient « garder l'instance précédente et la remettre ». Ne jamais garder un VO à travers un `refresh()`.
2. **Réglages de vente**
   - R2a. Courtage et taxe de vente : chacun `null` (hérite du profil du vendeur) ou fini dans `[0, 100]`. Hors bornes : `InvalidArgumentException`.
   - R2b. Les deux changent ensemble par `withFees(?float $brokerFeePercent, ?float $salesTaxPercent)` (un 10/80 vers 80/10 est valide) ; tous deux renseignés : somme au plus `100`. La constante `MAXIMUM_PERCENT` vit dans `ProjectSaleSettings` (deptrac interdit `Entity` vers `ApiResource`) et `ProjectFees::MAXIMUM_PERCENT` la référence ; l'entrée API garde son message de validation.
   - R2c. Structure de vente : `sellingAt(int $id, string $name)` avec `id > 0` (le nom, même vide, est un affichage) ; `sellingNowhere()` met `id` et `name` à `null`. Pas d'état « nom sans id ».
3. **Réglages de production**
   - R3a. `minimumOutsideSaving` : fini et `>= 0`, sinon `InvalidArgumentException`. Défaut `IndustryProject::DEFAULT_MINIMUM_OUTSIDE_SAVING` (constante inchangée sur l'entité).
   - R3b. `blacklistGroupIds` et `blacklistTypeIds` : dédoublonnés, ordre d'entrée conservé, réindexés (`array_values`), **sans refus d'id** (les réglages du joueur peuvent contenir `0`, un refus bloquerait la création).
   - R3c. `workStations` : un tableau vide est stocké `null` et relu `[]` (comportement actuel).
   - R3d. `producerCharacterIds` : `null` (tous les personnages du propriétaire) ou liste non vide d'entiers `> 0` sans doublon ; `[]` est refusé (l'entrée API l'arrête déjà).
   - R3e. `lineRentalRatesOverride` : `null` ou carte `string => int|float`, valeurs finies `>= 0` (l'écran accepte les décimales).
4. **Calcul du plan** : machine `Ready` (défaut) → `Computing` → `Ready` ou `Failed`. `requestedWith(requestId, workStations, blacklistTypeIds, markets)` fusionne `workStations`/`markets` sur l'attente (`array_replace`) et garde le `blacklistTypeIds` précédent si `null` ; `ready()` vide erreur et attente ; `failed($error)` garde l'erreur et vide l'attente ; `isAwaiting($requestId)` n'est vrai que si `Computing` avec cet identifiant. Comportement identique à l'actuel, déplacé dans le VO.
5. **API de l'entité** : les getters publics existants (`getBrokerFeePercent`, `getWorkStations`, `getPlanStatus`…) restent et délèguent à l'embeddable. Les setters des champs repris sont supprimés et remplacés par `getSaleSettings()`, `getProductionSettings()`, `changeSaleSettings(ProjectSaleSettings): static`, `changeProductionSettings(ProjectProductionSettings): static` ; `requestPlanComputation`, `markPlanReady`, `failPlanComputation` gardent leur signature.
6. **Valeurs par défaut** : projet neuf = `ProjectSaleSettings::unset()`, `ProjectProductionSettings::defaults()`, `ProjectPlanComputation::ready()`. Un projet hydraté depuis une ligne existante (même tout-`NULL`) donne les mêmes valeurs qu'avant.
## Exemples chiffrés

| Entrée | Sortie |
|---|---|
| `ProjectSaleSettings::unset()` | courtage `null`, taxe `null`, structure `null`/`null` |
| `withFees(3.0, 4.5)` | `3.0` / `4.5` ; `withFees(0.0, 100.0)` et `withFees(null, 100.0)` acceptés |
| `withFees(100.1, null)`, `withFees(-0.01, 1.0)`, `withFees(NAN, null)` | `InvalidArgumentException` |
| `withFees(60.0, 40.1)` | `InvalidArgumentException` (somme 100,1) ; `withFees(60.0, 40.0)` accepté |
| `withFees(10.0, 80.0)` puis `withFees(80.0, 10.0)` | accepté, `80.0` / `10.0` |
| `sellingAt(60003760, 'Jita IV')` puis `sellingNowhere()` | id/name `null` après le second appel ; `sellingAt(60003760, '')` accepté ; `sellingAt(0, 'x')` refusé |
| `defaults()->withBlacklistTypeIds([34, 34, 35, 0])` | `[34, 35, 0]` |
| `defaults()->withMinimumOutsideSaving(-0.01)` / `NAN` / `INF` | `InvalidArgumentException` |
| `defaults()->withWorkStations([])` | `getWorkStations() === []` |
| `defaults()->withProducerCharacterIds([])` | `InvalidArgumentException` ; `null` accepté ; `[7, 7]` refusé ; `[0]` refusé |
| `defaults()->withLineRentalRatesOverride(['mfg' => 1.5])` | accepté ; `['mfg' => -1]` refusé |
| `ready()->requestedWith('a', ['mfg' => 'S1'], [34], [])->requestedWith('b', ['react' => 'S2'], null, [])` | `Computing`, `isAwaiting('b')` vrai, `isAwaiting('a')` faux, stations `['mfg' => 'S1', 'react' => 'S2']`, `blacklistTypeIds` `[34]` |
| `…->failed('boom')` | `Failed`, erreur `boom`, plus d'attente |
| PATCH des frais de 10/80 vers 80/10 sur un projet | accepté (test du processor) |

## Cas limites

- Un projet existant en base dont tous les champs de vente sont `NULL` doit s'hydrater en `ProjectSaleSettings` non nul (vérifié par un test d'intégration : persister, vider l'identity map, relire).
- Un projet existant avec `blacklist_type_ids` en doublon (donnée ancienne) s'hydrate sans exception : l'hydratation ne passe pas par les gardes (les gardes s'appliquent aux `with…`).
- Le retour arrière de `changeTheStructurePolicy` et `changeTheBlacklists` (échec de `buildBom`) remet l'instance précédente ; aucune valeur intermédiaire n'est visible après l'exception.
- `ComputeProjectPlanHandler` relit les réglages de production après `apply()` avant d'y changer la liste noire (sinon les stations seraient perdues).
- `CreateProjectTemplateProcessor` écrit sur `IndustryProjectTemplate` : non concerné.

## Accès et fraîcheur

Aucun nouvel endpoint, aucune ressource API ni scope : les contrôles d'accès existants (propriétaire, membre accepté) ne changent pas. Aucune donnée ESI lue ou écrite.

## Tests existants modifiés

Les tests qui appellent un setter supprimé (`setBrokerFeePercent`, `setSalesTaxPercent`, `setSellStructure`, `setWorkStations`, `setAcceptsOutsideFavoriteSystem`, `setMinimumOutsideSaving`, `setExcludesInvention`, `setProducerCharacterIds`, `setBlacklistGroupIds`, `setBlacklistTypeIds`, `setLineRentalRatesOverride`) passent aux méthodes d'intention. Aucune assertion métier n'est affaiblie : seule la façon de préparer l'entité change. Les tests de `requestPlanComputation`/`markPlanReady` restent tels quels.

## Hors périmètre

`personalUse`, `private`, `status`, `completedAt`, `surplusStoredAt`, `notes`, `name`, `shortLinkCode`, `mineralPlan`, `template`, `owner` et les collections (`containers`, `items`, `members`…) : restent sur l'entité (lots suivants, #1934 reste ouverte). `IndustryProjectTemplate` (mêmes champs, autre entité) n'est pas touchée. Aucune suppression de réglage, colonne, route ou écran.

## Décisions (nuit)

- D1. Embeddables immuables à `columnPrefix: false` plutôt que colonnes préfixées : respecte « la migration garde les données » sans migration.
- D2. Trois concepts seulement (vente, production, calcul du plan) pour une PR relisable ; le reste est noté sur l'issue, pas de `Closes`.
- D3. Les getters existants sont conservés (appelés plus de 100 fois) ; seuls les setters des champs repris disparaissent.
- D4. Gardes vérifiées sur les appelants (note de câblage `.claude/tasks/1934-wiring.md`) : R2a, R2b, R3a, R3d gardées (déjà imposées par la validation d'entrée) ; R2c, R3b, R3e assouplies (réglages du joueur ou écran produisent des valeurs que l'entrée API laisse passer).
- D5. `withFees` unique plutôt que deux `with…` : la règle de somme rendrait deux appels dépendants de l'ordre.

## Termes du glossaire ajoutés

**Réglages de vente**, **Réglages de production**, **Calcul du plan** (définitions dans `docs/glossary.md`).

# Lot 2 : cycle de vie du projet (`ProjectLifecycle`)

Mode nuit, décisions D6 à D9 tranchées sur la recommandation. Le lot 1 (PR #1993) est fusionné ; ce lot extrait le **cycle de vie** et laisse l'identité et l'usage (`name`, `notes`, `private`, `personalUse`) au lot suivant.

## Périmètre

Embeddable immuable `ProjectLifecycle` (`final`, constructeur privé, propriétés non `readonly`, `columnPrefix: false`) sur les colonnes existantes `status`, `completed_at`, `surplus_stored_at`. **Aucune migration** (`doctrine:schema:validate` sans écart). `surplusStoredBy` reste sur l'entité (association). Les DQL passent aux chemins embarqués (`p.lifecycle.status`, `p.lifecycle.completedAt`) : `IndustryProjectRepository`, `IndustryProjectParticipantRepository`, `IndustryProjectCourierContractRepository` et tout autre repository trouvé par les tests d'intégration.

## Règles

7. **Transitions** (glossaire « Cycle de vie », déplacées de `UpdateProjectProcessor::VALID_TRANSITIONS`) : `draft` → `published` ou `in_progress` ; `published` → `in_progress` ; `in_progress` → `selling` ; `selling` → `completed` ; usage personnel : `in_progress` → `completed` à la place de `in_progress` → `selling` (pas de phase Vendre, #1210 ; `selling` → `completed` reste permis). `startSelling()` est le chemin hors usage personnel ; `moveTo` applique la table complète. Toute autre transition : `\DomainException` `Cannot transition from "<de>" to "<vers>"`.
8. **Méthodes d'intention du VO** : `draft()`, `publish()`, `start()`, `startSelling()`, `complete(\DateTimeImmutable $at, bool $personalUse)` (pose `completedAt`), `moveTo(ProjectStatus $target, bool $personalUse, \DateTimeImmutable $at)` (même table, `draft` jamais cible), `reaching(ProjectStatus $status, ?\DateTimeImmutable $completedAt = null)` (restaure un état connu sans rejouer les transitions, pour les fixtures ; `$completedAt` refusé hors `completed`, jamais inventé).
9. **Surplus rangé** (glossaire) : `canStoreSurplus()` vrai en `selling` et `completed` ; `storingSurplus(\DateTimeImmutable $at)` refuse (`\DomainException`) hors de ces statuts (`The surplus can be stored once the project is selling or completed`) et si déjà rangé (`The surplus is already stored`), sans annulation. `completedAt` et `surplusStoredAt` ne changent que par ces méthodes.
10. **Entité** : getters conservés (`getStatus`, `isCompleted`, `getCompletedAt`, `getSurplusStoredAt`, `getSurplusStoredBy`) ; ajoutés `getLifecycle()`, `advanceTo(ProjectStatus $target, \DateTimeImmutable $at): static` (passe `isPersonalUse()` au VO), `changeLifecycle(ProjectLifecycle): static` (restauration d'un état connu, pour les fixtures de tests ; aucun appelant dans `src/`) ; `markSurplusStored(User, \DateTimeImmutable)` garde sa signature et délègue au VO. Supprimés : `setStatus`, `setCompletedAt`.
11. **Appelants** : `UpdateProjectProcessor` appelle `advanceTo` (la garde `PlanComputationInProgress` et l'exécution de `freeze`/`releaseAllOfProject`/`clearForProject` restent dans le processor, message 400 inchangé, y compris pour un statut inconnu) ; `StoreSurplusProcessor` garde le contrôle `canStoreSurplus()` avant le calcul du surplus (ordre des 409 inchangé) et mappe la `\DomainException` du VO en 409 avec le même message ; `DemoIndustry` passe par `advanceTo`.

## Exemples chiffrés

| Entrée | Sortie |
|---|---|
| `draft()->start()->startSelling()->complete($t, false)` | `completed`, `completedAt` = `$t` |
| `draft()->start()->complete($t, false)` | `DomainException` ; avec `true` : `completed` |
| `draft()->moveTo(Selling, false, $t)`, `draft()->moveTo(Draft, …)`, `completed->moveTo(InProgress, …)` | `DomainException` `Cannot transition from "draft" to "selling"` etc. |
| `draft()->publish()->start()` ; `draft()->start()->publish()` | `in_progress` ; `DomainException` |
| `reaching(Selling)` ; `reaching(Completed, $t)` ; `reaching(Selling, $t)` | `selling` ; `completed` à `$t` ; `InvalidArgumentException` |
| `draft()->storingSurplus($t)` ; `reaching(Selling)->storingSurplus($t)->storingSurplus($u)` | `DomainException` ; second appel `DomainException`, `surplusStoredAt` reste `$t` |
| un projet existant en base (colonnes lues) | s'hydrate sans passer par les gardes (donnée ancienne : `completed` sans `completed_at`) |

## Cas limites

- `refresh()` réécrit l'embeddable : `StoreSurplusProcessor` relit `surplusStoredAt` après `refresh` (déjà le cas) ; jamais de VO gardé à travers un `refresh`.
- Les index `industry_projects(status)` restent (nom de colonne inchangé).
- `ProjectStatus::from()` d'un statut inconnu côté API reste un 400 `Cannot transition from "<courant>" to "<inconnu>"`.

## Tests existants modifiés

Les appels `setStatus(...)`, `setCompletedAt(...)` sur un `IndustryProject` passent à `advanceTo`/`changeLifecycle(ProjectLifecycle::reaching(...))`. Aucune assertion n'est affaiblie ni retirée ; `IndustryProjectSurplusStoredTest` et les tests de `markSurplusStored` préparent un projet `selling` (`reaching(Selling)`) car le VO exige ce statut. Les tests qui lisent `UpdateProjectProcessor::VALID_TRANSITIONS` n'existent pas (vérifié).

## Hors périmètre

`name`, `notes`, `private`, `personalUse`, `mineralPlan`, `template`, `owner`, `shortLinkCode`, `inventionInventor`, collections : restent sur l'entité (#1934 reste ouverte, `Part of`). Aucune suppression de réglage, colonne, route ou écran.

## Décisions (nuit, lot 2)

- D6. `surplusStoredBy` reste hors VO (un embeddable ne porte pas d'association) ; `markSurplusStored` coordonne les deux.
- D7. Transitions dans le VO plutôt que dans le processor : c'est l'invariant visé par l'issue ; `PlanComputationInProgress` reste dans le processor (état d'un autre objet valeur, exception HTTP).
- D8. `changeLifecycle` et `reaching` servent à restaurer un état connu (fixtures de tests) ; les chemins métier et la démo passent par `advanceTo`.
- D9. Identité et usage reportés : ce lot migre déjà une centaine d'appels `setStatus` dans une cinquantaine de fichiers de tests, et le grep de `setName`/`setPrivate`/`setPersonalUse` ne distingue pas `Character::setName` ; un lot de plus.
