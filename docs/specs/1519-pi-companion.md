# Spec #1519 : compagnon PI (transferts et chargement des launchpads)

Mode jour, cadrée avec Sylvain le 2026-12-22. Maquette validée par Sylvain le 2026-12-22 : `docs/design/mockups/pi-companion.html`. Front seul : aucune ressource API, aucune migration. Circuit l.

## Contexte

Retour testeur (V0.34) : pendant un passage en jeu, le joueur est sur son personnage principal, donne le stock à ses autres personnages, puis charge chaque launchpad. L'onglet Approvisionnement calcule déjà le **remplissage équilibré de launchpad** (#1388, #1497, #1498), le **transfert depuis le stock** et les **détenteurs du stock** (#1460) et les sorties à ramasser (#1389), mais sur une page longue et sans dire qui donne à qui. Le compagnon reprend ces données dans une fenêtre détachée, comme les compagnons projet et minage.

## Règles

Fenêtre :
1. Même forme que le compagnon projet (#1171) : `useDetachedWindow` (Document Picture-in-Picture, repli popup), tailles barre et colonne de `companionWindowSize.ts`, bascule barre/colonne. Ouverte par un bouton « Compagnon » de l'onglet Approvisionnement.
2. `CompanionOwner` gagne `pi`. Ouvrir un compagnon en PiP ferme celui d'un autre propriétaire, quel qu'il soit, avec le toast existant (`companionWindow.replaced.<owner>`, clé `pi` ajoutée). `otherOf` à deux valeurs devient « tout autre propriétaire tenu ».
3. Données : celles de l'onglet (stores `planetarySupply`, `planetarySupplyHolders`, `planetaryPendingStock`), relues à l'ouverture et à la fin d'une sync `planetary` (topic Mercure `/user/{userId}/sync/planetary` existant). Aucun recalcul de ce que le back fournit.

Durée et pas partagés :
4. La durée de remplissage (« Je repasse dans (jours) ») et le pas d'arrondi passent du composant `PiSupplyTab.vue` au store `planetarySupply`, mémorisés dans le navigateur (clé `piSupplyRefill`, lecture et écriture sous try/catch ; valeur absente ou invalide → `DEFAULT_SUPPLY_DAYS`, `NO_ROUNDING_STEP`). L'onglet et le compagnon lisent et écrivent les mêmes valeurs ; le compagnon les rappelle en en-tête, sans champ.

Onglet Transferts :
5. **Affectation d'un transfert** (nouveau terme), fonction pure `assignStockTransfers(plan)` sur le `StockTransferPlan` de `planStockTransfers` : pour chaque type, les détenteurs connus dans l'ordre existant (disponible décroissant, puis nom) couvrent les destinataires triés par nom ; un destinataire est servi par le premier détenteur qui a du reste, puis le suivant (une ligne par couple donneur → receveur). Le reste non couvert devient une ligne **manque** sans donneur.
6. Transfert d'un destinataire inconnu : ligne « inconnu » (jamais 0), sans affectation. Détenteur aux assets inconnus : ignoré pour l'affectation, signalé avec sa raison ; le manque du type est alors inconnu (règle 10 de #1460).
7. Affichage groupé par donneur (donneurs triés par quantité totale donnée décroissante, puis nom), puis receveur par nom, puis type par nom : icône, type, quantité, m³ (quantité × `volumePerUnit`, inconnu si le volume l'est). Lignes de manque en fin de liste, en ambre. Une case « donné » par ligne.

Onglet Chargement :
8. Puces des personnages ayant un launchpad alimenté (triés par nom, choix mémorisé) ; pour le personnage choisi, ses planètes par nom (repliables), puis ses launchpads.
9. Carte de launchpad : lignes du remplissage (type par nom, quantité arrondie, m³), jauge « volume après le plein / capacité », « Autonomie après le plein », bouton « Copier en multibuy » (`multibuyText`, lignes à quantité > 0 et nom connu), case « chargé » qui grise la carte. Remplissage inconnu : « inconnu » partout, sans copie.
10. Sous-bloc « À ramasser » de la carte : les sorties en attente (`pendingOutputs`) de la même colonie (`colonyId`), type, quantité, m³ ; quantité inconnue écrite « inconnu ». Absent si la colonie n'a rien en attente.

Coches et compteurs :
11. Coches dans le navigateur (clé `piCompanionChecks`, try/catch). Clé d'une coche de transfert : donneur, receveur, type, quantité ; d'un launchpad : `pinId` et ses quantités. Une quantité qui change (durée, pas, données) rend la coche caduque ; les coches caduques sont oubliées à la lecture. Stockage refusé : coches non mémorisées, aucune erreur.
12. Compteurs d'onglet : transferts non cochés, launchpads non chargés. Pied : « N / M launchpads chargés · N / M transferts donnés ». Barre : ces deux compteurs, m³ restant à charger (launchpads non cochés, inconnu si un volume l'est), bouton Colonne.

## Exemples chiffrés (futurs tests rouges)

Données de E1 (#1460) : volume 0,75 m³. Hold tient X 3 000, Y 100 ; Alpha a besoin de X 900, Y 500 ; Bravo de X 400.

| # | Entrée | Attendu |
|---|---|---|
| A1 | E1 | Hold → Alpha X 900 (675 m³) ; Hold → Alpha Y 100 (75 m³) ; Hold → Bravo X 400 (300 m³) ; manque Alpha Y 400 |
| A2 | Hold X 1 000, Carl X 500 ; Alpha X 900, Bravo X 400 | Hold → Alpha X 900 ; Hold → Bravo X 100 ; Carl → Bravo X 300 ; aucun manque |
| A3 | E1, Bravo `assets_never_read` | Bravo : transfert inconnu, aucune ligne affectée ; Hold → Alpha inchangé ; manques inconnus |
| A4 | E1, Hold `missing_assets_scope` | aucune affectation, lignes de manque à quantité inconnue, Hold signalé avec sa raison |
| A5 | E1, ligne Hold → Alpha X 900 cochée, puis durée 4 → 5 j (X passe à 1 200) | la coche disparaît, compteur Transferts recalculé |
| A6 | Launchpad vide de 10 000 m³ : X 13 000 et Y 13 000 à 0,38 m³ l'unité | carte 9 880 / 10 000 m³, copie `X\t13000` puis `Y\t13000` |
| A7 | Colonie avec sortie en attente Z 2 400 (0,75 m³) | « À ramasser » Z 2 400, 1 800 m³ |
| A8 | Stockage local refusé | coches fonctionnent dans la session, rien n'est mémorisé, aucune erreur |
| A9 | `piSupplyRefill` = `{days: 0}` | durée 4, pas aucun |

## Cas limites

Aucun launchpad alimenté (message vide existant), lieu d'origine non réglé (Transferts : message et lien vers les réglages du Stock, Chargement disponible), nom de type inconnu (exclu de la copie, signalé), personnage sans planète choisie (premier par nom), fenêtre fermée puis rouverte (coches conservées), noms longs tronqués avec infobulle.

## Accès et fraîcheur

Aucun identifiant reçu du client, aucune donnée de corporation : mêmes endpoints que l'onglet, scopés à l'utilisateur connecté. Fraîcheur inchangée : âge de la donnée PI et assets périmés (> 24 h) signalés comme dans l'onglet.

## Tests existants touchés

- `companionWindowOwner.spec.ts` : passage de deux à trois propriétaires.
- `PiSupplyTab.spec.ts`, `piSupplyRounding.spec.ts`, `piSupplyStockTransfer.spec.ts` : durée et pas lus dans le store (Pinia de test), sans changer d'assertion.

## Contrat (thread de nuit, 2026-12-22)

Fonctions pures dans `utils/planetaryCompanion.ts` (aucune modification de `utils/planetarySupply.ts`, en parallèle avec le thread pi-supply) :
- `assignStockTransfers(plan)` → `{ donors, shortfalls, unknownRecipients, unknownHolders }`. `donors[]` : `{ characterId, characterName, totalQuantity, totalM3, recipients[] }` (ordre de la règle 7), `recipients[]` : `{ characterId, characterName, totalM3, lines[] }`, `lines[]` : `{ checkKey, typeId, typeName, quantity, volumeM3 }`. `shortfalls[]` : `{ typeId, typeName, recipientId, recipientName, quantity, volumeM3 }`, quantité et m³ `null` quand le manque est inconnu (règles 6, 10 de #1460), triés par receveur puis type. `unknownRecipients[]` : `{ characterId, characterName }`. `unknownHolders[]` : `{ characterId, characterName, reason }`.
- `buildLoadingPlan({ launchpads, days, roundingStep, pendingOutputs })` → `LoadingCharacter[]` : `{ characterId, characterName, planets[] }`, `planets[]` : `{ colonyId, planetId, planetName, cards[] }` (par nom, cartes par `pinId`), `cards[]` : `{ checkKey, pinId, launchpadTypeName, status, lines[], bringM3, fillVolumeM3, capacityM3, autonomyDays, limited, copyLines[], unnamedTypeIds[], pickups[] }`. `lines[]` : `{ typeId, typeName, quantity, volumeM3 }` (type par nom), `pickups[]` : `{ typeId, typeName, quantity, volumeM3 }` (quantité et m³ `null` si inconnus), portés par la première carte (plus petit `pinId`) de la colonie. Version non optimisée du remplissage (le réglage « optimiser » reste local à l'onglet).
- `summarizeCompanion(assignment, characters, checkedKeys)` → `{ transfersTotal, transfersDone, launchpadsTotal, launchpadsLoaded, remainingM3, unknownLaunchpadCount }` : `remainingM3` = somme de `bringM3` des launchpads connus non cochés ; les launchpads inconnus sont comptés à part (maquette, qui prime sur « inconnu » de la règle 12) mais restent dans `launchpadsTotal`. `allCheckKeys(assignment, characters)` → toutes les clés valides.

Stores : `planetarySupply` gagne `daysInput` (texte ou nombre, comme le champ) et `roundingStep` ; `usePiCompanionChecksStore` (`planetaryCompanionChecks.ts`) : `isChecked(key)`, `toggle(key)`, `retain(validKeys)`, `checkedKeys`, stockage `piCompanionChecks` (tableau JSON de clés) ; `usePiCompanionStore` (`piCompanion.ts`) : `isOpen`, `open()`, `close()`, `selectedCharacterId` (mémorisé sous `piCompanionCharacter`). `retain` n'est appelé qu'une fois les deux jeux de données chargés (jamais sur données vides). Un `pickup` dont le `colonyId` est `null` n'existe pas.

Composants : `PiCompanion.vue` (props `size: 'bar' | 'column'`, événement `toggle-size`, lit les stores) et `PiCompanionHost.vue` (monté dans `App.vue` comme les autres hôtes, ouvre la fenêtre via `useDetachedWindow('pi')`). `data-testid` : `pi-companion`, `pi-companion-refill`, `pi-companion-tab-transfers`, `pi-companion-tab-loading`, `pi-companion-count-transfers`, `pi-companion-count-loading`, `pi-companion-footer`, `pi-companion-transfer`, `pi-companion-transfer-check`, `pi-companion-shortfall`, `pi-companion-card`, `pi-companion-card-check`, `pi-companion-copy`, `pi-companion-pickup`, `pi-companion-bar`, `pi-companion-size-toggle`. Bouton de l'onglet : `pi-supply-companion`. Textes en `piCompanion.*` (fr et en).

## Hors périmètre

Contrats ou courriers entre personnages, ordre de passage entre planètes, coches partagées entre appareils, sync d'assets depuis le compagnon, chargement des usines d'un plan non installé.

## Décisions (Sylvain, 2026-12-22)

Fenêtre détachée comme les autres compagnons ; affectation donneur → receveur ; coches locales ; durée et pas partagés et mémorisés ; Chargement avec volume, autonomie, À ramasser et copie multibuy.

## Glossaire

Ajout : **Affectation d'un transfert** (Transfer assignment), **Compagnon PI** (PI companion).
