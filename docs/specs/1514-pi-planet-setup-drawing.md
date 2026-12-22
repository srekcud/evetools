# Spec #1514 : dessin simplifié de l'installation d'une planète dans le Planificateur PI

Mode nuit : validée en autonomie, décisions en bas. Circuit l. Front seul, aucune migration, aucun endpoint. S'appuie sur #1403 / #1452 (lignes de planètes `FactoryPlanetRow`, `ChainPlanetRow`, `ExtractionPlanetRow`). Pose le modèle d'**installation de planète** que #1515 (layout généré) réutilise : même topologie, #1515 ajoute produits, positions du jeu et routes.

## Contexte

Le tableau « Planètes nécessaires » dit « 2 launchpads + 13 installations » ou « P2 × 8, P3 × 3 » : le joueur doit imaginer ce qu'il construira. Un schéma très simplifié d'une planète type (extracteurs, usines, launchpad, liens) lui montre quoi poser avant d'ouvrir le jeu.

## Règles

1. Modèle pur `planetSetupOf(row)` dans `frontend/src/utils/planetarySetup.ts`, résultat `PlanetSetup = { nodes: SetupNode[], links: SetupLink[] }` ou `null` quand la ligne n'a pas de disposition connue (`layout` null, statut `unknownVolume` ou `doesNotFit`, rendement d'extraction inconnu n'empêche pas le dessin).
   - `SetupNode` : `{ id, kind: 'launchpad' | 'factory' | 'extractor', tier: 'P1' | FactoryTier | null }` ; les ids suivent l'ordre de création : launchpads d'abord, puis usines, puis extracteur.
   - `SetupLink` : `{ from, to }` (ids de nœuds).
2. Planète d'usines par tier (`FactoryPlanetRow`, statut `ok`) : `layout.launchpads` launchpads, puis `min(layout.factories, factoriesNeeded)` usines du tier (une planète pleine, ou l'unique planète partielle). Chaîne (`ChainPlanetRow`, statut `ok`) : `layout.launchpads` launchpads, puis `factoriesPerPlanet[tier]` usines par tier, dans l'ordre `P2`, `P3`, `P4`. Les `planets` de la ligne ne multiplient rien : le schéma montre une planète, le titre dit « × N planètes ».
3. Planète d'extraction (`ExtractionPlanetRow`) : un launchpad, un nœud `extractor` (le nombre de têtes se règle en jeu, non calculé par l'app), et `ceil(p1Factories / planets)` usines P1 par planète quand `planets` est connu, sinon `p1Factories` ; ces usines portent `tier: 'P1'`.
4. Liens (topologie commune avec #1515) : les launchpads sont reliés en chaîne (`i` → `i+1`) ; chaque usine est reliée à un launchpad, répartition au plus égale dans l'ordre des launchpads (usine `j` → launchpad `j mod k`) ; l'extracteur est relié au premier launchpad.
5. Dessin : composant `PiPlanetSetupDrawing.vue` (SVG, sans dépendance), calcul des positions dans une fonction pure `setupPositions(setup)` : launchpads au centre (en ligne s'il y en a plusieurs), usines sur des anneaux concentriques (8 sur le premier, +8 par anneau suivant), extracteur sur le bord haut. Une usine est un cercle teinté par tier (`TIER_CONFIG`), un launchpad un carré, un extracteur un losange ; les liens sont des lignes ; légende des symboles sous le dessin.
6. Écran : dans chaque ligne de `PiPlannerPlanets.vue` dont `planetSetupOf` n'est pas `null`, un bouton « Voir l'installation » (`data-testid="planets-setup-toggle"`, `aria-expanded`) déplie sous la ligne le dessin (`data-testid="planets-setup"`) et une phrase « Une planète sur N : k launchpads, f usines ». Replié par défaut, un seul dépliage à la fois n'est pas imposé. Ligne sans disposition : pas de bouton, la raison déjà affichée dans la colonne de disposition reste la seule explication.
7. Accessibilité : `<svg role="img">` avec un `aria-label` résumé (nombres de launchpads, usines par tier, extracteur), pas de texte seul en couleur (la forme porte le rôle). Responsive : `viewBox` fixe, largeur 100 %.
8. i18n FR et EN (`pi.planner.planets.setup.*`).

## Exemples chiffrés (futurs tests rouges)

Fixture `planetaryPlannerFixtures.ts`, `PLANET_TYPES`, `daysBetweenRounds` 4.

| # | Entrée | Attendu |
|---|---|---|
| S1 | ligne P2, `layout` 1 launchpad + 13 usines, besoin 26 | 14 nœuds (1 `launchpad`, 13 `factory` P2), 13 liens usine → launchpad |
| S2 | même ligne, besoin 5 | 1 launchpad + 5 usines (planète partielle) |
| S3 | 2 launchpads, 9 usines | usines réparties 5 / 4 (liens vers launchpad 0 : 5, vers 1 : 4) + 1 lien launchpad 0 → 1 |
| S4 | chaîne P2 × 8, P3 × 3, 1 launchpad | 8 usines P2 puis 3 usines P3, 11 liens usine → launchpad |
| S5 | extraction, `p1Factories` 10, `planets` 4 | 1 launchpad, 1 extracteur, 3 usines P1 (`ceil(10/4)`), liens : 3 + extracteur |
| S6 | ligne `doesNotFit` ou `unknownVolume` | `planetSetupOf` renvoie `null`, pas de bouton |
| S7 | `setupPositions` | une position par nœud, deux nœuds jamais confondus, 8 usines sur le premier anneau |
| S8 | écran : clic sur le bouton | `planets-setup` apparaît avec autant de `[data-kind="factory"]` que le modèle, `aria-expanded` passe à `true`, second clic le replie |

## Cas limites

Noms longs sans effet (aucun nom dans le dessin). Plus de 40 usines (planète pleine d'un petit type) : anneaux supplémentaires, `viewBox` calculé sur le dernier anneau. Plan modifié pendant le dépliage : le dessin suit le plan en direct.

## Accès et fraîcheur

Aucune donnée en plus de #1403 : dessin dérivé du plan en mémoire, aucun appel.

## Tests existants touchés

Aucun prévu. À vérifier en phase rouge : comptes de boutons ou de `data-testid` des lignes de `PiPlannerPlanets` (`piPlannerPlanets*.spec.ts`).

## Hors périmètre

Produit par usine (#1515), placement du jeu, routes, nombre de têtes d'extraction, dessin d'une planète précise du compte, export image.

## Décisions (mode nuit, 2026-12-22)

Dessin par ligne de planètes du tableau « Planètes nécessaires » (pas par produit : une ligne regroupe plusieurs produits d'un tier) ; une planète représentative ; extraction dessinée avec un extracteur sans nombre de têtes ; topologie des liens fixée ici pour #1515.
