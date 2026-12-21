# Spec — Actualisation des données à l'ouverture de l'app (#1496, #1500)

## Contexte

Un testeur n'a pas vu que ses assets et ses jobs étaient périmés : rien n'est relu à l'ouverture. Décisions de Sylvain (2026-12-21, commentaires de l'issue) : réglage utilisateur `à chaque ouverture / une fois par jour / jamais`, défaut `jamais` ; écran bloquant avec lien discret « Continuer sans attendre » ; une sync en échec n'arrête rien et affiche la date des dernières données lues, jamais « à jour ». Maquette (lecture seule) : `.claude/tasks/goldar-suggestions-mockup-2026-12-21.html`, onglets Paramètres et Ouverture.

Règle de périmètre : une ouverture ne relance jamais pour tout le monde un travail qui n'est pas celui de l'utilisateur.

## Portée des syncs (lue dans les handlers)

| Ligne (topic Mercure existant) | Message existant | Portée | À l'ouverture |
|---|---|---|---|
| `character-assets` | `SyncCharacterAssets` (par personnage) | personnage | un message par personnage de l'utilisateur avec `AssetsSyncService::canSync` |
| `industry-jobs` | `SyncUserIndustryJobs` | personnage + part corpo (jobs corpo lus par `corporationJobs()`) | un message ; la part corpo n'est lue que si sa dernière lecture ESI a plus de 30 min |
| `blueprints` | `SyncUserBlueprints` | personnage + part corpo (`syncCorporation`) | un message ; seules les corporations dues (dernier `OwnedBlueprint.syncedAt` de la corporation absent ou de plus de 1 h) sont relues |
| `planetary` | `SyncCharacterPlanetaryColonies` (par personnage) | personnage | un message par personnage ayant `esi-planets.manage_planets.v1`. Jamais `TriggerPlanetarySync` (global, utilisé par `/planetary/sync`) |
| `corporation-assets` | `SyncCorporationAssets` | corporation | via `CorporationAssetsRefreshGate` (`nextRefreshAt`, `claim`, `release`) comme `RefreshCorporationAssetsProcessor` ; corporation du personnage principal |
| `wallet-transactions` | `SyncCharacterWalletTransactions` (par personnage) | personnage | un message par personnage ayant le scope wallet et dont la lecture est due (`WalletReadingDueness`) |
| `mining` | `SyncUserMiningData` | personnage (le ledger personnel ; les extractions corpo sont une autre sync, hors liste) | un message |

Globales (marché, prix ajustés, cost indices, contrats publics, volumes régionaux, `Trigger*Sync`) : jamais dispatchées par une ouverture.

## Règles backend (PR 1 : réglage + API)

- **R1.** `User` porte `startupRefreshPolicy` (enum `StartupRefreshPolicy` : `never`, `daily`, `always` ; défaut `never`) et `startupRefreshLastRunAt` (nullable). Migration avec défaut `never`. Ligne dans « Actions Sylvain » : migration à lancer au déploiement.
- **R2.** `GET /me/settings` expose `startupRefreshPolicy` et `startupRefreshLastRunAt` ; `PATCH /me/settings` (merge-patch) accepte `startupRefreshPolicy` ; une valeur hors enum répond 422 ; un PATCH sans ce champ ne le change pas.
- **R3.** `POST /me/startup-refresh` (API Platform, `input: EmptyInput`, processor, utilisateur authentifié seulement) décide puis dispatche :
  - `never` : rien n'est dispatché, réponse `applies: false`.
  - `daily` : si `startupRefreshLastRunAt` tombe le même jour UTC qu'aujourd'hui, `applies: false` ; sinon la politique s'applique.
  - `always` : s'applique à chaque appel.
  - Quand elle s'applique : `startupRefreshLastRunAt` = maintenant (avant le dispatch), puis les messages du tableau ci-dessus, uniquement pour les personnages de l'utilisateur appelant.
- **R4.** Réponse : `applies` et `syncs`, une entrée par ligne : `syncType` (le topic ci-dessus), `status` (`started`, `up_to_date`, `unavailable`), `expected` (nombre de messages dispatchés, donc d'événements terminaux attendus), `lastReadAt` (dernière lecture réussie avant cette ouverture, ou null).
  - `up_to_date` : corporation dont la lecture est fraîche, ou aucun personnage dû (wallet) ; `expected` 0.
  - `unavailable` : aucun personnage éligible (token ou scope absent) ou pas de Director pour les assets corpo ; `expected` 0 ; jamais présenté comme « à jour ».
  - `lastReadAt` vient des données déjà stockées par les syncs : `Character.lastSyncAt` (assets), `CorporationAssetsRefreshGate::lastSyncedAt`, `OwnedBlueprint.syncedAt`, `CachedIndustryJob.cachedAt`, `PlanetaryColony.cachedAt`, `CharacterWalletReading` (dernière lecture), `MiningEntry.syncedAt`. Maximum sur les personnages de l'utilisateur ; une source sans donnée donne null, jamais une date par défaut.
- **R5.** Part corpo des blueprints : `SyncUserBlueprints` reçoit la liste des corporations à relire (`null` = toutes, comportement actuel du bouton Actualiser et de la planification, inchangé) ; l'ouverture passe les seules corporations dues et dédoublonnées (claim en cache de 15 min par corporation, deux membres simultanés ne lancent qu'une lecture). Pas de corporation due : les personnages seuls sont relus.
- **R6.** Part corpo des jobs : `SyncUserIndustryJobs` reçoit `includeCorporationJobs` (défaut `true`, comportement actuel inchangé) ; l'ouverture le met à `false` si la dernière lecture ESI des jobs de la corporation a moins de 30 min (horodatage enregistré dans le cache quand `corporationJobs()` lit l'ESI). Part corpo sautée = comme un 403 corpo : le marquage « livré » est sauté, sans erreur affichée.
- **R7.** Corporation assets : si `claim` échoue (lecture en cours), `status` = `up_to_date` ; si le dispatch lève, `release` puis l'erreur remonte.
- **R8.** Chaque sync dispatchée publie ses événements sur son topic existant, déjà dans `MercurePublisherService::getTopicsForUser()` (les sept y sont). Aucun nouveau topic, aucune nouvelle sync.

## Règles frontend (PR 2 : écran)

- **F1.** Paramètres › Compte : bloc « Données à l'ouverture » (trois choix, `jamais` par défaut), au-dessus du bloc existant de visibilité, comme la maquette. Le bloc affiche, sous « Une fois par jour », la date de la dernière actualisation (`startupRefreshLastRunAt`). Libellés FR et EN, termes de la maquette.
- **F2.** Au chargement de l'app (une fois par chargement de page, utilisateur authentifié), `POST /me/startup-refresh`. `applies: false` : aucun écran. Sinon un écran bloquant plein cadre, style HUD EVE (voir maquette « Ouverture »), une ligne par sync de la réponse :
  - `started` : en attente, puis en cours (pourcentage de `syncProgress`), puis terminée après `expected` événements `completed` ou `error` du topic reçus depuis l'appel.
  - `up_to_date` : « à jour » avec `lastReadAt`. `unavailable` : « indisponible » avec `lastReadAt`.
  - événement `error` : ligne en échec « dernière lecture : <date> » (`lastReadAt`), ou « jamais lue » si null ; jamais « à jour ». Une ligne en échec n'arrête aucune autre ligne.
- **F3.** Le lien discret « Continuer sans attendre » ferme l'écran à tout moment. L'écran se ferme seul quand toutes les lignes sont terminées. Après 120 s, les lignes encore en attente passent en « sans réponse · dernière lecture » et l'écran se ferme.
- **F4.** La connexion Mercure est ouverte (`syncStore.connect()`) avant l'appel ; si elle échoue, les lignes `started` passent directement en « sans réponse ».
- **F5.** Aide : une entrée dans `frontend/src/help/{fr,en}/faq/account-and-characters.md` décrit le réglage, ce que relit l'ouverture et la règle « jamais les syncs globales, la corporation seulement si sa lecture date ».

## Tests attendus

- Backend Unit : décision de politique (jamais / quotidien même jour / quotidien autre jour / toujours), messages dispatchés par ligne pour un utilisateur à plusieurs personnages, **aucun message global ou `Trigger*` dispatché**, **sync corpo fraîche non relancée** (assets, blueprints, jobs), deux appels simultanés : un seul claim corpo, personnage sans scope = `unavailable`, `lastReadAt` null quand aucune donnée.
- Backend Integration : `PATCH /me/settings` (valide, invalide 422, champ absent), `POST /me/startup-refresh` authentifié et non authentifié (401), un utilisateur ne déclenche rien pour les personnages d'un autre.
- Frontend : le bloc de réglage (trois choix, enregistrement), l'écran (lignes, échec avec date, `unavailable`, lien « Continuer », fermeture auto, délai 120 s), aucun écran quand `applies: false`.

## Hors périmètre

Syncs globales ; extractions minières et ledger de taxe lunaire de la corporation ; nouvelle sync ; refonte du bouton Actualiser ; précharge des projets actifs (#1500, issue suivante).

## Décisions prises en autonomie

- Une corporation « fraîche » se mesure à l'intervalle planifié (blueprints 1 h, jobs 30 min) ; les assets corpo gardent le délai de `CorporationAssetsRefreshGate` (1 h).
- « Même jour » se compte en UTC (heure EVE).
