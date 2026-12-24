# #1668 - Intel : lecture des logs de chat EVE depuis le navigateur

Périmètre V1 de nuit : code de production du lecteur (dossier `Chatlogs`, parseur, Worker). La mesure du délai onglet caché reste à faire par Sylvain (protocole dans le journal). Front seul, dossier `frontend/src/intel/`.

## Règles

### Lignes de log
1. Un fichier de chat EVE est en UTF-16LE avec BOM. Le décodage retire le BOM, normalise `\r\n`.
2. Une ligne de message a la forme `[ AAAA.MM.JJ HH:MM:SS ] Nom > texte` (heure UTC). `parseChatLogLine` renvoie `{ at (ms epoch UTC), speaker, text }`, ou `null` pour toute autre ligne (en-tête, séparateur, ligne vide). `speaker` peut contenir des espaces et un `>` n'est séparateur que le premier suivi d'une espace.
3. L'en-tête d'un fichier contient `Channel Name:    <nom>` ; `parseChatLogHeader` renvoie le nom du canal, ou `null` si absent. Le nom du canal est aussi déduit du nom de fichier (`<canal>_AAAAMMJJ_HHMMSS_<id>.txt`) quand l'en-tête manque.

### Rapports d'intel
4. `parseIntelText(text, systems)` : `systems` est un `SystemLookup` (`find(token) -> {id, name} | null`, insensible à la casse, noms SDE tels que `K7-MDS`). Le texte est découpé en mots ; le premier mot qui est un système connu devient `system` (un nom de système n'est reconnu qu'entier, jamais par préfixe). Aucun système trouvé : renvoie `null` (ligne ignorée, `reason: 'no-system'` côté aperçu).
5. Le résultat est `{ system, status, hostileCount, pilots, ships, text }`. `status` vaut `'clear'` si un mot du reste est `clr`, `clear`, `clr.` ou `nv` (retiré du reste) ; sinon `'hostile'`.
6. `hostileCount` : un mot `+N` donne N en plus des pilotes nommés ; un nombre isolé `N` (1 à 99) donne N ; sans nombre, il vaut le nombre de pilotes nommés, et `null` (inconnu) quand il n'y a ni nombre ni pilote. Jamais `0` par défaut.
7. `ships` : mots reconnus par un `ShipLookup` optionnel (`isShip(word)`, insensible à la casse, mots à deux jetons `Tengu Fleet` non gérés en V1). Les vaisseaux sont renvoyés avec leur casse d'origine, dédoublonnés.
8. `pilots` : les mots restants (ni système, ni nombre, ni `+N`, ni vaisseau, ni mot-clé `clr`) qui commencent par une majuscule ou un chiffre. Séparateurs explicites (`,` ou `;`) : un nom par segment. Sans séparateur, une suite de mots est coupée en noms de deux mots, un éventuel mot restant devient un nom d'un mot. Les noms sont une heuristique : la vérification est faite côté ESI par #1685.
9. Mots de bruit ignorés (`bubble`, `gate`, `on`, `at`, `the`, `in`, `and`, `status`, `red`, `blue`, `gang`, `fleet`, `spike`, `camp`, `dscan`) : jamais des pilotes. Ils restent dans `text`.
10. Un message du système d'événements (EVE System) ou un speaker vide est ignoré.

### Lecture de la fin d'un fichier
11. `ChatLogTailReader` garde par fichier `{ offset, lastModified }`. À la première lecture d'un fichier déjà présent à l'ouverture, il lit toute la fin utile (`initialBytes`, défaut 64 Kio, pour ne pas relire des mégaoctets) ; ensuite il ne lit que `[offset, size[` quand `size` ou `lastModified` ont changé.
12. Une écriture qui s'arrête au milieu d'une unité UTF-16 ou d'une ligne n'est pas décodée : l'offset avance seulement jusqu'à la dernière fin de ligne complète (octets pairs, `\n` en UTF-16LE).
13. Un fichier dont `size` diminue est relu depuis le début (rotation ou troncature).
14. Un fichier non modifié (même `size`, même `lastModified`) n'est pas relu.

### Dossier et permission
15. `isChatLogReadingSupported()` : vrai si `showDirectoryPicker` existe. Sinon (Firefox, Safari) la fonctionnalité affiche un message clair (`intel.chatLogs.unsupported`, FR et EN) et ne lit rien ; aucun repli silencieux.
16. `pickChatLogFolder()` appelle `showDirectoryPicker({ id: 'evetools-chatlogs', mode: 'read' })` et enregistre le handle dans IndexedDB (base `evetools-intel`, magasin `handles`, clé `chatlogs`). `loadChatLogFolder()` relit le handle et renvoie son état de permission (`granted`, `prompt` ou `denied`), jamais `granted` par défaut. `requestChatLogPermission()` doit être appelé sur un geste utilisateur.
17. Une permission `denied` ou un dossier qui disparaît donne l'état `error` avec la cause, affichée telle quelle.

### Worker
18. La lecture tourne dans un Dedicated Worker (`chatLogWorker.ts`), les minuteurs d'un worker dédié n'étant pas bridés comme ceux d'un onglet caché (choix par défaut, à confirmer par la mesure de Sylvain). Messages : vers le worker `start { folder, channels, systems, ships, intervalMs }`, `stop`, `setChannels` ; depuis le worker `channels` (canaux trouvés : nom, `lastModified`, `linesRead` depuis le démarrage), `reports` (lot de rapports lus), `preview` (dernières lignes lues, analysées ou ignorées), `state` (`reading`, `stopped`, `error`).
19. `ChatLogWatcher` (cœur testable du worker, sans API de worker) : toutes les `intervalMs` (défaut 2000), parcourt les fichiers du dossier, ne garde que le fichier le plus récent par canal, ne lit que les canaux choisis (le canal `Local` est toujours ignoré, même choisi), applique `ChatLogTailReader` puis le parseur ; rappels `onChannels`, `onReports` (`ChannelReport` = rapport + `channel`, `reporter`, `at`) et `onPreview` (`PreviewLine`, `report` `null` quand ignorée). Les lignes de plus de 10 minutes à froid ne produisent pas de rapport.
20. Le composable `useChatLogReader` démarre le worker, expose `state`, `channels`, `reports` (500 derniers) et `preview` (10 dernières lignes lues avec leur analyse), et publie les rapports dans le store Pinia `intelReports`. Les canaux choisis sont gardés dans `localStorage` (clé `intel.chatLogs.channels`), les systèmes sont fournis par l'appelant.

## Exemples
`[ 2026.12.23 21:04:05 ] Dras Okoye > K7-MDS Vex Arden Moru Tal +1 sabre loki` -> système K7-MDS, `hostile`, pilotes `Vex Arden` et `Moru Tal`, vaisseaux `sabre` et `loki` (si connus), `hostileCount` 3.
`0P-F3K clr` -> `clear`, `hostileCount` `null`. `MJ-5F9 4 bubble on gate` -> `hostile`, 4, aucun pilote. `anyone up for roams later?` -> `null`.
Fichier de 200 octets lu, puis 80 octets ajoutés dont 11 octets d'une ligne coupée : seules les lignes complètes sont rendues et l'offset s'arrête avant la ligne coupée.

## Hors périmètre
Relais Mercure (#1670), danger zKillboard et standings (#1671), écran Sources (#1685), mesure du délai onglet caché (journal, « Actions Sylvain »), Web Push.

## Décisions
Les noms de pilotes sont une heuristique sans liens de jeu ; `ShipLookup` et `SystemLookup` sont injectés (les données viennent de #1685). Nombre de lignes lues à froid limité à 64 Kio par fichier.
