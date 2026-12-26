# #1786 : emplacement d'entrée d'un job, raisons explicites et périmètre

Périmètre : `ProjectJobLocationResolver::locationsOf` (docs/modules/industry.md, lignes « ProjectJobLocationResolver »), `CachedAssetRepository`, libellés `groupIndustry.jobLocations.reasons` (FR + EN). Part of #1786 : la cause de prod n'est pas prouvée (requêtes Q0-Q7 de `.claude/tasks/1786-triage.md` à lancer par Sylvain).

Anonymat : aucun nom de joueur, personnage, corporation ou système réel dans le code, les tests, la PR.

## Ordre de résolution d'un lieu (inchangé sauf les étapes marquées)

1. Asset corporation visible du propriétaire (`scope->visibleAssetsByItemId`), puis **asset personnel du personnage du job seulement (R3)** : `containerSide`.
2. Container ou bureau de la corporation du pilote, lu par `findCorporationByItemIds` (R1, #1722).
3. Station ou structure connue (`resolveFacilityName`).
4. **Hangar personnel nommé par les assets du pilote (R4).**
5. Sinon inconnu : `location_missing`, `assets_not_synced` ou `location_unresolved` (inchangés).

## Règles

R1. Un asset de la corporation du pilote trouvé à l'étape 2, hors scope du propriétaire, et dont le drapeau n'est pas `OfficeFolder`, n'est plus jeté en silence. Il n'est jamais nommé (`name`, `divisionName`, `kind` restent `null`), le statut reste `unknown`, `locationId` est conservé, la raison est :
- la raison du scope (`scope->unknownReason`) quand `!scope->isKnown()` (pas de directeur, assets corpo non synchronisés, etc.) : le propriétaire ne peut pas lire, ce n'est pas une division masquée ;
- sinon `corporation_division_hidden` si la corporation du pilote est celle du propriétaire (`$project->getOwner()->getCorporationId()`) : container d'une division que le propriétaire ne voit pas ;
- sinon `other_corporation_container` : container d'une autre corporation que celle du propriétaire.
Le bureau (`OfficeFolder`) garde le comportement #1722 : hangar nommé par la station, repli `getLocationName()`, statut `outside`.

R2. Aucun élargissement de visibilité : `shareBlueprintsOfHiddenDivisions` n'est pas lu, aucun nom de container d'une division masquée n'est renvoyé, `VisibleCorporationAssetsFinder` et `CorpAssetVisibility` ne changent pas.

R3. L'étape 1 (partie personnelle) ne lit que les assets personnels du personnage du job. Nouvelle méthode `CachedAssetRepository::findPersonalOfCharactersByItemIds(list<Character> $characters, list<int> $itemIds): array<string, array<int, CachedAsset>>`, indexée par identifiant du personnage (`getId()->toRfc4122()`) puis par `item_id`, filtre `isCorporationAsset = false` et `character IN (:characters)`, vide si `$characters` ou `$itemIds` est vide. Un seul appel par `locationsOf`, pour les personnages distincts des jobs. `findPersonalByItemIds` reste inchangée pour ses autres appelants et n'est plus appelée par le résolveur. Un asset personnel d'un autre personnage pour le même `item_id` n'est jamais nommé : le lieu retombe sur la suite de l'ordre.

R4. Hangar personnel : nouvelle méthode `CachedAssetRepository::findPersonalLocationNamesOfCharacters(list<Character> $characters, list<int> $locationIds): array<string, array<int, string>>`, indexée par identifiant du personnage puis par `location_id`, valeur = `location_name` non nul d'un asset personnel de ce personnage dont `location_id` est dans la liste (une seule requête, `locationName IS NOT NULL`, pas de ligne par asset). À l'étape 4, si le pilote porte un nom pour ce lieu, la sortie est `kind = hangar`, `name = location_name`, `divisionName = null`, `status = outside`, `unknownReason = null`, à l'identique du repli des bureaux. Le nom d'un autre personnage n'est jamais utilisé. Sans nom : étape 5.

R5. Libellés (`groupIndustry.jobLocations.reasons.*`, FR + EN) :
- `corporation_division_hidden` : EN « The container is in a corporation division you cannot see » / FR « Le container est dans une division de la corporation que vous ne voyez pas ».
- `other_corporation_container` : EN « The container belongs to another corporation than the project owner's » / FR « Le container appartient à une autre corporation que celle du propriétaire du projet ».

## Exemples (pilote de la corporation C, propriétaire de la corporation C sauf mention)

| Cas | Lieu du job | Résultat |
|---|---|---|
| Container `CorpSAG3` de C, hors scope visible | son `item_id` | `[id, null, null, null, 'unknown', 'corporation_division_hidden']` |
| Même cas, propriétaire de la corporation D | son `item_id` | `other_corporation_container` |
| Même cas, scope inconnu (`no_director`) | son `item_id` | `no_director` |
| Bureau `OfficeFolder` de C | son `item_id` | inchangé (#1722) |
| Bureau d'une autre corporation que celle du pilote | son `item_id` | inchangé : `location_unresolved` (non lu par `findCorporationByItemIds`) |
| Container visible du propriétaire | son `item_id` | inchangé (étape 1) |
| Container personnel du pilote | son `item_id` | nommé, `outside` (inchangé) |
| Container personnel d'un autre personnage, même `item_id` | son `item_id` | jamais nommé : `location_unresolved` |
| Structure absente de `resolveFacilityName`, asset personnel du pilote avec `location_name` | l'id de la structure | `[id, 'hangar', location_name, null, 'outside', null]` |
| Même structure, asset personnel d'un autre personnage seulement | l'id | `location_unresolved` |

## Cas limites

- Plusieurs jobs, plusieurs pilotes : un appel de dépôt par méthode (`findPersonalOfCharactersByItemIds`, `findPersonalLocationNamesOfCharacters`), l'appel `findCorporationByItemIds` reste un par corporation de pilote (test `testOfficesOfBothSidesOfAJobAreReadWithASingleRepositoryCall`).
- Un lieu `null` reste `location_missing`.
- `unresolvedReason` inchangé (`assets_not_synced` si ni assets personnels ni assets corpo du pilote).
- Pas de `?? ''` ni de valeur par défaut sur un nom : un `location_name` absent ne nomme rien.

## Hors périmètre / décisions

- Nommer le container d'une division masquée quand `shareBlueprintsOfHiddenDivisions` est vrai : décidé le 2026-12-27 (#1816), côté blueprint seulement, corporation du propriétaire seulement ; R2 ne vaut plus que réglage à faux, sans ligne de réglage, pour la sortie et pour `other_corporation_container`.
- H4 (le bloc nomme le container du blueprint, jamais celui des matériaux) : non traité, aucune donnée de matériaux sur `CachedIndustryJob`.
- Lire les containers de la corporation d'un pilote d'une autre corporation que le propriétaire : non fait (visibilité).
- Front : aucun composant à changer, la clé est lue par `t(`groupIndustry.jobLocations.reasons.${reason}`)`.
