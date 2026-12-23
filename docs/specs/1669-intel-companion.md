# #1669 - Intel : compagnon en fenêtre détachée

Maquette validée (lecture seule) : `docs/design/mockups/intel-companion.html` (Barre, Compact, Détail). Même cadre que les compagnons existants : `useDetachedWindow` (Document Picture-in-Picture, repli popup), tailles Barre / Compact / Détail, touche D, hôte monté dans le `MainLayout` comme `PiCompanionHost`. Adaptations V1 décidées par Sylvain le 2026-12-23 : pas de note de danger, de fiche pilote zKillboard ni de relais corpo (#1670, #1671) ; alertes locales seulement (son et notification navigateur, pas de Web Push serveur). Tout ce qui existe dans la page (#1685) est réutilisé tel quel : `IntelMapSvg`, bandeau de menace, fil de rapports, `useIntelReader`, `useIntelAlerts`, `stores/intelMap`, `nearestThreat`, `layoutSystems`, `reportAgeBand`.

## Règles

### Cadre
1. `CompanionOwner` gagne `'intel'` (`companionWindowOwner.ts`, liste `OWNERS`) : un seul compagnon en PiP à la fois, le remplacement affiche le toast `companionWindow.replaced.intel` (FR et EN). `useDetachedWindow` ne change pas (nom du popup de repli inclus).
2. Store `stores/intelCompanion.ts` : `isOpen`, `selectedCharacterId` (clé `localStorage` `intelCompanionCharacter`, try/catch avec repli `null`), `rangeJumps` (2/3/5/8, défaut 3, clé `intelCompanionRange`), `open()`, `close()`.
3. Tailles : `INTEL_COMPANION_WINDOW_SIZES` `bar` 1240×72 (comme `COMPANION_WINDOW_SIZES`), `compact` 360×640, `detail` 520×760, clé `localStorage` `intelCompanion.size`, défaut `compact`. Fonctions `recallIntelCompanionSize` / `rememberIntelCompanionSize` avec repli sur le défaut si le stockage est illisible ou la valeur inconnue (même forme que `companionWindowSize.ts`). Libellés `intelCompanion.sizes.*`.
4. Hôte `IntelCompanionHost.vue` monté une fois dans `MainLayout` (à côté des hôtes existants), Teleport dans la fenêtre détachée, titre `intelCompanion.windowTitle`, fond `rgb(2 6 23)`.
5. Ouverture : bouton « Détacher » (avec la touche D) dans la barre d'outils de la carte (`IntelMap.vue`, `useCompanionDetachShortcut`), et entrée dans le menu d'actions du module si le dépôt en a une. Fermer la fenêtre ferme le compagnon. Le compagnon n'ouvre jamais une seconde fenêtre.

### Contenu
6. **En-tête** : système du personnage actif (nom, sécurité, région, via `/api/me/characters/locations`, rafraîchi toutes les 30 s tant que le compagnon est ouvert), nom du personnage, état de lecture `direct` (reader `reading`), `lecture arrêtée` ou `permission requise` (clés i18n), boutons de taille B / C / D.
7. **Menace la plus proche en premier** : `nearestThreat` sur les rapports du store `intelReports`, sauts depuis le système du personnage (carte `/api/intel/map` autour du système, portée `rangeJumps`), âge qui défile chaque seconde (`useNow`, `formatReportAge`), pilotes et vaisseaux du rapport, canal. Bouton **Route** : `POST` waypoint existant (`useOpenWindow`) vers le système de la menace, premier saut `clearOthers`. Sans rapport hostile récent : « aucune menace signalée ». Distance inconnue (système hors carte) : « inconnu », jamais 0.
8. **Carte locale** : `IntelMapSvg` en taille compacte autour du système du personnage, portée `rangeJumps`, couleur par âge du rapport, « clr » en vert, ponts en violet pointillé. Compact et Détail seulement ; la Barre affiche la ligne de menace et la ligne d'âge sans carte.
9. **Liste des rapports** (Compact et Détail) : 5 derniers rapports hostiles ou clr, plus récent d'abord, avec saut et âge, clic = recentre la carte sur ce système.
10. **Détail** : stats ESI de la dernière heure du système du personnage (`/api/intel/system-stats`, « donnée ESI publique, mise à jour toutes les heures »), ponts disponibles dans la portée (`/api/intel/bridges?originSolarSystemId`, `jumpsFromOrigin ≤ rangeJumps`, ponts périmés grisés) avec « Route » vers le pont, mes personnages avec leur système et leur distance à la menace (`/api/intel/route` entre les deux systèmes, un appel par personnage, résultat gardé tant que le couple ne change pas).
11. **Premier lancement** : sans permission `granted` sur le dossier Chatlogs, le compagnon affiche un panneau « Choisir le dossier » qui renvoie vers Intel > Sources dans l'onglet principal (`window.focus()` + navigation) : le sélecteur de dossier est lancé depuis la fenêtre principale, pas depuis la fenêtre détachée. Sans File System Access : message `intel.chatLogs.unsupported`, la carte et les ponts restent affichés sans rapports.
12. **Alertes** : `useIntelAlerts` (déjà livré par #1685) tourne tant que le module ou le compagnon est monté ; le compagnon montre le seuil actif (« ≤ 3 sauts ») et un bouton muet qui coupe le son pour la session. Aucun Web Push serveur.
13. Le Worker de lecture reste dans l'onglet principal (instance unique de `useIntelReader`) ; le compagnon ne lit aucun fichier lui-même. Le lecteur n'est pas arrêté par la fermeture du compagnon.

## Fonctions pures (testées)
14. `intelCompanion.ts` : `bridgesInRange(bridges, rangeJumps)` (jumpsFromOrigin non nul et ≤ portée, périmés conservés avec `stale`), `characterThreatDistances(characters, threatSolarSystemId, routes)` (distance ou `null` inconnue), `compactHeadline(threat, nowMs)` (texte de la Barre : sauts, système, nombre, âge). Les autres calculs réutilisent les modules de #1685.

## Cas limites
Personnage sans localisation ESI : en-tête « position inconnue », carte masquée, menace « inconnu ». Utilisateur sans personnage : message. Plusieurs personnages : sélecteur dans l'en-tête, choix mémorisé. Fenêtre fermée par le navigateur (`pagehide`) : le store se referme.

## Hors périmètre
Danger et fiche pilote zKillboard (#1671), relais (#1670), Web Push serveur, lecture des logs dans le compagnon, nouvelle maquette.

## Décisions
Le sélecteur de dossier reste dans la fenêtre principale (activation utilisateur) ; le compagnon y renvoie. Distance menace-personnage par `/intel/route` plutôt que par un nouvel endpoint.
