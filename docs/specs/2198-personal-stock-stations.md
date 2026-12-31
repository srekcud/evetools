# Spec #2198 : stations qui comptent comme stock perso

Mode nuit : questions tranchées sur les recommandations du triage de l'issue (décision de Sylvain du 2026-12-31), notées dans « Décisions ».

## Contexte

`PersonalStockReader::of()` fusionne tous les assets personnels de tous les personnages (vaisseaux compris, hors Asset Safety) avec le contenu des containers de stock perso. Aucun filtre de lieu : un gros tas en espace sécurisé lointain gagne sur un tas proche dans les tronçons de convoyage (`HaulLegsBuilder::suppliesOf`). Le BOM, le coût et « à apporter » ne lisent pas ce stock : seul le stock perso change.

## Règles

1. Un réglage par utilisateur liste les **stations de stock perso** (ids de lieu, entiers positifs, 100 au plus, sans doublon).
2. Liste vide (défaut) : tous les lieux comptent, comportement actuel inchangé.
3. Liste non vide : `PersonalStockReader::of()` ne garde, parmi les assets personnels, que ceux dont le lieu racine (`locationId` rendu par `CachedAssetRepository::getQuantitiesByUserWithLocations()`) est dans la liste. Les totaux par type sont recalculés sur les lieux gardés.
4. Les containers de stock perso déclarés comptent toujours, quelle que soit leur station, y compris hors liste : leur contenu s'ajoute après le filtre.
5. Le filtre vit uniquement dans `PersonalStockReader::of()` : tronçons de convoyage, proposeur de stock intermédiaire, Pivot Advisor, Slot Tracker, stockpile et lecture planétaire de `of()` lisent la même définition. `containersOf()`, `containerContentsOf()` et `assetsReadStateOf()` ne changent pas (l'état de lecture dépend des personnages, pas des lieux).
6. Un lieu de la liste sans asset aujourd'hui ne provoque aucune erreur : il ne contribue rien.
7. Les assets en Asset Safety restent exclus, liste ou non.

## Exemples chiffrés (tests rouges)

Un utilisateur a 100 Tritanium en lieu A (Jita), 40 en lieu B (autre station), 10 dans un container déclaré en lieu C.

| Liste | Quantité Tritanium rendue | Lieux de `locationsByTypeId` |
|---|---|---|
| vide | 150 | A 100, B 40, C 10 |
| [A] | 110 | A 100, C 10 |
| [B] | 50 | B 40, C 10 |
| [D] (aucun asset) | 10 | C 10 |

Une valeur de la liste qui est l'id d'un lieu où seul un vaisseau (contenant le type en soute) est amarré compte comme ce lieu (le lieu racine du vaisseau).

## API

Ressource API Platform `IndustryPersonalStockStations`, sans identifiant, sous `GET|PATCH /industry/settings/personal-stock-stations` (`ROLE_USER`, `merge-patch+json`), jamais ajoutée à `/industry/settings` (qui est lue souvent et ne doit pas payer la requête de lieux).

- `GET` : `locationIds: list<int>` (ceux enregistrés) et `choices: list<{locationId, locationName, systemName}>` : les lieux racines des assets personnels de l'utilisateur hors Asset Safety (requête `CachedAssetRepository::getPersonalLocationsOfUser(User)`, `DISTINCT`, tri par nom), plus, pour chaque id enregistré absent de ces lieux, une entrée `locationName` à `null` (le front écrit « lieu inconnu »), jamais un nom inventé.
- `PATCH` : `locationIds` (liste complète, remplace l'ancienne ; `[]` vide le réglage). Validation : entiers positifs, 100 au plus, doublons rejetés (422). Une valeur absente des assets de l'utilisateur est acceptée (lieu où le joueur n'a plus rien, ou assets pas encore synchronisés). Réponse : la même forme que le `GET`.
- Stockage : colonne JSON `personal_stock_location_ids` (défaut `[]`, non nulle) de `industry_user_settings`, accesseurs `getPersonalStockLocationIds()` / `setPersonalStockLocationIds(list<int>)` ; `PersonalStockReader` lit `IndustryUserSettingsRepository`. Ligne absente : liste vide.
- Migration : une colonne, `down` la retire.

## Accès et fraîcheur

- L'utilisateur ne lit et n'écrit que son propre réglage (`AuthenticatedUser`), aucun identifiant d'un autre périmètre n'est reçu : les ids de lieu sont des filtres sur ses propres assets, pas des clés d'accès ; une valeur étrangère ne fait lire aucune donnée d'autrui.
- Les `choices` viennent de `cached_assets` personnels (jointure `characters.user_id`) : fraîcheur des dernières synchronisations d'assets, comme le stock perso.
- Pas d'action asynchrone : pas de topic Mercure. Pas d'appel ESI, pas de nouveau scope.

## Interface

`FactoryPersonalStock.vue` (vue Usine, déjà l'écran des containers de stock perso) reçoit un bloc « Stations qui comptent comme stock perso » sous le tableau des containers : cases à cocher sur `choices` (nom, système), tri par nom, `locationIds` cochés au premier plan, ajout/retrait envoyés par `PATCH`, texte d'aide « Aucune station cochée : tous les lieux comptent ». Un id enregistré sans nom se lit « Lieu inconnu » avec l'id. Erreur de `PATCH` : message `role="alert"` et case remise dans son état. Tests front : au plus 6 (rendu des choix, cocher envoie la liste complète, décocher le dernier envoie `[]`, lieu inconnu, erreur). Style HUD existant, mêmes classes que le reste de la section ; clés i18n FR et EN laissées à l'implémentation.

## Cas limites

- Tous les assets sont hors liste et aucun container : quantités à 0 (type absent), `assetsReadState` inchangé.
- Un container déclaré en lieu A, liste [B] : son contenu compte, les assets de A hors container ne comptent pas.
- Containers inconnus (station non résolue, assets corporation périmés) : comportement actuel (statut inconnu, raison), le filtre n'y change rien.
- Types identiques dans un container déclaré et un hangar d'un lieu gardé : somme, comme aujourd'hui.

## Tests existants contredits ou modifiés

Aucun attendu : la liste vide garde le comportement actuel. Les tests de `PersonalStockReader` existants restent verts tels quels (garde) ; les constructeurs de `PersonalStockReader` dans les tests unitaires reçoivent le dépôt de réglages en plus (changement de câblage, pas d'assertion).

## Hors périmètre

- Filtre par distance, par sécurité du système ou par jump.
- Les projets : pas de limite d'assets par projet (la piste « limiter les assets des projets » de l'issue n'est pas retenue).
- Les containers de projet et le stock corpo (inchangés).
- Le nom périmé « Station inconnue (…) » de l'issue (corrigé par la prochaine synchro, #1830).
- Renommer ou retirer un réglage existant.

## Glossaire

Mise à jour de **Stock perso** (règle des stations), ajout de **Stations de stock perso** (Personal stock stations) : lieux de l'utilisateur dont les hangars comptent comme stock perso ; liste vide = tous ; les containers déclarés comptent toujours.

## Décisions

- Filtre dans `PersonalStockReader`, pas dans chaque appelant (triage).
- Liste vide = tout compter (triage).
- Containers déclarés toujours comptés (triage).
- Réglage placé sur la vue Usine à côté des containers déclarés, pas dans `IndustrySettings.vue` : c'est là que vivent les containers de stock perso dans l'app (écart avec « réglages Industrie » de l'issue, noté pour Sylvain).
- Ressource dédiée plutôt qu'un champ de `/industry/settings` : la requête des lieux ne doit pas s'exécuter à chaque lecture des réglages.
- Plafond 100 stations : choix du thread, valeur de constante.
