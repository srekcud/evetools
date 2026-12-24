# Module Intel — carte du code

But : trouver la bonne classe sans relire des fichiers entiers. Specs : `docs/specs/1668-intel-chat-log-reader.md`, `1685-intel-module-page.md`, `1669-intel-companion.md`, `1667-intel-jumps-through-ansiblex.md`, `1671-intel-pilot-danger.md`. Maquettes : `docs/design/mockups/intel-module.html`, `intel-companion.html`. Termes : Rapport d'intel, Canal d'intel, Pont Ansiblex, Danger d'un pilote, Standing (`docs/glossary.md`).

## Principe

Les logs de chat EVE sont lus dans le navigateur (File System Access, Chrome/Edge/Brave), dans un Dedicated Worker, sans envoi des lignes au serveur. Le serveur ne reçoit que des noms de pilotes (`POST /api/intel/pilots/resolve`) pour les rattacher à leur corporation et alliance par l'ESI publique. Danger et fiche d'un pilote (#1671) : chaque requête fait un travail synchrone borné (au plus 5 lectures zKillboard), sans tâche de fond, message Messenger ni topic Mercure. Pas de relais corporatif en V1 (#1670).

## Back

| Rôle | Classe |
|---|---|
| Sauts et chemins (stargates + ponts frais de l'alliance du personnage principal) | `Service/Intel/ShortestJumps`, `UserJumpDistances` (`adjacencyListFor`, `routeBetween`) |
| Liens de carte, route avec systèmes évités | `IntelLinks`, `IntelRoutePlanner` |
| Péremption d'un pont (7 jours) | `IntelBridgeStaleness` |
| Stats ESI de la dernière heure (kills, sauts) | `IntelSystemStatsReader` |
| Pilotes : noms vers corporation et alliance | `IntelPilotResolver` (cache 1 h par nom) |
| Pilotes : identité par identifiant (cache 1 h) et affiliations | `IntelPilotResolver::resolveById`, `affiliationsOf` |
| Statistiques publiques zKillboard d'un pilote (cache 1 h, pause partagée sur 429 ou 503) | `Service/Intel/Zkillboard/{ZkillboardClient,PilotKillboardStats,ZkillboardUnavailableException}` |
| Note de danger (0 à 100) et repères (Interdicteur, Camp de porte), fonctions pures | `PilotDangerScore`, `PilotHints` |
| Standing d'un pilote par les contacts de la corporation et de l'alliance du personnage principal (cache 15 min par propriétaire) | `IntelPilotStandingReader` |
| Danger de 1 à 20 pilotes, fiche d'un pilote | `IntelPilotDangerReader`, `IntelPilotCardReader` |
| Ressources | `ApiResource/Intel/Intel{SolarSystem,Ship,Map,Route,SystemStats,Bridge,PilotResolution,PilotDanger,PilotCard}`, providers `State/Provider/Intel/`, processor `State/Processor/Intel/ResolveIntelPilotsProcessor` |

Routes (`/api`, ROLE_USER) : `GET /intel/solar-systems`, `/intel/ships`, `/intel/map`, `/intel/route`, `/intel/system-stats`, `/intel/bridges`, `/intel/pilots/danger?ids=` (1 à 20 identifiants), `/intel/pilots/card?characterId=`, `POST /intel/pilots/resolve`. Aucune migration, aucun nouveau scope, aucune sync planifiée, aucun topic Mercure. Paramètre `zkillboard_base_url` (`config/services.yaml`) pour la source zKillboard, User-Agent constant `ZkillboardClient::USER_AGENT`.

## Front

| Rôle | Fichier |
|---|---|
| Lecture des logs | `frontend/src/intel/chat*.ts` (décodage UTF-16LE, lecture de la fin ajoutée, `ChatLogWatcher`, Worker), `composables/useChatLogReader.ts`, instance unique `useIntelReader.ts` |
| Parseur de rapports | `intel/intelReportParser.ts` (système connu, statut, pilotes, vaisseaux) ; noms de pilotes = heuristique |
| Règles pures | `intel/{reportAge,mapLayout,threats,routeAdvice,alertRules,pilotRows,bridgeIntel,intelCompanion}.ts` |
| Stores | `stores/intelReports.ts` (500 derniers rapports), `intelMap.ts`, `intelCompanion.ts` |
| Page | `views/Intel/{IntelMap,IntelPilots,IntelBridges,IntelSources}.vue`, `components/intel/` |
| Compagnon | `components/intel/IntelCompanion*.vue`, hôte monté dans `App.vue`, tailles Barre / Compact / Détail |
| Alertes locales | `composables/useIntelAlerts.ts`, réglages `localStorage` `intel.alerts` |

## Limites connues (V1)

Danger : seuils 70 et 30, poids 40 / 30 / 30, choisis par evetools, à ajuster sur l'usage. Un pilote absent de zKillboard est `unknown`, jamais une note 0. Au plus 5 lectures zKillboard par requête (les autres pilotes `pending`, le front relance) ; sur 429 ou 503 tous les pilotes non cachés sont `unavailable` jusqu'à l'échéance `Retry-After` (60 s par défaut). Standing `unknown` avec une raison (`no_main_character`, `scope_missing`, `forbidden`, `unavailable`, `no_standing`) quand les contacts ne peuvent pas être lus, `neutral` quand les listes sont lues sans contact visant le pilote ; un personnage principal connecté avant #1666 n'a pas les scopes de contacts (`scope_missing`). Hors périmètre : relais corpo (#1670), part en solo, heures d'activité, repère « cloaky », flux killmails.

« Poser la route en jeu » ne pose que la destination (`OpenWindowService` efface les autres points). Les vaisseaux d'un rapport sont reconnus mot à mot d'après `GET /intel/ships` (un vaisseau à deux mots n'est pas reconnu). Lecture des logs impossible sous Firefox et Safari (message clair). Délai de lecture avec l'onglet principal caché : à mesurer (protocole dans le journal de nuit du 2026-12-23).
