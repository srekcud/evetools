# #1667 - Intel : sauts par stargates et ponts Ansiblex de l'utilisateur

## Règles
1. `UserJumpDistances::routeBetween(User, from, to)` renvoie un `JumpRoute` (`jumps`, `throughAnsiblexGate`) ou `null` quand aucun chemin n'existe.
2. Le graphe est celui des stargates (SDE) plus les ponts Ansiblex actifs de l'alliance du personnage principal de l'utilisateur, ponts bidirectionnels, un pont compte pour un saut.
3. Un pont dont `lastSeenAt` date de plus de 7 jours est ignoré (même seuil que la désactivation par la sync, `TriggerAnsiblexSyncHandler`). Décision prise en autonomie, le [TO CONFIRM] de l'issue reste à valider.
4. `throughAnsiblexGate` vaut `true` seulement quand le chemin avec ponts est strictement plus court que le chemin par stargates seuls (ou que celui-ci n'existe pas). À égalité, le chemin par stargates est retenu : `false`.
5. Utilisateur sans alliance (ou sans personnage principal) : aucun pont, stargates seuls. Un pont d'une autre alliance n'est jamais utilisé. Décision #1664 : le graphe est limité à l'alliance.
6. Même système : 0 saut, `throughAnsiblexGate` `false`.
7. `JumpDistances` et `SdeJumpDistances` gardent leur comportement (stargates seuls).
8. `AnsiblexJumpGateRepository::getAdjacencyList()` accepte un filtre optionnel de fraîcheur (`seenSince`) ; sans lui, comportement inchangé.

## Exemples
Stargates A-B-C-D, pont A-D de l'alliance de l'utilisateur : A vers D = 1 saut, par pont ; sans pont = 3 sauts, `false`.
Pont A-C : A vers C = 1 (pont) ; A vers B = 1 (stargate, `false`).
Pont B-D à côté de A-B-C-D : A vers D = 2 par pont ; D vers A = 2 par pont.

## Hors périmètre
Itinéraire détaillé, écran, endpoint, détection des ponts d'une corporation sans alliance.
