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

# Lot 3 : identité et usage du projet (`ProjectIdentity`, `ProjectUsage`)

Mode nuit, décisions D10 à D13 tranchées sur la recommandation. Lots 1 (#1993) et 2 (#2032) fusionnés. Ce lot extrait `name`, `notes`, `private`, `personalUse` ; `mineralPlan`, `template`, `owner`, `shortLinkCode`, `inventionInventor` et les collections restent sur l'entité.

## Périmètre

Deux embeddables immuables (`final`, constructeur privé, propriétés non `readonly`, `columnPrefix: false`), sur les colonnes existantes : **aucune migration**, `doctrine:schema:validate` sans écart.

| Concept (glossaire) | Colonnes reprises |
|---|---|
| **Identité du projet** (`ProjectIdentity`) | `name`, `notes` |
| **Usage du projet** (`ProjectUsage`) | `private`, `personal_use` |

Les chemins DQL ou critères qui nomment ces champs passent au chemin embarqué (`p.usage.private`, `findOneBy(['identity.name' => …])`).

## Règles

12. **Identité** : `ProjectIdentity::unnamed()` (nom `null`, notes `null`). `renamed(?string $name)` : le nom est rogné ; `null` ou blanc donne `null` ; plus de 255 caractères (longueur de colonne, comptée en caractères) lève `\InvalidArgumentException` ; les notes sont inchangées. `withNotes(?string $notes)` : `''` devient `null`, le texte est conservé tel quel (pas de rognage), le nom est inchangé. Aucune borne de longueur sur les notes (les 5 000 caractères restent dans la validation d'entrée : deptrac interdit `Entity` vers `ApiResource`).
13. **Usage** : `ProjectUsage::privateProject()` (défaut des colonnes : `private` vrai, `personalUse` faux). `shared()` et `madePrivate()` ne changent que `private` ; `forPersonalUse()` ne change que `personalUse` (vrai) ; chacun renvoie une nouvelle instance. `reaching(bool $private, bool $personalUse)` restaure un état connu (fixtures de tests, hydratation de la démo : aucun appelant métier dans `src/`).
14. **Source unique de `personalUse`** : l'embeddable `usage` est la seule source ; `ProjectLifecycle` reste une fonction pure de ce booléen que l'entité lui passe dans `advanceTo` (signatures de `ProjectLifecycle` inchangées, tests du lot 2 intacts). Le raccourci usage personnel (`in_progress` vers `completed`, sans phase Vendre, #1210) ne change pas.
15. **Usage personnel choisi à la création** (glossaire « Usage personnel ») : l'entité refuse `intendForPersonalUse()` hors du statut `draft` (`\DomainException` « Personal use is chosen when the project is created »), car le basculer en cours de route changerait la table de transitions d'un projet déjà engagé. Aucun chemin métier actuel ne le bascule après la création : comportement visible inchangé.
16. **API de l'entité** : getters conservés (`getName`, `getNotes`, `isPrivate`, `isPersonalUse`, `getDisplayName`) et délégués ; ajoutés `getIdentity()`, `getUsage()`, `rename(?string)`, `writeNotes(?string)`, `makePrivate()`, `share()`, `intendForPersonalUse()` (règle 15), `changeIdentity(ProjectIdentity)` et `changeUsage(ProjectUsage)` (restauration d'un état connu, aucun appelant dans `src/`). Supprimés : `setName`, `setNotes`, `setPrivate`, `setPersonalUse`.
17. **Appelants** : `IndustryProjectService::createProject` (`rename`, `makePrivate`/`share`, `intendForPersonalUse`) et `UpdateProjectProcessor` (`rename`, `writeNotes`, `makePrivate`/`share`) ; le rognage du nom quitte le processeur pour le VO, la longueur 255 de l'entrée API reste la première garde. Les contrôles d'accès (propriétaire, membre accepté, `JoinProjectProcessor` sur `isPrivate`, découverte `findDiscoverableByOwnerCorporation`) ne changent pas : seules la lecture et l'écriture du booléen passent par l'embeddable.

## Exemples chiffrés

| Entrée | Sortie |
|---|---|
| `unnamed()->renamed('  Ishtar batch ')` | `'Ishtar batch'` |
| `renamed('   ')`, `renamed('')`, `renamed(null)` | `null` |
| `renamed(str_repeat('a', 255))` ; `renamed(str_repeat('a', 256))` | accepté ; `InvalidArgumentException` |
| `renamed(str_repeat('é', 255))` | accepté (caractères, pas octets) |
| `renamed('A')->withNotes("Keep\nfuel")->renamed('B')` | nom `B`, notes `"Keep\nfuel"` conservées |
| `withNotes('')`, `withNotes(null)`, `withNotes('  ')` | `null`, `null`, `'  '` |
| `privateProject()` | privé, hors usage personnel |
| `privateProject()->shared()->forPersonalUse()->madePrivate()` | privé et usage personnel (chaque appel garde l'autre drapeau) |
| `reaching(false, true)` | partagé, usage personnel |
| projet `draft` : `intendForPersonalUse()` | `isPersonalUse()` vrai |
| projet `in_progress` : `intendForPersonalUse()` | `DomainException` ; `isPersonalUse()` reste faux |
| projet usage personnel `in_progress` : `advanceTo(Completed, $t)` ; sans usage personnel | `completed` à `$t` ; `DomainException` (règle 14) |
| `findDiscoverableByOwnerCorporation` avec un projet partagé et un privé | seul le partagé est rendu |

## Cas limites

- Un projet existant dont `name`/`notes` sont `NULL`, ou dont `name` dépasse 255 octets rognés ou contient des blancs, s'hydrate sans exception (l'hydratation ne passe pas par les gardes) ; vérifié par un test d'intégration persister, vider l'identity map, relire. Idem `private`/`personal_use` (colonnes `NOT NULL` avec défaut).
- `getDisplayName()` reste sur l'entité (il lit les lignes de produits) et lit `identity` ; un nom blanc ancien en base donne toujours le nom dérivé des produits.
- `refresh()` réécrit les embeddables : ne jamais garder un VO à travers un `refresh()`.
- Les critères Doctrine `findOneBy(['name' => …])` ne résolvent plus `name` à plat : migrés vers `identity.name` (vu au lot 2 avec `lifecycle.status`, seule l'Integration les trouve).

## Tests existants modifiés

Les ~94 appels `setName` sur un `IndustryProject`, 15 `setPrivate`, 11 `setPersonalUse` passent à `rename`, `makePrivate`/`share`, `changeUsage(ProjectUsage::reaching(…))` (fixtures d'un projet engagé) ou `intendForPersonalUse()` (projet `draft`), par script puis PHPStan niveau 2 sur `tests/` pour les restes. Aucune assertion n'est affaiblie ni retirée.

## Hors périmètre

`mineralPlan`, `template`, `owner`, `shortLinkCode`, `inventionInventor`, `surplusStoredBy`, collections. Aucune suppression de réglage, colonne, route ou écran ; aucun changement de type API ni de front.

## Décisions (nuit, lot 3)

- D10. Deux embeddables plutôt qu'un : identité (texte affiché) et usage (visibilité et mode du projet) n'ont aucun invariant commun.
- D11. `personalUse` vit dans `ProjectUsage`, pas dans `ProjectLifecycle` : déplacer la colonne casserait les signatures et les tests du lot 2, et `reaching()` du cycle de vie remettrait le drapeau à faux.
- D12. Le rognage du nom devient celui du VO : un nom à la création est désormais rogné et un nom blanc devient `null` (l'affichage ignorait déjà les noms blancs via `getDisplayName`). Seul écart visible, volontaire, sans test existant qui l'attende (vérifié par grep).
- D13. Garde « usage personnel au statut `draft` seulement » portée par l'entité, qui connaît le cycle de vie, plutôt que par `ProjectUsage`.

# Lot 4 : associations et collections (dernier lot)

Mode nuit, décisions D14 à D18 tranchées sur la recommandation. Lots 1 à 3 fusionnés (#1993, #2032, #2033). Il reste sur l'entité des associations et des collections : un objet valeur embarqué ne s'y prête pas. Ce lot remplace leurs setters, adders et removers publics par des méthodes d'intention. **Aucune migration** (colonnes et tables inchangées, `doctrine:schema:validate` sans écart).

## Règles

18. **Association fixée à la création** : `new IndustryProject(User $owner, ?IndustryProjectTemplate $template = null)`. `setOwner` et `setTemplate` disparaissent ; le propriétaire ne change ensuite que par `transferOwnershipTo` (inchangé). Un projet hydraté depuis la base ne passe pas par le constructeur.
19. **Code d'invitation** : le constructeur le génère, une seule fois ; `setShortLinkCode` disparaît. Les tests qui ont besoin d'un code connu l'écrivent par `ReflectionProperty`, comme ils le font déjà pour `id` et `createdAt`.
20. **Plan de minerai** : `chooseMineralPlan(MineralPlan): static` lève `\DomainException` (`The project is completed, the plan of its minerals can no longer be chosen`) quand le projet est terminé. `ChooseMineralPlanProcessor` garde sa garde et son 400 avant la lecture du plan (ordre des messages inchangé), l'entité porte l'invariant.
21. **Inventeur** : `chooseInventionInventor(?Character): static` (`null` = aucun inventeur) remplace `setInventionInventor`. Pas d'invariant ajouté : l'appartenance du personnage reste vérifiée par `ProjectInventionInventorChoice`, qui rappelle la méthode avec l'inventeur précédent quand `buildBom` échoue.
22. **Dernière modification** : `markUpdated(\DateTimeImmutable $at): static` lève `\DomainException` quand `$at` précède la création du projet ; `setUpdatedAt` disparaît.
23. **Participants** : `enrol(IndustryProjectParticipant): static` remplace `addMember`. Idempotent pour la même instance, pose les deux côtés de l'association, et lève `\DomainException` (`The user already takes part in the project`) quand un autre participant du projet a le même utilisateur (contrainte unique `project_id, user_id` de la table). Un participant sans utilisateur (compte supprimé) n'est jamais comparé. `enrolOwner()` passe par `enrol`.
24. **Containers** : `declareContainers(list<string>): static` remplace `setContainerNames` (même réconciliation : rognage, doublons insensibles à la casse, containers gardés par nom) ; `placeContainerAt(string $name, int $locationId): IndustryProjectContainer` remplace `addContainerAt` et lève `\DomainException` (`The project already has a container at this location`) si un container du projet est déjà à ce lieu (glossaire « Container de projet », contrainte unique `project_id, location_id`).
25. **Autres collections** (renommées d'après le glossaire, mêmes comportements : idempotentes, deux côtés posés) : `addItem` devient `addProduct`, `addBomItem` devient `addBomLine`, `removeBomItem` devient `dropBomLine`, `addContribution` devient `receiveContribution`, `addSale` devient `recordSale`. `replaceDeclaredBlueprintCopies` et `markSurplusStored` sont déjà des méthodes d'intention : gardés.
26. **Bilan** : plus aucun setter public de champ métier sur `IndustryProject` ; les getters ne changent pas de nom (`getItems`, `getMembers`, `getBomItems` : hors périmètre, appelés des centaines de fois).

## Exemples chiffrés

| Entrée | Sortie |
|---|---|
| `new IndustryProject($owner)` | `getOwner() === $owner`, `getTemplate()` nul, code de 10 caractères hexadécimaux |
| `new IndustryProject($owner, $template)` | `getTemplate() === $template` |
| deux `new IndustryProject($owner)` | deux codes d'invitation différents |
| projet `in_progress` : `chooseMineralPlan(OreMix)` ; projet `completed` : même appel | `getMineralPlan()` vaut `OreMix` ; `DomainException`, plan inchangé |
| `markUpdated($createdAt)` ; `markUpdated($createdAt->modify('-1 second'))` | accepté ; `DomainException`, `getUpdatedAt()` inchangé |
| `enrol($a)` deux fois ; `enrol($a)` puis `enrol($b)` du même utilisateur | un seul participant ; `DomainException`, `$b` non rattaché |
| `enrol` de deux participants sans utilisateur | acceptés |
| `placeContainerAt('Hangar', 60003760)` puis `placeContainerAt('Autre', 60003760)` | second appel `DomainException` ; lieux différents acceptés |
| `declareContainers(['A', ' a ', 'B'])` | deux containers `A` et `B` |
| `addBomLine($l)` deux fois puis `dropBomLine($l)` | une ligne, puis zéro ; `$l->getProject()` vaut le projet |

## Cas limites

- Les tests qui construisaient `new IndustryProject()` sans propriétaire en reçoivent un (`new User()`) : aucune assertion ne lit un propriétaire absent.
- `refresh()` et l'hydratation ne passent ni par le constructeur ni par les gardes : les données anciennes (deux participants du même utilisateur impossibles par la table, containers sans lieu) se chargent sans exception.
- Les setters des entités enfants (`IndustryProjectParticipant::setProject`, `IndustryProjectBomLine::setProject`…) restent publics : les adders les appellent ; hors périmètre (autres entités).

## Tests existants modifiés

Par script puis PHPStan niveau 2 sur `tests/` : `setOwner` après construction passe au constructeur, `setTemplate`, `setShortLinkCode`, `setUpdatedAt`, `setMineralPlan`, `setInventionInventor`, `setContainerNames`, `addContainerAt`, `addMember`, `addItem`, `addBomItem`, `removeBomItem`, `addContribution`, `addSale` passent aux méthodes d'intention. Aucune assertion n'est affaiblie ni retirée ; un test qui ajoutait deux participants du même utilisateur ou deux containers au même lieu est un test sur une donnée que la table refuse : il est corrigé et journalisé.

## Hors périmètre

Les getters, les setters des entités enfants, `IndustryProjectTemplate`, tout champ déjà extrait aux lots 1 à 3. Aucune suppression de réglage, colonne, route ou écran ; aucun changement d'API HTTP ni de front.

## Décisions (nuit, lot 4)

- D14. Owner et template au constructeur plutôt qu'une fabrique : un seul point de création en production (`IndustryProjectService::createProject`), et un projet sans propriétaire n'a pas de sens (colonne `NOT NULL`).
- D15. `chooseInventionInventor` est un renommage sans invariant : la seule règle (personnage du joueur qui agit) vit dans `ProjectInventionInventorChoice`, qui connaît l'acteur, pas l'entité. Question laissée à Sylvain : l'entité devrait-elle exiger un personnage du propriétaire ? Le setter est gardé sous un nom d'intention.
- D16. `enrol` et `placeContainerAt` reprennent les contraintes uniques de la base : une `DomainException` précoce vaut mieux qu'une violation d'unicité au flush.
- D17. `enrolOwner()` reste explicite (pas dans le constructeur) : des centaines de tests construisent un projet sans participant propriétaire et comptent ensuite les participants, l'y mettre d'office changerait leurs effectifs.
- D18. Les adders sans invariant propre (`addProduct`, `addBomLine`, `receiveContribution`, `recordSale`) sont renommés d'après le glossaire sans garde ajoutée : la cohérence des deux côtés y est déjà posée, et les règles de statut vivent dans les processors qui les appellent.
