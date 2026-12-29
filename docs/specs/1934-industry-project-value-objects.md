# #1934 — Value objects dans IndustryProject à la place des setters

Mode nuit : spec validée en autonomie, questions tranchées sur la recommandation (section Décisions).

## Contexte

`IndustryProject` a 98 méthodes publiques dont une majorité d'accesseurs. Des champs liés (vente, réglages de production, calcul du plan) sont des colonnes plates modifiées de l'extérieur par `UpdateProjectProcessor`, `IndustryProjectService::createProject`, `CreateProjectTemplateProcessor`, `ProjectWorkStationChoices`, `ComputeProjectPlanHandler`. Les invariants vivent dans ces appelants (ex. `ProjectFees` côté entrée API) et le retour arrière après un échec de `buildBom` se fait en rappelant deux setters avec les valeurs précédentes.

## Périmètre du lot (trois concepts)

Chaque concept devient un embeddable Doctrine **immuable**, avec `columnPrefix: false` : les noms de colonnes, types et défauts restent ceux d'aujourd'hui. **Aucune migration**, aucune donnée touchée ; `doctrine:schema:validate` et `doctrine:migrations:diff` restent sans écart.

| Concept (glossaire) | Colonnes reprises |
|---|---|
| **Réglages de vente** (`ProjectSaleSettings`) | `sellStructureId`, `sellStructureName`, `brokerFeePercent`, `salesTaxPercent` |
| **Réglages de production** (`ProjectProductionSettings`) | `workStations`, `acceptsOutsideFavoriteSystem`, `minimumOutsideSaving`, `excludesInvention`, `producerCharacterIds`, `blacklistGroupIds`, `blacklistTypeIds`, `lineRentalRatesOverride` |
| **Calcul du plan** (`ProjectPlanComputation`) | `planStatus`, `planError`, `pendingPlan` |

`inventionInventor` reste sur l'entité (association, un embeddable ne porte pas d'association). Les colonnes DQL et les requêtes qui nomment ces champs sont migrées vers le chemin embarqué (`p.saleSettings.brokerFeePercent`).

## Règles

1. **Immuabilité** : un embeddable n'a aucun setter. Chaque changement renvoie une nouvelle instance (`with…`/`…At`/`…Nowhere`) et l'entité remplace la propriété. Le retour arrière d'un échec devient « garder l'instance précédente et la remettre ».
2. **Réglages de vente**
   - R2a. Courtage et taxe de vente : chacun `null` (hérite du profil du vendeur) ou dans `[0, 100]`. Hors bornes : `InvalidArgumentException`.
   - R2b. Courtage et taxe de vente tous deux renseignés : somme au plus `100` (règle de `ProjectFees`, reprise dans le VO ; `ProjectFees::MAXIMUM_PERCENT` reste la constante de référence, l'entrée API garde son message de validation).
   - R2c. La structure de vente est un couple : `id` et `name` renseignés ensemble, ou tous deux `null` (`sellingNowhere()`). Un `name` sans `id`, ou l'inverse, est refusé.
3. **Réglages de production**
   - R3a. `minimumOutsideSaving` : fini et `>= 0`, sinon `InvalidArgumentException`. Défaut `IndustryProject::DEFAULT_MINIMUM_OUTSIDE_SAVING` (constante inchangée).
   - R3b. `blacklistGroupIds` et `blacklistTypeIds` : entiers `> 0`, sans doublon, ordre d'entrée conservé, réindexés (`array_values`). Un id `<= 0` est refusé.
   - R3c. `workStations` : un tableau vide est stocké `null` et relu `[]` (comportement actuel de `setWorkStations`).
   - R3d. `producerCharacterIds` : `null` (tous les personnages du propriétaire) ou liste d'entiers `> 0` sans doublon ; une liste vide est refusée (aucun producteur rendrait le plan impossible), le `null` seul veut dire « tous ».
   - R3e. `lineRentalRatesOverride` : `null` ou carte `string => int >= 0`.
4. **Calcul du plan** : machine à trois états `Ready` (défaut) → `Computing` → `Ready` ou `Failed`. `requestPlanComputation` fusionne `workStations`/`markets` sur le calcul en attente (`array_replace`) et garde `blacklistTypeIds` précédent si `null` ; `markReady` vide l'erreur et l'attente ; `failPlanComputation` garde l'erreur et vide l'attente ; `isAwaitingPlanComputation($requestId)` n'est vrai que si l'état est `Computing` avec cet identifiant. Comportement identique à l'actuel, déplacé dans le VO.
5. **API de l'entité** : les getters publics existants (`getBrokerFeePercent`, `getWorkStations`, `getPlanStatus`…) restent, ils délèguent à l'embeddable : sérialiseurs, DQL de lecture et templates ne changent pas. Les setters des champs repris sont supprimés et remplacés par des méthodes d'intention : `changeSaleSettings(ProjectSaleSettings)`, `changeProductionSettings(ProjectProductionSettings)`, `getSaleSettings()`, `getProductionSettings()` ; les méthodes `requestPlanComputation`, `markPlanReady`, `failPlanComputation` gardent leur signature.
6. **Valeurs par défaut** : un projet neuf a `ProjectSaleSettings::unset()` (tout `null`) et `ProjectProductionSettings::defaults()` (voir Exemples). Un projet hydraté depuis une ligne existante donne les mêmes valeurs qu'avant.

## Exemples chiffrés

| Entrée | Sortie |
|---|---|
| `ProjectSaleSettings::unset()` | courtage `null`, taxe `null`, structure `null`/`null` |
| `->withBrokerFee(3.0)->withSalesTax(4.5)` | `3.0` / `4.5` |
| `->withBrokerFee(100.1)` | `InvalidArgumentException` |
| `->withBrokerFee(60.0)->withSalesTax(40.1)` | `InvalidArgumentException` (somme 100,1) |
| `->withBrokerFee(60.0)->withSalesTax(40.0)` | accepté (somme 100) |
| `->sellingAt(60003760, 'Jita IV')` puis `->sellingNowhere()` | id/name `null` après le second appel |
| `->sellingAt(0, 'x')` ou `->sellingAt(60003760, '')` | `InvalidArgumentException` |
| `defaults()->withBlacklistTypeIds([34, 34, 35])` | `[34, 35]` |
| `defaults()->withBlacklistGroupIds([5, -1])` | `InvalidArgumentException` |
| `defaults()->withMinimumOutsideSaving(-0.01)` / `NAN` | `InvalidArgumentException` |
| `defaults()->withWorkStations([])` | `getWorkStations() === []`, colonne stockée `null` |
| `defaults()->withProducerCharacterIds([])` | `InvalidArgumentException` ; `null` accepté |
| Plan : `requestPlanComputation('a', ['mfg' => 'S1'], [34], [])` puis `('b', ['react' => 'S2'], null, [])` | état `Computing`, attente `b`, stations `['mfg' => 'S1', 'react' => 'S2']`, `blacklistTypeIds` `[34]` |
| Plan : `failPlanComputation('boom')` | `Failed`, erreur `boom`, plus d'attente |

## Cas limites

- Un projet existant en base dont tous les champs de vente sont `NULL` doit s'hydrater en `ProjectSaleSettings` non nul (vérifié par un test d'intégration : persister, vider l'identity map, relire).
- Un projet existant avec `blacklist_type_ids` en doublon (donnée ancienne) s'hydrate sans exception : l'hydratation ne passe pas par les gardes (les gardes s'appliquent aux `with…`).
- Le retour arrière de `changeTheStructurePolicy` et `changeTheBlacklists` (échec de `buildBom`) remet l'instance précédente ; aucune valeur intermédiaire n'est visible après l'exception.
- La copie projet → modèle (`CreateProjectTemplateProcessor`) lit les getters, comportement inchangé.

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
- D4. R3d (liste vide de producteurs refusée) est une règle nouvelle : à confirmer si un appelant envoie `[]` aujourd'hui (le test d'architecture le vérifie ; sinon la règle est retirée de la spec).

## Termes du glossaire ajoutés

**Réglages de vente**, **Réglages de production**, **Calcul du plan** (définitions dans `docs/glossary.md`).
