# #2210 — Structures de corporation : jours de carburant et alertes par paliers

Mode nuit : spec validée en autonomie. Module : onglet « Structures » du module Minage (recommandation du benchmark `landscape-gaps-2026-12-31.md` §2.1, option b).

## Contexte

Le carburant d'une structure n'est lu que pour la santé des structures d'un plan (`StructureHealthAssessor`, `PlannedStructureHealthReader`), à l'ouverture de l'onglet Chaîne, sans persistance ni alerte. Une structure à sec arrête raffinage, industrie et chunks lunaires (Metenox compris) sans que personne le voie. `CorporationMiningExtractionSyncService` lit déjà `/corporations/{id}/structures/` toutes les 30 minutes avec un titulaire du rôle `Station_Manager` (ou Director) et ne garde que nom et système : on y greffe la persistance. Aucun scope nouveau (`esi-corporations.read_structures.v1`, `esi-characters.read_corporation_roles.v1` sont demandés).

## Règles

1. **Persistance.** Une ligne `CorporationStructure` par structure (`corporationId`, `structureId` unique, nom, `typeId`, `systemId`, `state` ESI brut, `fuelExpiresAt` nullable, `offlineServiceNames`, `syncedAt`). Chaque synchronisation réussie des extractions réécrit les lignes de la corporation depuis la même réponse ESI et supprime celles qui n'y figurent plus.
2. **Lecture illisible.** Si la lecture des structures échoue (ESI, jeton), les lignes existantes restent intactes, `syncedAt` ne bouge pas, l'état de synchro (`CorporationMiningSyncState`) n'est pas modifié par cet échec, l'échec est journalisé (warning). Le nom des raffineries reste connu comme aujourd'hui.
3. **Jours de carburant.** `fuelDays` et l'état de santé viennent de `StructureHealthAssessor` (inchangé) : carburant absent → `unknown`, jamais `ok`. Une ligne dont `fuelExpiresAt` est absent ou illisible n'a ni jours ni alerte.
4. **Paliers.** Palier = plus petit seuil franchi parmi 7 jours, 3 jours, 1 jour, 0 (à sec : `fuelExpiresAt` passé). Constantes dans un enum `StructureFuelStage` (`Week`, `ThreeDays`, `Day`, `Empty`), calcul pur sans horloge ni base : `fuelDays <= 0` → Empty ; `< 1` → Day ; `< 3` → ThreeDays ; `< 7` → Week ; sinon aucun palier. Les paliers supérieurs ne sont jamais rattrapés : on n'envoie que le palier courant.
5. **Envoi unique.** Une alerte `StructureFuelAlert` (`user`, `structureId`, `stage`, `fuelExpiresAt` envoyé, `sentAt`) est unique par (user, structure, palier). Elle n'est pas renvoyée tant que le `fuelExpiresAt` courant est à moins d'une heure de celui enregistré. Un ravitaillement (nouveau `fuelExpiresAt` éloigné de plus d'une heure) réarme le palier : la ligne est alors mise à jour à l'envoi suivant.
6. **Destinataires.** Les utilisateurs dont un personnage est dans la corporation (`User::getPlayerCorporationIds()`), qui voient déjà ces structures sur la page ; la préférence de la catégorie `structure_fuel` désactivée les exclut (comportement du `NotificationDispatcher`). Décision : pas de suivi par structure dans ce lot.
7. **Canaux.** Notification de catégorie `structure_fuel` via `NotificationDispatcher` : in-app (Mercure), Web push si la préférence push est active, et webhook Discord (le dispatcher envoie aussi Discord pour `structure_fuel`, plus seulement `planetary`). Niveaux : Week `info`, ThreeDays `warning`, Day `error`, Empty `critical`. Titre et message en anglais (nom de la structure, système, jours restants arrondis à 0,1, heure EVE de la panne). Route : `/mining/structures`.
8. **Déclenchement.** L'envoi est appelé par la synchro des extractions après une lecture réussie des structures, pour la corporation synchronisée. Aucune nouvelle tâche planifiée, aucun nouveau topic Mercure : la page se rafraîchit sur le topic existant `corporation-mining-extractions` (`stores/sync.ts`).
9. **API.** `GET /mining/corporation-structures` (ressource API Platform, `ROLE_USER`) : pour chaque corporation de `User::getPlayerCorporationIds()`, `corporationId`, `access` (mêmes valeurs que les extractions : `ok`, `never_synced`, `denied`, `reconnect`, `error`), `lastSuccessAt`, et les structures triées par `fuelDays` croissant (`unknown` en dernier) : `structureId`, `name`, `typeId`, `typeName` (SDE), `solarSystemId`, `solarSystemName`, `state`, `health` (`ok`, `low-fuel`, `offline-service`, `unknown`), `fuelDays` (`null` si inconnu), `fuelExpiresAt`, `offlineServiceNames`, `stage` (valeur de l'enum ou `null`). Aucune corporation étrangère n'est jamais lue.
10. **Page.** Onglet « Structures » dans `MiningModuleTabs` (route `mining-structures`, `/mining/structures`) : par corporation, tableau nom / type / système / jours de carburant (barre et valeur) / état / services hors ligne / dernière lecture ; états d'accès comme la page des lunes ; état vide ; noms longs tronqués avec `title`. Direction design HUD EVE, classes et composants partagés existants. Préférences de notification : catégorie `structure_fuel` ajoutée partout où les catégories sont listées (`PreferencesProcessor::VALID_CATEGORIES`, `NotificationCategory`, `NotificationDropdown`, constantes d'icône et de couleur, i18n FR et EN).
11. **Purge.** `CorporationStructure` rejoint `OrphanedCorporationDataPurger::CORPORATION_ENTITIES` ; `StructureFuelAlert` est supprimée en cascade avec l'utilisateur (`onDelete: CASCADE`), comme `MoonChunkAlert`.

## Exemples chiffrés (maintenant = 2027-01-01 12:00 UTC)

| `fuel_expires` | Jours | Palier | Santé | Effet |
|---|---|---|---|---|
| 2027-01-09 12:00 | 8,0 | aucun | ok | rien |
| 2027-01-07 12:00 | 6,0 | Week | ok | 1 notification `info` |
| 2027-01-03 12:00 | 2,0 | ThreeDays | low-fuel | 1 notification `warning` ; tick suivant, même date : aucune |
| 2027-01-01 20:00 | 0,3 | Day | low-fuel | 1 notification `error` (pas de Week ni ThreeDays rattrapés) |
| 2027-01-01 11:00 | 0,0 | Empty | low-fuel | 1 notification `critical` |
| absent | — | aucun | unknown | rien, jamais `ok` |
| 2027-01-03 12:00, déjà alerté ThreeDays, puis 2027-01-12 12:00, puis de nouveau 2027-01-03 12:00 du mois suivant | — | ThreeDays | — | nouvelle notification (réarmement) |

## Cas limites

- Palier exactement sur un seuil : `fuelDays == 3.0` → pas ThreeDays (`<`), donc Week ; `fuelDays == 0.0` → Empty.
- Même `fuelExpiresAt` décalé de moins d'une heure entre deux lectures : pas de renvoi.
- Deux utilisateurs de la même corporation : chacun sa notification et sa ligne d'alerte ; un utilisateur qui a désactivé la catégorie n'en reçoit pas et aucune ligne n'est créée.
- Structure disparue de la réponse ESI : ligne supprimée, alertes conservées (nettoyées avec l'utilisateur).
- Réponse ESI sans `structure_id` entier pour une ligne : ligne ignorée ; `services` absent ou mal formé : liste vide ; `fuel_expires` mal formé : `null` et warning (comportement de `PlannedStructureHealthReader`).
- Corporation sans structure lisible : `access` reflète l'état de synchro, liste vide.
- Un échec de Discord ou de Web push n'empêche ni la notification in-app ni l'enregistrement de l'alerte (comportement du dispatcher).

## Accès et fraîcheur

- Périmètre de lecture : `User::getPlayerCorporationIds()` (corporation des personnages, rafraîchie à la connexion seulement : ex-membre qui n'a pas reconnecté voit encore la liste et reçoit encore les alertes ; défaut préexistant partagé avec `GET /mining/corporation-extractions`, non traité ici).
- Les structures viennent de la dernière synchro réussie (30 min) ; `lastSuccessAt` et `syncedAt` sont affichés, une donnée plus vieille de deux synchros n'est pas masquée.
- Aucun identifiant reçu du client : la ressource ne prend aucun paramètre.

## Tests existants modifiés

- `CorporationMiningExtractionSyncServiceTest` et son harnais : le harnais fournit le recorder et l'envoi d'alertes (doublures), le comportement des extractions ne change pas.
- Tests d'exhaustivité des catégories de notification (préférences, dropdown), test du dispatcher sur Discord (`structure_fuel` part aussi sur Discord, `moon_chunk` jamais), test de l'`OrphanedCorporationDataPurger`.

## Hors périmètre

Suivi par structure, alertes de munitions ou de réactifs Metenox, relais des notifications du jeu (#2211), tableau des timers (#2212), POS et skyhooks, POCO, nouvelle tâche planifiée, remplacement des deux autres appels à `/corporations/{id}/structures/` (Ansiblex, santé d'un plan), seuils configurables par utilisateur, mode démo (`FakeEsi`).

## Décisions (mode nuit)

- Onglet du module Minage plutôt que nouveau module (benchmark, option b).
- Greffe sur la synchro des extractions plutôt que tâche dédiée : même rôle, mêmes scopes, même rythme, aucun topic Mercure ni message nouveau.
- Paliers 7 / 3 / 1 / 0 jours (le bot de référence du benchmark va de 30 à 0 ; les paliers 15 et 30 jours sont un ajout possible, pas d'impact de schéma).
- Destinataires : tous les membres de la corporation, filtrés par la préférence de catégorie ; suivi par structure en suite possible.
- Palier calculé sur la durée exacte (`fuel_expires` moins maintenant, en jours, sans arrondi) ; `fuelDays` de l'API reste arrondi à 0,1 pour l'affichage (`StructureHealthAssessor` inchangé). `StructureFuelStage::fromFuelDays(?float): ?self` reçoit les jours exacts.
- Palier Empty : `fuel_expires` est facultatif en ESI [À CONFIRMER : présent ou non une fois la structure à sec] ; s'il disparaît, la structure passe en `unknown` et Empty n'est jamais envoyé.
- `typeId` et `systemId` nullables (champs ESI absents : inconnu affiché, jamais une valeur par défaut). shortName API `MiningCorporationStructures` (`CorporationStructure` est pris par une ressource Industry). `UserNotificationPreferenceRepository::ALL_CATEGORIES` reçoit `structure_fuel`. L'envoi des alertes part après l'enregistrement de l'état de synchro : un échec d'alerte ne marque pas les extractions en erreur. Discord reste synchrone (accepté pour ce lot). Pas de maquette nouvelle : la page reprend les motifs de la page des lunes.

## Glossaire

Ajoutés : **Structure de corporation** (`CorporationStructure`), **Palier de carburant** (`StructureFuelStage`), **Alerte de carburant** (`StructureFuelAlert`). Modifié : **Webhook Discord** (catégories `planetary` et `structure_fuel`).
