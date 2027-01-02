# Spec #2254 — Intel : suivre les vaisseaux signalés dans le temps et les montrer sur la carte

Mode nuit : spec validée en autonomie. Maquette : `docs/design/mockups/intel-ship-tracking.html` (copie de la page Carte réelle `intel-module.html`, ajouts marqués « nouveau »).

## Contexte

Le parseur lit déjà les vaisseaux d'un rapport (`IntelReport.ships`, #2251/#2252) et leur pilote (`pilotShips`, #2253) ; le relais les porte (`RelayPayload.pilotShips`). Rien ne relie « Sabre vu à X » puis « Sabre vu à Y » : ni vaisseau sur la carte, ni historique, ni effectif par type. Tout se calcule côté front depuis `stores/intelReports.ts` (500 rapports au plus en mémoire, locaux et relayés confondus). Aucun appel serveur, aucun stockage, aucun topic Mercure (pas d'action asynchrone).

## Règles

1. **Clé d'un type** : nom en minuscules ; l'affichage reprend l'orthographe du rapport le plus récent. Une abréviation (`dic (Interdictor)`) est un type à part entière, tel qu'écrit par le parseur, jamais devinée ni fusionnée avec « Interdictor ».
2. **Effectif d'un rapport** (`reportFleet`) : un rapport `clear` donne `[]`. Sinon, pour chaque vaisseau de `report.ships`, effectif = nombre de pilotes dont `pilotShips` contient ce vaisseau, et au moins 1 (un vaisseau sans pilote rattaché, ou d'un rapport sans rattachement, vaut 1 : plancher, jamais une supposition). Tri : effectif décroissant, puis nom.
3. **Présence dans un système** (`systemFleet(reports, systemId, nowMs)`) : rapports `activeHostiles` (hostile de moins de 15 min, non effacés par un `clear` plus récent) du système. Par type : effectif = le plus grand effectif d'un rapport (un même groupe répété n'est pas additionné), `at` = rapport le plus récent qui le cite. Tri : effectif décroissant, `at` décroissant, nom.
4. **Vaisseau suivi** (`trackedShips(reports, nowMs)`) : rapports `hostile` des `SHIP_TRACKING_WINDOW_MS` (2 h) dernières. Un type par clé ; champs `ship`, `count` (effectif de la dernière étape), `lastAt`, `lastSystem` (de la dernière étape), `legs`. Tri : `lastAt` décroissant, puis nom.
5. **Étape** (`ShipLeg`) : suite de sightings consécutifs du type dans le même système (ordre chronologique des rapports citant le type). Champs : `system`, `firstAt`, `lastAt`, `count` (max des effectifs de l'étape), `pilots` (pilotes distincts rattachés au type dans l'étape, dans l'ordre de première apparition), `gapSeconds` (`firstAt` moins le `lastAt` de l'étape précédente, entier arrondi à la seconde inférieure ; `null` pour la première). Un retour à un système déjà visité ouvre une nouvelle étape. `legs` garde les `MAX_SHIP_LEGS` (10) plus récentes.
6. **Piste** (`shipTrail(ship)`) : `[{ order: 1…n, system }]`, une entrée par étape, dans l'ordre des étapes.
7. **Carte** (`IntelMapSvg`) : props facultatives `fleetBySystem: Map<number, ShipPresence[]>` et `trail: TrailStep[]` (défaut vide : rendu inchangé). Un système avec une présence affiche sous son nom une ligne « 2 Sabre, 1 Loki » (2 types au plus, puis « +N ») ; effectif 1 écrit sans chiffre. Une piste trace un trait pointillé entre étapes consécutives dont les deux systèmes sont placés, et un badge numéroté sur chaque système placé ; une étape non placée est ignorée sans erreur.
8. **Détail d'un système** (`IntelSystemDetail`) : bloc « Flotte » listant les types de la présence du système (effectif, type, âge du rapport) ; absent quand la présence est vide.
9. **Carte « Vaisseaux suivis »** (`IntelShipTracker`, nouvelle) : une ligne par type (nom, effectif, dernier système, âge) ; clic = sélectionne le type (`aria-pressed`, nouveau clic = désélectionne) ; le type sélectionné déplie ses étapes (numéro, système, pilotes, âge, « + 11:48 sans signalement » pour l'écart) et alimente la piste de la carte. Vide : « Aucun vaisseau signalé ces 2 dernières heures ». Placée dans la colonne de droite de la page Carte (entre le détail et les rapports) et dans le compagnon, taille Détail seulement.
10. **Locaux et relayés** : aucune distinction, ni dans les règles ni dans l'affichage ; un rapport relayé sans rattachement compte 1 par vaisseau (règle 2).
11. Libellés en FR et EN (`intel.ships.*`), formats d'âge existants (`formatReportAge`), direction HUD EVE de la maquette.

## Exemples chiffrés (tests rouges)

| Entrée | Sortie |
|---|---|
| `reportFleet` : ships `[Sabre, Loki]`, pilotShips `[{A,[Sabre]},{B,[Sabre]},{C,[Loki]}]` | `[{Sabre,2},{Loki,1}]` |
| `reportFleet` : ships `[Sabre]`, pilotShips `[]` | `[{Sabre,1}]` |
| `reportFleet` : statut `clear`, ships `[Sabre]` | `[]` |
| `systemFleet` : deux rapports K7-MDS à 0:42 (Sabre x2) et 3:00 (Sabre x1, Loki x1) | `[{Sabre,2,at 0:42},{Loki,1,at 3:00}]` (pas 3 Sabre) |
| `systemFleet` : hostile à 5 min puis `clear` à 1 min, même système | `[]` |
| `systemFleet` : hostile à 16 min | `[]` |
| `trackedShips` : Sabre à 4M-HGL (t−12:30) puis K7-MDS (t−0:42) | 1 type, `legs` = [4M-HGL `gapSeconds:null`, K7-MDS `gapSeconds:708`], `lastSystem` K7-MDS |
| `trackedShips` : Sabre à K7-MDS (t−9:00), (t−5:00), (t−1:00) | 1 étape, `firstAt` t−9:00, `lastAt` t−1:00 |
| `trackedShips` : Sabre K7-MDS, 4M-HGL, K7-MDS | 3 étapes (retour = nouvelle étape) |
| `trackedShips` : « Sabre » puis « sabre » | 1 type, affichage « sabre » si c'est le plus récent |
| `trackedShips` : sighting à 2 h 01 | exclu ; à 1 h 59 inclus |
| `trackedShips` : 12 déplacements | 10 étapes, les plus récentes |
| `trackedShips` : pilotes A puis B attachés au Sabre dans la même étape | `pilots: [A, B]` |
| `shipTrail` : 3 étapes | `order` 1, 2, 3 dans l'ordre |
| `IntelMapSvg` : présence `[Sabre 2, Loki 1, Heron 1]` à K7-MDS | texte « 2 Sabre, Loki +1 » |
| `IntelMapSvg` : trail dont un système non placé | pas d'erreur, badge pour les seuls systèmes placés |

## Cas limites

- Aucun rapport, ou aucun vaisseau : listes vides, carte et détail sans ajout ; jamais un 0 affiché pour un effectif inconnu.
- Rapport `hostile` sans vaisseau : ne crée ni type ni étape.
- Deux rapports à la même seconde dans deux systèmes : l'ordre d'entrée fait foi (tri stable).
- Un `clear` n'efface pas l'historique d'étapes (il retire seulement la présence, règle 3).
- Pilote rattaché à un type absent de `ships` : ignoré (le type vient de `ships`).
- Les données sont celles de l'onglet : rechargement = historique perdu (tampon du relais : 30 min) ; à dire dans « Limites connues ».

## Accès et fraîcheur

Aucune nouvelle donnée : uniquement les rapports déjà reçus par le navigateur (lecture locale des logs ou relais corporatif déjà scopé par corporation, `/corp/{corporationId}/intel`). Aucun endpoint, migration, scope ESI ni tâche planifiée ; rien n'est stocké ni envoyé au serveur. Fraîcheur : `nowMs` de `useNow`, fenêtres 15 min (présence) et 2 h (suivi).

## Tests existants touchés

Aucun modifié : `IntelMapSvg` et `IntelSystemDetail` gardent leur rendu quand les nouvelles props sont vides ou absentes.

## Câblage (note de l'architecte faite par le thread)

- Nouveau `frontend/src/intel/shipSightings.ts` (fonctions pures : `reportFleet`, `systemFleet`, `trackedShips`, `shipTrail`, constantes `SHIP_TRACKING_WINDOW_MS`, `MAX_SHIP_LEGS`), réutilise `activeHostiles` (`threats.ts`) et `ownShipsIn` / `unassignedShipsIn` (`pilotRows.ts`) sans les modifier.
- `composables/useIntelMapView.ts` : `trackedShips`, `fleetBySystem`, `selectedShipKey`, `trail` ; `IntelMap.vue` branche `IntelShipTracker`, `IntelMapSvg` et `IntelSystemDetail`.
- Compagnon : `useIntelCompanionView` expose les mêmes calculs ; `IntelCompanion.vue` (taille Détail) ajoute `IntelShipTracker` et passe `fleetBySystem` / `trail` à la carte compacte.
- Composants nouveaux : `components/intel/IntelShipTracker.vue` ; `IntelSystemDetail` reçoit la prop `fleet: ShipPresence[]`. Clés i18n FR et EN à ajouter par l'implémenteur.

## Hors périmètre

- Regroupement par classe (Frigate, Cruiser, HAC…) : `GET /intel/ships` ne donne que des noms ; la classe demanderait une extension serveur. « Type / classe » de l'issue est servi par le type. Décision notée au journal.
- Historique conservé après rechargement, alertes sur un type de vaisseau, suivi d'un pilote hors rapports, estimation d'effectifs au-delà du plancher (règle 2).
- Mercure, backend, SDE.

## Glossaire

Ajout : **Vaisseau suivi** (tracked ship) et **Étape** (leg), voir `docs/glossary.md`.

## Décisions (autonomie)

- Effectif = plancher tiré des pilotes rattachés (#2253), sinon 1, pour rester calculable sur un rapport relayé ; pas de changement de parseur ni de relais.
- Fenêtre de suivi 2 h (au-delà, une flotte qui réapparaît est un autre mouvement) ; présence sur la carte 15 min comme la menace.
- Pas de regroupement par classe (voir hors périmètre).
