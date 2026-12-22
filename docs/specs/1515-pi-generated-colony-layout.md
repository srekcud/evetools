# Spec #1515 : générer un layout de colonie depuis le Planificateur PI

Cadrée avec Sylvain le 2026-12-22 (planètes d'usines seules, résultat dans « Mes layouts » par l'import existant, type de planète choisi à la génération), puis révisée en mode nuit le même jour après vérification des points À CONFIRMER (voir Décisions et Blocages du journal). Circuit l. Empilée sur #1514 (`docs/specs/1514-pi-planet-setup-drawing.md`) : elle réutilise `planetSetupOf` (nœuds et liens). S'appuie sur #933 (format du template du jeu, import, résumé, Mes layouts) et #1403 / #1452. Aucune migration, aucun nouvel endpoint : le layout passe par `POST /planetary/layouts` ; `GET /planetary/planner` gagne des identifiants de type (règle 1).

## Contexte

Le Planificateur dit combien de planètes d'usines installer et combien d'usines et de launchpads mettre sur chacune, mais le joueur pose chaque bâtiment à la main. Le jeu importe des templates de colonie (format de #933) ; l'app sait déjà les valider, les résumer et les réexporter.

## Règles

Données (back, `PlanetaryPlanetTypeCatalog`) :
1. Chaque élément de `planetTypes` gagne `typeId` (type de planète du groupe SDE 7, nommé `Planet (<nom>)` ; si deux types portent le même nom, le plus petit typeId), `launchpad.typeId`, et un `typeId` dans chaque installation non nulle de `facilities`. Un type de planète sans type du groupe 7 lève une erreur explicite (jamais d'identifiant par défaut). Le front (`PlannerPlanetType`) et les fixtures suivent.

Périmètre :
2. Seules les planètes d'usines du plan génèrent un layout : lignes `FactoryPlanetRow` et `ChainPlanetRow` de statut `ok`. Pas pour l'extraction (le placement des ECU dépend des ressources de la planète, que l'app ne lit pas).
3. Un bouton « Créer le layout » par ligne éligible du tableau des planètes (à côté du dessin de #1514). Il ouvre un choix du type de planète parmi les types d'hébergement de la ligne (`row.planetTypes`, dernier choix mémorisé dans le navigateur sous try/catch, ignoré s'il n'est pas dans la liste), puis crée le layout.

Contenu du template (`frontend/src/utils/planetaryLayoutGenerator.ts`, fonction pure) :
4. Le layout décrit UNE planète de la ligne : celle de #1514 (`planetSetupOf`). Clés : `CmdCtrLv` 5 (hypothèse du planificateur, #1403), `Pln` = `typeId` du type choisi, `Diam` = `REFERENCE_DIAMETER`, `Cmt` = nom généré `<produits> · <tiers> · <n> usines` rogné à 100 caractères.
5. Pins : launchpads (`T` = `launchpad.typeId`, `S` null) puis usines (`T` = `typeId` de l'installation du tier, `S` = typeId du produit). Produits par usine : les nœuds actifs du plan (`TreeNode`, `factories` non null) du tier de la ligne ; les `f` usines de la planète sont réparties entre ces produits à proportion de leurs usines fractionnaires, plus grand reste, chaque produit à au moins une usine quand `f` le permet, ordre du catalogue à égalité. Les tiers d'une ligne chaîne se traitent un par un avec `factoriesPerPlanet[tier]`.
6. Liens : ceux du modèle de #1514 (launchpads en chaîne, chaque usine reliée à son launchpad), indices base 1, `Lv` 0.
7. Routes (une quantité `Q` = quantité du schéma SDE par cycle) : pour chaque usine, une route launchpad → usine par entrée du schéma (`T` = typeId de l'entrée), une route usine → launchpad pour la sortie. Dans une chaîne, une entrée fabriquée sur la planète part du launchpad de son producteur et rejoint l'usine consommatrice en suivant la chaîne de launchpads (`P` = launchpad producteur, launchpads intermédiaires, launchpad de la consommatrice, usine) ; jamais de route usine → usine. Une route de plus de 7 pins est refusée (le jeu l'abandonne en silence, source : forum EVE, post PI Nexus) : erreur explicite du générateur.
8. Placement : launchpads au centre sur une ligne, usines sur des anneaux autour, `La`/`Lo` en radians autour de l'équateur, écart entre deux bâtiments au moins `MIN_BUILDING_SPACING_RADIANS`. `REFERENCE_DIAMETER` et `MIN_BUILDING_SPACING_RADIANS` sont des constantes nommées uniques du fichier, NON VÉRIFIÉES en jeu (voir Blocages) : le SDE importé ne contient aucun rayon de planète et le comportement d'import du jeu n'est documenté nulle part.

Enregistrement :
9. Le JSON est envoyé à `importLayout` du store `planetaryLayouts` (même validation, plafond de 100). Succès : message avec lien vers l'onglet Layouts. Erreurs : listées sous le bouton, rien n'est créé (une erreur de validation ici est un bug du générateur).
10. Charge `{cpu, powergrid}` du résumé du layout créé (`summary.load`, liens exclus) comparée aux limites du command center du type choisi (`planetType.commandCenter`) : dépassement signalé sous le bouton, sans bloquer ; `load` null : rien n'est affirmé.

## Exemples chiffrés (futurs tests rouges)

Schéma Coolant vérifié sur le SDE (schéma 66) : Electrolytes (2390) × 40 + Water (3645) × 40 → Coolant (9832) × 5. Les quantités viennent de la fixture du test.

| # | Ligne | Attendu |
|---|---|---|
| G1 | P2 Coolant, 1 launchpad, 10 usines | 11 pins (1 launchpad, 10 usines `S` = Coolant), 10 liens, 30 routes : par usine Electrolytes 40 et Water 40 vers l'usine, Coolant 5 vers le launchpad |
| G2 | P2, 2 launchpads, 9 usines | 5 / 4 usines par launchpad, 9 + 1 liens |
| G3 | Chaîne P2 → P3, 1 launchpad | route P2 usine → launchpad puis launchpad → usine P3, aucune route usine → usine |
| G3b | Chaîne, 2 launchpads, P2 sur 0 et P3 sur 1 | route du P2 `[lp0, lp1, usineP3]` |
| G4 | Ligne d'extraction | pas de bouton |
| G5 | Type Barren choisi | `Pln` = typeId Barren, choix mémorisé pour la prochaine ligne |
| G6 | Plafond de 100 layouts | erreur de plafond affichée, rien d'ajouté |
| G7 | Layout généré de G1 à G3 | accepté par la validation de #933 (test back sur le JSON généré par une fixture) |
| G8 | Deux produits P2 (3,5 et 1,5 usines fractionnaires), 5 usines | 4 / 1 usines (plus grand reste, au moins une chacun) |
| G9 | Charge au-dessus de la limite CPU | avertissement, layout créé |

## Cas limites

Ligne sans schéma au catalogue pour un produit (bouton désactivé, raison affichée) ; `layout` null (pas de bouton) ; plus de 200 pins (refusé par #933, impossible sous le command center 5) ; stockage local refusé (choix non mémorisé, aucune erreur) ; deux types de planète au même nom dans le SDE (règle 1).

## Accès et fraîcheur

Aucun identifiant reçu en plus de #933 : layout créé pour l'utilisateur connecté. Données SDE seules.

## Tests existants touchés

`PlanetaryPlanetTypeCatalogTest`, `PlanetaryPlannerCatalogTest`, `PlanetaryPlannerApiTest` (forme de `planetTypes`) et `planetaryPlannerFixtures.ts` : ajout de `typeId`, aucune assertion retirée.

## Hors périmètre

Planètes d'extraction et ECU, storage facility, placement selon le coût réel des liens, mise à jour d'un layout quand le plan change, avertissement sur la carte du layout (la charge est signalée sous le bouton), débit des liens (1 250 m³/h au niveau 0).

## Décisions (mode nuit, 2026-12-22)

Une planète par layout (celle de #1514), produits répartis au plus grand reste ; typeId ajoutés au catalogue back (la seule source) ; `Diam` et écart en constantes isolées non vérifiées, livrées avec l'avertissement du texte du bouton.

## Glossaire

Ajout : **Layout généré** (Generated colony layout).
