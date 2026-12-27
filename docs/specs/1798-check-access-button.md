# #1798 — « Vérifier l'accès » sur les stations d'un projet

Circuit `m`, mode nuit. **Front seulement** : l'endpoint existe (`POST /industry/projects/{projectId}/structure-access/refresh`, 202, propriétaire ou admin, délai de 5 minutes, message `RefreshProjectStructureAccess`, fin publiée sur le topic du projet comme `structure_access_changed`). Décision de Sylvain (2026-12-27) : option (a), un bouton, ni tâche planifiée ni dispatch automatique.

## Contexte

Aucun écran n'appelle l'endpoint : les structures sans job passé restent « Access unknown » (À faire) sans moyen de les vérifier. La sonde coûte du budget d'erreurs ESI, donc elle ne part que sur demande.

## Règles

R1. Dans la colonne « À faire du projet » (page projet, `ProjectFlowActions`), l'en-tête d'un lieu affiche un bouton « Vérifier l'accès » quand le lieu est une station, que le lecteur est propriétaire ou admin du projet (`isOwnerOrAdmin`) et qu'au moins une action du lieu a `access === 'unknown'`. Jamais sur la page À faire multi-projets, jamais pour un autre rôle.

R2. Style du bouton : celui des boutons voisins de l'en-tête (multibuy), aucune refonte.

R3. Un clic appelle l'endpoint du projet (POST sans corps). Pendant l'appel, le bouton est désactivé (« Vérification… »). Après la réponse 202, il reste désactivé avec « Vérification en attente » jusqu'à l'événement Mercure `structure_access_changed` du projet.

R4. À la réception de `structure_access_changed`, l'état revient à repos et les actions du projet sont relues (`placeActions`) : les lignes dont l'accès est résolu perdent leur badge, le bouton disparaît s'il ne reste aucun accès inconnu. Avant, l'événement ne relisait rien (`flowReadsFor` renvoyait `[]`).

R5. Échec : une réponse 429 (délai de 5 minutes) affiche « Déjà demandée il y a moins de 5 minutes » ; toute autre erreur affiche « Vérification impossible » ; dans les deux cas le bouton redevient actif. Aucune erreur silencieuse.

## Exemples

| Situation | Bouton |
|---|---|
| propriétaire, station, 1 action « Access unknown » | visible |
| propriétaire, station, toutes les actions accordées | absent |
| membre simple, accès inconnu | absent |
| lieu « Anywhere » ou inconnu | absent |
| page À faire multi-projets | absent |
| clic, 202 reçu, pas encore d'événement | désactivé, « Vérification en attente » |
| événement `structure_access_changed` | bouton réactivé, actions relues |

## Hors périmètre

La sonde elle-même, le délai, le plafond de 20 sondes, un message d'aide sur le badge « Access unknown », la page À faire globale (écrit dans des projets non administrés).

## Décisions

D1. Le bouton est par lieu dans l'interface mais la vérification porte sur tout le projet (l'endpoint n'a pas de paramètre de station) : un clic vérifie toutes les stations du plan.
D2. Un 429 de délai passe par `apiRequest`, qui pose aussi le verrou de débit ESI du front pendant 60 s ; non traité ici.
