# #1750 — Le simulateur planétaire compte les liens

Décision de Sylvain (2026-12-26), option A : liens comptés au niveau 5 et à 10 km ; le CPU et le réseau électrique des liens entrent dans `bestLayout` et `chainRowOf` ; aucun nouveau mode d'import P3 (le mode par palier le couvre, `auto` le choisit) ; ratios entre paliers ancrés sur le palier le plus haut. Les attendus numériques des fixtures PI changent en conséquence.

## Règles

- Le catalogue du planificateur porte `link` : type du groupe 1036 du SDE avec `cpu`, `pg`, `cpuPerKm`, `pgPerKm`, `cpuLevelModifier`, `pgLevelModifier` (attributs 49, 15, 1634, 1633, 1635, 1636). SDE vide : `link` est `null` ; SDE sans type de lien alors qu'il y a des planètes : erreur explicite (`PlanetaryLinkMissingFromSdeException`), attribut absent : `PlanetaryInstallationAttributeMissingException`.
- Charge d'un lien : `ceil((base + parKm × 10) × modificateur ^ 5)` pour le CPU et pour le réseau électrique (92 et 29 sur les valeurs actuelles).
- Une colonie porte un lien par usine plus `launchpads - 1` liens entre launchpads.
- `bestLayout(planète, installation, lien, volume, jours)` : usines = min(CPU, réseau, volume) avec `(CPU − launchpads × launchpad − (launchpads − 1) × lien) / (installation + lien)`.
- Chaîne entière : `fitsWithLaunchpads` ajoute `(usines par planète + launchpads − 1) × lien` au CPU et au réseau.
- Ratios ancrés : avec `n` planètes, le palier le plus haut compte `ceil(usines / n)` par planète et chaque palier plus bas `ceil(usines du palier × part)`, `part = (palier le plus haut par planète) / (usines du palier le plus haut)` ; le volume par planète suit la même part. `n` va de 1 au nombre d'usines du palier le plus haut : une chaîne qui ne tient pas sur ces planètes est `doesNotFit` et `auto` retombe sur le mode par palier.
- Catalogue sans lien (`null`) alors qu'une planète héberge un palier : erreur explicite, jamais une charge nulle.

## Hors périmètre

Pas de nouveau mode d'import, pas de niveau ni de longueur de lien réglables, aucun réglage supprimé.
