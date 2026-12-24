# Module Intel — carte du code

But : trouver la bonne classe sans relire des fichiers entiers. Specs : `docs/specs/1668-intel-chat-log-reader.md`, `1685-intel-module-page.md`, `1669-intel-companion.md`, `1667-intel-jumps-through-ansiblex.md`. Maquettes : `docs/design/mockups/intel-module.html`, `intel-companion.html`. Termes : Rapport d'intel, Canal d'intel, Pont Ansiblex (`docs/glossary.md`).

## Principe

Les logs de chat EVE sont lus dans le navigateur (File System Access, Chrome/Edge/Brave), dans un Dedicated Worker, sans envoi des lignes au serveur. Le serveur ne reçoit que des noms de pilotes (`POST /api/intel/pilots/resolve`) pour les rattacher à leur corporation et alliance par l'ESI publique. Les rapports analysés peuvent être relayés à la corporation par Mercure (#1670) pour les navigateurs sans lecture de logs ; pas de danger zKillboard en V1 (#1671).

## Back

| Rôle | Classe |
|---|---|
| Sauts et chemins (stargates + ponts frais de l'alliance du personnage principal) | `Service/Intel/ShortestJumps`, `UserJumpDistances` (`adjacencyListFor`, `routeBetween`) |
| Liens de carte, route avec systèmes évités | `IntelLinks`, `IntelRoutePlanner` |
| Péremption d'un pont (7 jours) | `IntelBridgeStaleness` |
| Stats ESI de la dernière heure (kills, sauts) | `IntelSystemStatsReader` |
| Pilotes : noms vers corporation et alliance | `IntelPilotResolver` (cache 1 h par nom) |
| Relais corporatif : tampon de 30 min par corporation (200 rapports au plus) | `IntelRelayBuffer` (cache), publication `MercurePublisherService::publishIntelRelay` |
| Ressources | `ApiResource/Intel/Intel{SolarSystem,Ship,Map,Route,SystemStats,Bridge,PilotResolution}`, providers `State/Provider/Intel/`, processor `State/Processor/Intel/ResolveIntelPilotsProcessor` |

Routes (`/api`, ROLE_USER) : `GET /intel/solar-systems`, `/intel/ships`, `/intel/map`, `/intel/route`, `/intel/system-stats`, `/intel/bridges`, `POST /intel/pilots/resolve`, `POST|GET /intel/relay/reports` (409 sans corporation connue). Aucune migration, aucun scope, aucune sync planifiée. Topic Mercure privé `/corp/{corporationId}/intel` (rapports relayés, 30 min).

## Front

| Rôle | Fichier |
|---|---|
| Lecture des logs | `frontend/src/intel/chat*.ts` (décodage UTF-16LE, lecture de la fin ajoutée, `ChatLogWatcher`, Worker), `composables/useChatLogReader.ts`, instance unique `useIntelReader.ts` |
| Parseur de rapports | `intel/intelReportParser.ts` (système connu, statut, pilotes, vaisseaux) ; noms de pilotes = heuristique |
| Règles pures | `intel/{reportAge,mapLayout,threats,routeAdvice,alertRules,pilotRows,bridgeIntel,intelCompanion}.ts` |
| Stores | `stores/intelReports.ts` (500 derniers rapports, `source` local ou relais), `intelMap.ts`, `intelCompanion.ts`, `intelRelay.ts` (réglages `intel.relay`, réception, lecture du tampon) |
| Relais | `intel/relay.ts` (clé de doublon, charge utile, péremption), `intel/relaySettings.ts`, `composables/useIntelRelay.ts` (envoi par lots, élagage), carte `components/intel/IntelRelayCard.vue` ; message Mercure routé par `stores/sync.ts` |
| Page | `views/Intel/{IntelMap,IntelPilots,IntelBridges,IntelSources}.vue`, `components/intel/` |
| Compagnon | `components/intel/IntelCompanion*.vue`, hôte monté dans `App.vue`, tailles Barre / Compact / Détail |
| Alertes locales | `composables/useIntelAlerts.ts`, réglages `localStorage` `intel.alerts` |

## Limites connues (V1)

« Poser la route en jeu » ne pose que la destination (`OpenWindowService` efface les autres points). Les vaisseaux d'un rapport sont reconnus mot à mot d'après `GET /intel/ships` (un vaisseau à deux mots n'est pas reconnu). Lecture des logs impossible sous Firefox et Safari (message clair). Délai de lecture avec l'onglet principal caché : à mesurer (protocole dans le journal de nuit du 2026-12-23).
