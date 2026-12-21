# Spec — Précharger les projets actifs pendant l'écran d'ouverture (#1500)

## Contexte

Décisions de Sylvain (2026-12-21, commentaire de l'issue) : front seulement, aucun changement serveur. Pendant l'écran d'ouverture de #1496, les projets actifs sont lus et gardés dans le store pour que passer de l'un à l'autre dans le compagnon soit instantané. Interrupteur « Précharger les projets actifs » sous le réglage de #1496, effectif seulement si la politique n'est pas « jamais ». Les projets actifs forment leur propre section de l'écran (maquette, onglet « #1496 · #1500 Ouverture », section « Projets actifs »).

Aujourd'hui `useGroupCompanionStore.open(id)` vide l'état puis relit une dizaine d'endpoints (`/industry/projects/{id}`, `/bom`, `/chain`, `/cockpit`, `/place-actions`, `/station-transfers`, `/transport-legs`, `/intermediate-stock-proposal` si le statut du membre est `accepted`, `/members` pour un admin ; `/me/characters/locations` et `/industry/projects` ne dépendent pas du projet) : c'est ce qui rend le changement de projet lent.

## Règles

- **P1.** Un projet actif est un élément de `GET /industry/projects` dont `status` n'est pas `completed` (même filtre que `projectChoices` du compagnon).
- **P2.** Interrupteur « Précharger les projets actifs » (FR « Précharger les projets actifs », EN « Preload active projects ») dans le bloc de réglage de #1496, sous les trois choix, avec une phrase d'aide. Préférence gardée dans le navigateur (`localStorage`, lecture et écriture protégées par try/catch, absente = désactivé). Quand la politique est `never`, l'interrupteur est affiché désactivé avec une phrase qui dit qu'il ne s'applique que si l'actualisation à l'ouverture est activée ; sa valeur est conservée.
- **P3.** Quand l'écran d'ouverture s'affiche (`applies: true`) et que l'interrupteur est actif, le store d'ouverture lit en parallèle des syncs la liste des projets actifs puis, pour chacun, l'instantané du projet (mêmes lectures que `open`, sauf `/me/characters/locations`, lu une fois pour tous). Aucune requête quand l'écran ne s'affiche pas ou que l'interrupteur est éteint.
- **P4.** L'écran affiche une section « Projets actifs » sous les syncs : une ligne par projet (nom d'affichage du projet comme `projectDisplayNameOf`), état en attente / en cours / chargé / échec. Un projet en échec n'arrête rien ; la section est absente si l'interrupteur est éteint, et vide de lignes (message « aucun projet actif ») si la liste est vide. La liste elle-même en échec : une ligne d'échec « Projets actifs ». L'écran se ferme quand les syncs et les projets sont terminés, ou par « Continuer sans attendre », ou après le délai de 120 s (lignes de projet restantes : sans réponse).
- **P5.** Les instantanés sont gardés dans un store dédié (`stores/group-industry/projectPreload.ts`), un par identifiant de projet. `useGroupCompanionStore.open(id)` : s'il existe un instantané, l'état affiché est rempli immédiatement depuis lui, puis les lectures habituelles se lancent en arrière-plan et remplacent l'état à leur arrivée (comportement actuel inchangé sans instantané). `switchProject` en profite.
- **P6.** Un événement Mercure du projet ou une relecture de `open` met l'instantané à jour (l'instantané du projet ouvert est réécrit avec les nouvelles données) ; aucun instantané n'est servi s'il a plus de 10 minutes (constante nommée).
- **P7.** Une lecture d'instantané en échec ne laisse aucun instantané partiel : le projet n'a pas d'instantané et s'ouvre comme aujourd'hui.

## Tests attendus

- Store de préchargement : lecture de la liste, filtre des projets terminés, un instantané par projet avec les huit lectures, échec d'un projet sans instantané partiel, instantané périmé non servi.
- Companion : `open` avec instantané remplit l'état avant la fin des lectures réseau puis les remplace ; sans instantané, comportement actuel.
- Store d'ouverture : interrupteur éteint = aucune requête de projet ; allumé et `applies:true` = lignes de projets avec leurs états ; `applies:false` = aucune requête ; échec d'un projet n'empêche pas la fermeture.
- Composant écran : section « Projets actifs », message liste vide, ligne en échec. Réglage : interrupteur actif/inactif, désactivé quand la politique est `never`, persistance.

## Hors périmètre

Aucun changement serveur ; pas de cache disque ; pas de préchargement hors de l'écran d'ouverture ; pas de mise en cache des autres modules.
