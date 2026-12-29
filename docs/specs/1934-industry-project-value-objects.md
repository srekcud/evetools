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
