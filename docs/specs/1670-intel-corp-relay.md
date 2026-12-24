# #1670 - Intel : relais des rapports d'intel à la corporation par Mercure

Maquette (lecture seule) : `docs/design/mockups/intel-module.html`, onglet Sources, carte « Relais de la corpo ». Prérequis livrés : #1668 (lecteur de logs, store `intelReports`), #1685 (page), #1669 (compagnon). Termes : Rapport d'intel, Canal d'intel (glossaire), nouveau : **Relais d'intel**.

Principe : le navigateur qui lit les logs envoie au serveur les rapports analysés (jamais les fichiers, jamais la ligne brute ni le nom de l'émetteur du chat). Le serveur les valide, les garde 30 minutes dans un tampon de cache par corporation et les publie sur un topic Mercure privé de la corporation. Les navigateurs sans lecture (Firefox, Safari) les reçoivent par Mercure et lisent le tampon à l'ouverture de la page.

## Règles back

1. Topic `/corp/{corporationId}/intel` (privé). `MercurePublisherService::getGroupTopics` l'ajoute juste après `/corp/{id}/escalations` quand la corporation de l'utilisateur est connue ; le jeton du membre l'inclut donc, jamais celui d'une autre corporation.
2. `MercurePublisherService::publishIntelRelay(int $corporationId, list<array> $reports)` publie un `Update` privé sur ce topic, charge utile `{intelRelay: true, reports: [...], timestamp}` ; échec du hub : avertissement journalisé, comme les autres `publish*`.
3. `POST /api/intel/relay/reports` (ROLE_USER, ressource API Platform `IntelRelay`, entrée `RelayIntelReportsInput`, processor) : `reports` est une liste de 1 à 20 rapports `{solarSystemId, status, hostileCount, pilots, ships, channel, at}`. Réponse 200 `{reports: [...]}` : les rapports publiés, avec `solarSystemName` lu dans le SDE (le nom envoyé par le client n'existe pas).
4. Validation (422, aucun rapport publié si un seul est invalide) : `solarSystemId` présent dans `MapSolarSystemRepository` ; `status` dans `hostile|clear` ; `hostileCount` entier 0 à 999 ou null ; `pilots` et `ships` de 20 noms au plus, chacun non vide et de 100 caractères au plus ; `channel` non vide, 100 caractères au plus ; `at` en millisecondes, pas plus vieux que la durée de vie (30 min) et pas plus de 5 minutes dans le futur.
5. Utilisateur sans corporation connue (`User::getCorporationId()` null) : 409 sur les deux routes, message explicite ; jamais de topic global de repli.
6. Tampon : `IntelRelayBuffer` (service, `CacheItemPoolInterface`, clé `intel_relay_corp_{id}`) garde les rapports publiés, élague ceux de plus de `LIFETIME_SECONDS` (1800) à chaque lecture et écriture, plafonne à 200 (les plus récents), triés du plus récent au plus ancien. Écriture sans verrou (une mise à jour perdue entre deux membres est acceptée).
7. `GET /api/intel/relay/reports` (ROLE_USER) : `{reports: [...], lifetimeSeconds: 1800}` du tampon de la corporation de l'utilisateur, jamais d'une autre. Même forme de rapport qu'en 3 (avec `solarSystemName`).
8. Accès : 401 sans jeton. Aucune migration, aucun scope ESI, aucune sync planifiée.

## Règles front

9. `intel/relay.ts` (pur) : `RELAYED_REPORT_LIFETIME_MS` (30 min), `reportKey(report)` = `système|at|canal|statut|nombre|pilotes triés` (identique pour une copie locale et sa copie relayée, donc écho et doublon de deux membres sur un même canal s'éteignent), `toRelayPayload(report)` (sans `text` ni `reporter`), `fromRelayPayload(payload)` (rapport `source: 'relay'`, `text` et `reporter` vides), `isExpired(report, nowMs)`.
10. `intel/relaySettings.ts` : `{share, receive}`, clé `localStorage` `intel.relay`, repli sur les défauts si absent, illisible ou invalide (`share: false` : rien ne part sans choix explicite ; `receive: true`).
11. `stores/intelReports.ts` : chaque rapport porte `source: 'local' | 'relay'`. `addReports(incoming, source = 'local')` écarte un rapport dont la clé existe déjà (le local prévaut sur le relayé, jamais l'inverse), conserve le tri récent d'abord et le plafond de 500. `pruneExpiredRelayed(nowMs)` retire les rapports relayés échus ; les locaux restent.
12. `stores/intelRelay.ts` : réglages (refs persistées), `receive(payloads)` (ignoré si `receive` est faux, sinon `addReports(map fromRelayPayload, 'relay')`), `loadRecent()` (`GET`, ignoré si `receive` est faux, erreur gardée dans `loadError`, jamais avalée), `shareState` (`idle|sending|error`) et `sendError`.
13. `stores/sync.ts` : un message `{intelRelay: true, reports}` (sans `syncType`) va à `useIntelRelayStore().receive(reports)`, sans toucher `syncStatus`.
14. `composables/useIntelRelay.ts`, créé dans le scope de `useIntelReader` à côté de `useIntelAlerts` : si `share` est vrai, les rapports locaux plus récents que la durée de vie et pas encore envoyés (ensemble de clés bornée) partent par lots de 20 au plus, regroupés sur 1 s, `POST` ; un échec met `shareState` à `error` avec la cause, les rapports non envoyés restent à renvoyer au prochain lot. Activer `share` n'envoie que les rapports locaux encore dans la durée de vie. Un minuteur de 30 s appelle `pruneExpiredRelayed`. `loadRecent()` est appelé au démarrage du lecteur, avant le retour anticipé des navigateurs non supportés.
15. Carte `IntelRelayCard.vue` dans l'onglet Sources (colonne de la carte Alertes, avant elle) : interrupteur « Partager mes rapports » (désactivé avec message si la lecture des logs n'est pas supportée), interrupteur « Recevoir les rapports des membres », ligne « Durée de vie d'un rapport relayé : 30 min » (non réglable), état d'envoi en erreur affiché, rappel que seuls les rapports analysés partent. Même cadre que `IntelAlertsCard` (`IntelCard`, `IntelSwitch`).
16. Source visible : le fil (`IntelReportFeed`), la liste du compagnon, la bannière et la menace du compagnon affichent « relais » à la place du canal pour un rapport relayé ; l'infobulle `reporter > texte` n'existe pas pour un relayé. Les alertes (`useIntelAlerts`), la carte et `nearestThreat` traitent un relayé comme un local.
17. i18n FR et EN (`intel.relay.*`, parité de clés), glossaire (Relais d'intel), `docs/modules/intel.md` (route, topic, fichiers, fin de « pas de relais »), section Mercure de `CLAUDE.md` (topic ajouté).

## Exemples

| Entrée | Résultat |
|---|---|
| POST 1 rapport K7-MDS hostile, 2 pilotes, `at` il y a 1 min, membre de la corporation 98000001 | 200, nom du système lu en base, publication sur `/corp/98000001/intel` |
| POST avec `solarSystemId` inconnu | 422, rien publié |
| POST avec 21 rapports, ou `at` il y a 31 min, ou `status` `maybe` | 422, rien publié |
| GET d'un membre de la corporation B après un POST de A | liste vide |
| Même ligne lue par deux membres puis relayée deux fois | une seule entrée dans le fil |
| Rapport relayé de 31 min | retiré du fil, de la carte et du compagnon au prochain élagage |

## Cas limites

Mercure coupé : le POST réussit, la publication échoue avec un avertissement, le tampon est tout de même écrit (les autres membres le liront à l'ouverture). Utilisateur à deux PC (Chrome qui lit, Firefox qui reçoit) : le Firefox reçoit les rapports du Chrome. Reçu pendant que `receive` est faux : ignoré, jamais mis en attente. Jeton Mercure émis avant le déploiement : le topic n'y figure pas, les rapports arrivent après le prochain jeton (rechargement de page).

## Hors périmètre

Liste « Membres qui partagent » de la maquette (suivi de présence), durée de vie réglable, relais à l'alliance, zKillboard (#1671), Web Push serveur, persistance en base, limitation de débit au-delà du lot de 20.

## Décisions

Durée de vie 30 min (valeur de la maquette, [TO CONFIRM] par Sylvain). Corporation seulement (la maquette hésite avec l'alliance). `share` désactivé par défaut. Le serveur ne reçoit jamais le texte brut ni l'émetteur du chat.
