# Module Intel — carte du code

But : trouver la bonne classe sans relire des fichiers entiers. Specs : `docs/specs/1668-intel-chat-log-reader.md`, `1685-intel-module-page.md`, `1669-intel-companion.md`, `1667-intel-jumps-through-ansiblex.md`, `1671-intel-pilot-danger.md`. Maquettes : `docs/design/mockups/intel-module.html`, `intel-companion.html`. Termes : Rapport d'intel, Canal d'intel, Pont Ansiblex, Danger d'un pilote, Standing (`docs/glossary.md`).

## Principe

Les logs de chat EVE sont lus dans le navigateur (File System Access, Chrome/Edge/Brave), dans un Dedicated Worker, sans envoi des lignes au serveur. Le serveur ne reçoit que des noms de pilotes (`POST /api/intel/pilots/resolve`) pour les rattacher à leur corporation et alliance par l'ESI publique. Les rapports analysés peuvent être relayés à la corporation par Mercure (#1670) pour les navigateurs sans lecture de logs. Danger et fiche d'un pilote (#1671) : chaque requête fait un travail synchrone borné (au plus 5 lectures zKillboard), sans tâche de fond, message Messenger ni topic Mercure.


## Back

| Rôle | Classe |
|---|---|
| Sauts et chemins (stargates + ponts frais de l'alliance du personnage principal) | `Service/Intel/ShortestJumps`, `UserJumpDistances` (`adjacencyListFor`, `routeBetween`) |
| Liens de carte, route avec systèmes évités et préférence (`shortest`, `safer`, `avoidHighSec`, paramètre `preference` de `/intel/route` ; `shortest` reste le plus court pur, `retained` applique préférence et évitements ; haute sécu = sécurité vraie >= 0.45, coût pondéré par `WeightedJumps`) | `IntelLinks`, `IntelRoutePlanner`, `RoutePreference`, `WeightedJumps`, `MapSolarSystemRepository::findHighSecuritySolarSystemIds` |
| Péremption d'un pont (7 jours) | `IntelBridgeStaleness` |
| Stats ESI de la dernière heure (kills, sauts) | `IntelSystemStatsReader` |
| Pilotes : noms vers corporation et alliance | `IntelPilotResolver` (cache 1 h par nom) |
| Relais corporatif : tampon de 30 min par corporation (200 rapports au plus) | `IntelRelayBuffer` (cache), publication `MercurePublisherService::publishIntelRelay` |
| Pilotes : identité par identifiant (cache 1 h) et affiliations | `IntelPilotResolver::resolveById`, `affiliationsOf` |
| Statistiques publiques zKillboard d'un pilote (cache 1 h, pause partagée sur 429 ou 503) | `Service/Intel/Zkillboard/{ZkillboardClient,PilotKillboardStats,ZkillboardUnavailableException}` |
| Note de danger (0 à 100) et repères (Interdicteur, Camp de porte), fonctions pures | `PilotDangerScore`, `PilotHints` |
| Repères de hotdrop d'un pilote (#2204) : `cyno`, `covert_cyno`, `black_ops`, `capital` depuis ses kills et pertes zKillboard (`/api/kills/characterID/{id}/`, `/api/losses/characterID/{id}/`, cache 1 h, pause partagée), groupes et noms de types lus du SDE ; fonction pure | `IntelPilotHotdropReader`, `HotdropHints`, `ZkillboardClient::{fetchKills,fetchLosses}`, `Zkillboard/PilotKillmail` |
| Profil de combat d'un pilote (#2206) : part solo (`zkb.solo`), taille de gang moyenne (`attackers`), 24 cases d'heures UTC, 3 zones et 3 vaisseaux les plus fréquents, depuis ses kills zKillboard (200 au plus) ; mêmes lectures et même cache que le hotdrop, noms lus du SDE ; fonction pure | `IntelPilotCombatProfileReader`, `PilotCombatProfile`, `ZkillboardClient::fetchKills`, `Zkillboard/PilotKillmail` |
| Standing d'un pilote par les contacts de la corporation et de l'alliance du personnage principal (cache 15 min par personnage lecteur et propriétaire) | `IntelPilotStandingReader` |
| Danger de 1 à 20 pilotes, fiche d'un pilote | `IntelPilotDangerReader`, `IntelPilotCardReader` |
| Camps de portail sur la route (#2203) : killmails zKillboard de la dernière heure par système (cache 1 h, pause partagée), portes lues par l'ESI publique `/universe/systems/{id}/`, groupes lus du SDE (`InvTypeRepository::findGroupNamesByTypeIds`) ; repères `interdictor`, `smartbomb`, `gate_kill`, fonction pure | `IntelRouteDangerReader`, `GateCampHints`, `ZkillboardClient::fetchSystemKillmails`, `Zkillboard/{SystemKillmail,SystemKillmails}` |
| Ressources | `ApiResource/Intel/Intel{SolarSystem,Ship,Map,Route,SystemStats,Bridge,PilotResolution,PilotDanger,PilotCard}`, providers `State/Provider/Intel/`, processor `State/Processor/Intel/ResolveIntelPilotsProcessor` |

Routes (`/api`, ROLE_USER) : `GET /intel/solar-systems`, `/intel/ships`, `/intel/map`, `/intel/route`, `/intel/system-stats`, `/intel/bridges`, `/intel/pilots/danger?ids=` (1 à 20 identifiants), `/intel/pilots/card?characterId=`, `/intel/route-danger?ids=` (1 à 20 systèmes), `POST /intel/pilots/resolve`, `POST|GET /intel/relay/reports` (409 sans corporation connue). Aucune migration, aucun nouveau scope, aucune sync planifiée. Topic Mercure privé `/corp/{corporationId}/intel` (rapports relayés, 30 min) ; danger et fiche sans topic (travail synchrone borné). Paramètre `zkillboard_base_url` (`config/services.yaml`) pour la source zKillboard, User-Agent constant `ZkillboardClient::USER_AGENT`.

## Front

| Rôle | Fichier |
|---|---|
| Lecture des logs | `frontend/src/intel/chat*.ts` (décodage UTF-16LE, lecture de la fin ajoutée, `ChatLogWatcher`, Worker), `composables/useChatLogReader.ts`, instance unique `useIntelReader.ts` |
| Parseur de rapports | `intel/intelReportParser.ts` (système connu, statut, pilotes, vaisseaux) ; noms de pilotes = heuristique |
| Règles pures | `intel/{reportAge,mapLayout,threats,routeAdvice (raisons, trafic, camps de la route),alertRules,pilotRows,bridgeIntel,intelCompanion}.ts` |
| Stores | `stores/intelReports.ts` (500 derniers rapports, `source` local ou relais), `intelMap.ts`, `intelCompanion.ts`, `intelRelay.ts` (réglages `intel.relay`, réception, lecture du tampon) |
| Relais | `intel/relay.ts` (clé de doublon, charge utile, péremption), `intel/relaySettings.ts`, `composables/useIntelRelay.ts` (envoi par lots, élagage), carte `components/intel/IntelRelayCard.vue` ; message Mercure routé par `stores/sync.ts` |
| Page | `views/Intel/{IntelMap,IntelPilots,IntelBridges,IntelSources}.vue`, `components/intel/` |
| Compagnon | `components/intel/IntelCompanion*.vue`, hôte monté dans `App.vue`, tailles Barre / Compact / Détail |
| Alertes locales | `composables/useIntelAlerts.ts`, réglages `localStorage` `intel.alerts` |

## Limites connues (V1)

Danger : seuils 70 et 30, poids 40 / 30 / 30, choisis par evetools, à ajuster sur l'usage. Un pilote absent de zKillboard est `unknown`, jamais une note 0. Au plus 5 lectures zKillboard par requête (les autres pilotes `pending`, le front relance) ; sur 429 ou 503 tous les pilotes non cachés sont `unavailable` jusqu'à l'échéance `Retry-After` (60 s par défaut). Standing `unknown` avec une raison (`no_main_character`, `scope_missing`, `forbidden`, `unavailable`, `no_standing`) quand les contacts ne peuvent pas être lus, `neutral` quand les listes sont lues sans contact visant le pilote ; un personnage principal connecté avant #1666 n'a pas les scopes de contacts (`scope_missing`). Camps de route (#2203) : au plus 20 systèmes intermédiaires de la route affichée, au plus 5 lectures zKillboard par requête (les autres `pending`, le front relance), sur 429 ou 503 les systèmes non cachés sont `unknown` avec `retryAfterSeconds`. Un système dont les killmails ou les portes ne peuvent pas être lus est `unknown`, jamais « sûr » ; zéro killmail lu donne `ready` sans repère. zKillboard retient les killmails de moins de 5 minutes et sert une lecture cachée : l'écran affiche l'âge du dernier kill et celui de la lecture. Le repère `interdictor` (groupes SDE « Interdictor » et « Heavy Interdiction Cruiser ») et `smartbomb` (groupe « Smart Bomb » de l'arme) valent pour tout kill de la dernière heure dans le système ; `gate_kill` quand `zkb.locationID` est l'une des portes du système. Repères de hotdrop (#2204, fiche pilote seulement, 2 lectures zKillboard de plus au clic) : chaque repère exige au moins 2 killmails des 90 derniers jours, les killmails de plus de 18 attaquants sont ignorés ; `cyno` et `covert_cyno` = générateur du groupe SDE « Cynosural Field Generator » fitté en slot haut (flags 27 à 34) d'une perte, covert si le nom du type commence par « Covert » ; `black_ops` (groupe « Black Ops ») et `capital` (Carrier, Dreadnought, Force Auxiliary, Lancer Dreadnought, Supercarrier, Titan) = vaisseau du pilote dans ses kills et pertes. Pas de perte lue : `cyno` et `covert_cyno` sont dans `unknownHints`, jamais « sans cyno » ; ni kill ni perte : les quatre. zKillboard indisponible : `hotdrop.state` `unavailable` avec `retryAfterSeconds`. Profil de combat (#2206, fiche pilote seulement, aucune lecture de plus : les kills du hotdrop) : moins de 5 kills lus = `combat.state` `unknown` sans chiffre, jamais 0 ; la part solo est le pourcentage arrondi de kills portant `zkb.solo`, la taille de gang la moyenne des attaquants arrondie à une décimale (NPC compris), les heures comptent l'heure UTC de chaque kill (un pilote qui ne tue pas n'a pas d'heures), égalité de zones ou de vaisseaux départagée par le kill le plus récent puis l'identifiant le plus bas ; un nom absent du SDE reste `null` (affiché inconnu). zKillboard indisponible : `combat.state` `unavailable` avec `retryAfterSeconds`. Hors périmètre : relais corpo (#1670), repère « cloaky », flux killmails (R2Z2, décision structurelle de Sylvain).

« Poser la route en jeu » ne pose que la destination (`OpenWindowService` efface les autres points). Les vaisseaux d'un rapport sont reconnus mot à mot d'après `GET /intel/ships` (un vaisseau à deux mots n'est pas reconnu). Lecture des logs impossible sous Firefox et Safari (message clair). Délai de lecture avec l'onglet principal caché : à mesurer (protocole dans le journal de nuit du 2026-12-23).
