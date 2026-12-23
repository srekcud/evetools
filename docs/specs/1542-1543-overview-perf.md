# Spec 1542-1543 : l'aperçu des projets calcule chaque lecture une seule fois

Issues : #1543 (N+1 par ligne de BOM dans les lieux d'action et l'accès aux structures), #1542 (assets corpo, plan et réservations rechargés par projet et par participant). Circuit `circuit:m`, une PR, #1543 d'abord. Niveau de technicité attendu : 3 (code Industry).

## Constat (lu dans le code, mesuré avant/après dans la PR)

`GET /industry/projects/overview` et `PlacedActionsProvider` (`UserActionReader::ofUser()` / `ofProject()`) appellent les sources d'actions une fois par projet × participant :
- `ActionPlaceResolver::ofStep()` relit `findByUser($owner)` pour chaque ligne job ; `ofMarket(Jita)` relit la station Jita pour chaque ligne achetée ; les noms de système sont relus à chaque appel.
- `LaunchJobActions` → `MemberStructureAccess::of()` → `CharacterStructureAccessReader::statusOf()` : 2 requêtes par personnage et par ligne job placée en structure.
- `ProjectContainerFulfillment::of()` (donc `containerStockOf()`, `findVisibleAssets()`, `StartedJobConsumptionReader::of()`, `planOf()`) est recalculé pour chaque participant alors qu'il ne dépend que du projet ; le flux (`ProjectStationQuantities::of()` → `ProjectContainerReadings`, `ProjectJobMaterialNeedsLoader::load()`) relit les mêmes assets et le même plan.
- `IndustryProjectLineReservationRepository::findByProject()` est appelé par `SourceMaterialActions` et `LaunchJobActions`, pour chaque participant.

## Règles

1. **Mémoire de lecture** : un service `App\Service\Memory\ReadScopeMemory` (`ResetInterface`, comme les mémoires de #1537) offre `within(\Closure): mixed` (ouvre une portée, imbriquable, vide la mémoire à la sortie de la portée la plus externe, y compris sur exception) et `remember(string $namespace, string|int $key, \Closure $compute): mixed`.
   - Hors portée, `remember()` calcule à chaque appel et ne retient rien (les processeurs qui modifient puis relisent ne voient jamais une valeur périmée).
   - Dans la portée, un résultat `null` est retenu (état « inconnu »), une exception n'est jamais retenue (le calcul suivant relance).
   - `reset()` vide la mémoire et remet la profondeur à zéro.
2. **Portée ouverte par** `ProjectOverviewCollectionProvider::provide()` (toute la méthode) et par les trois méthodes publiques de `UserActionReader` (`ofUser`, `ofProject`, `countsOfProject`). Aucune autre classe n'ouvre de portée.
3. **Mémorisés dans la portée** (clé entre parenthèses, aucun changement de résultat) :
   - `VisibleCorporationAssetsFinder::findVisibleAssets()` (corporation, division, identifiant du demandeur ; le demandeur `null` a sa propre clé) : une lecture par corporation et par demandeur.
   - `ProjectJobMaterialNeedsLoader::load()` : le plan `planOf()` est lu une fois par projet (identifiant du projet), y compris son échec (`RuntimeException` retenue comme `null`, donc besoins `null` comme aujourd'hui) ; le mapping `JobMaterialNeedsMapper::map()` reste calculé à chaque appel à partir des lignes données.
   - `ProjectContainerFulfillment::of()` (identifiant du projet) : `ofWithJobMaterialNeeds()` n'est pas mémorisé.
   - Réservations d'un projet : nouveau `App\Service\Industry\Project\Action\ProjectLineReservations::of(IndustryProject): array` (clé : identifiant du projet), utilisé par `LaunchJobActions` et `SourceMaterialActions` à la place du dépôt ; `ReservationsSeenByMember::of()` reste calculé par participant.
   - `ActionPlaceResolver` : configurations de structures de l'owner (une lecture par owner, indexées par identifiant), station et système de Jita (une fois), noms de système par identifiant (un `null` est retenu). `ofStep()` et `ofMarket()` renvoient les mêmes `ActionPlace` qu'aujourd'hui.
4. **Accès aux structures** (#1543 point 3) : `MemberStructureAccess::of(User, int)` charge, une fois par utilisateur dans la portée, toutes les lignes `CharacterStructureAccess` de ses personnages (une requête, nouvelle méthode `CharacterStructureAccessRepository::findByCharacters()`) et la fin de job la plus récente par personnage et par structure (une requête groupée, nouvelle méthode de `CachedIndustryJobRepository`). Le statut se calcule ensuite en mémoire avec les règles de `CharacterStructureAccessReader::statusOf()` (aucune ligne : `Unknown` sans job, `Granted` avec un job ; ligne `Granted` : `Granted` ; sinon `Granted` si le dernier job est postérieur ou égal à `checkedAt`, `Denied` sinon), puis `Granted` si un personnage est `Granted`, `Denied` si tous sont `Denied`, sinon `Unknown`. Un identifiant qui n'est pas une structure (`StructureIds::isStructure`) reste `Granted` sans requête. La règle de statut vit à un seul endroit, partagée avec `CharacterStructureAccessReader` (qui reste, pour un personnage seul).
5. **Compte de lectures** : pour N projets de même owner et M participants acceptés, le nombre d'appels réels à `findByCorporationAndDivisions()` (assets), à `planOf()`, à `findByProject()` (réservations) et à `findByUser()` des configurations de structures ne dépend plus de M ; assets : 1 par couple (corporation, demandeur), plan : au plus 1 par projet, réservations : 1 par projet ; accès aux structures : 2 requêtes par utilisateur quel que soit le nombre de lignes et de personnages.
6. **Résultat identique** : mêmes `flow`, `flowUnknown`, `flowReason`, `awaited` par projet dans l'aperçu ; mêmes `PlacedAction` (code, ligne, quantité restante, lieu, accès, réservations des autres) dans `LaunchJobActions`, `SourceMaterialActions` et `UserActionReader::ofUser()`. Aucun endpoint ni champ de réponse retiré.
7. Données ESI ou stock manquants : même état « inconnu » qu'aujourd'hui (raison de `ProjectContainerStock`, `StartedJobConsumption::isUnknown()`, lieu `unknown`), jamais de valeur par défaut. Pas de `?? 0`, pas de catch silencieux.

## Exemples chiffrés (tests de compte)

| Jeu | Avant (appels) | Après |
|---|---|---|
| 3 projets, owner commun, 2 participants chacun | assets 3 (flux) + 6 (actions) ; plan 3 + jusqu'à 6 | assets 1 ; plan 3 |
| mêmes 3 projets, 5 participants | assets 3 + 15 | assets 1 (identique à 2 participants) |
| 1 projet, 12 lignes job en structure, 1 participant de 3 personnages | 72 requêtes d'accès (12 × 3 × 2) | 2 |
| 1 projet, 10 lignes achetées Jita, 4 participants | station Jita lue 40 fois | 1 |

## Cas limites

- Deux owners de corporations différentes dans un même aperçu : une lecture d'assets par corporation et par demandeur, jamais partagée entre deux demandeurs.
- Un projet `Draft` ou `Completed` ne déclenche aucune lecture d'assets ni de plan (comportement actuel inchangé).
- Utilisateur sans personnage : `MemberStructureAccess::of()` renvoie `Unknown` comme aujourd'hui, sans requête.
- Une exception levée dans une portée ne laisse aucune valeur en mémoire pour la lecture suivante.
- Deux requêtes successives dans le même worker : la seconde repart d'une mémoire vide (`reset()`, et sortie de portée).

## Hors périmètre

Cache Redis du résultat ; changement des règles d'accès, de flux ou d'action ; `ProjectContainerService::verifyContainer()` et tous les processeurs (aucune portée ouverte, donc aucun changement) ; mesure en production (ligne « Actions Sylvain »).

## Décisions

- Mémoire à portée explicite plutôt que mémoire permanente par requête : `findVisibleAssets()`, `planOf()` et le stock de conteneurs sont aussi appelés par des processeurs qui modifient le projet puis relisent ; une mémoire permanente y rendrait des plans périmés.
- Mémoire ciblée sur les lectures coûteuses (assets, plan, stock de conteneurs, réservations, lieux, accès) plutôt qu'un contexte passé en paramètre à toutes les sources : pas de changement de l'interface `ProjectActionSource`.
