# #1912 ESI factice en dev pour le compte de démo

## Contexte
`app:demo:seed` (#1911) crée des personnages fictifs avec des jetons factices. Les écrans qui lisent l'ESI à l'ouverture affichent « inconnu » et ne peuvent pas être filmés.

## Règles
- R1. Le faux ESI se place au niveau du transport HTTP donné à `EsiClient`. `EsiClient` (cache, 420, 429, budgets) n'est pas modifié.
- R2. Il n'est câblé que dans `when@dev`. Les conteneurs `prod` et `test` ne le connaissent pas. Un test compile le conteneur `prod` et vérifie que `EsiClient` reçoit le client réel.
- R3. Interrupteur : variable `DEMO_FAKE_ESI`, absente ou `0` par défaut. Éteint : tout part au client réel.
- R4. Allumé, une requête est « de démo » si son en-tête `Authorization` porte le jeton factice posé par `DemoAccounts`. Toute autre requête (autre jeton, ou sans jeton : prix, historique, noms) part au client réel sans changement.
- R5. Une requête de démo ne sort jamais vers le réseau. Route connue : réponse 200 tirée d'un fixture versionné. Route inconnue ou méthode non prévue : 404, journalisée.
- R6. Un identifiant de l'URL qui n'appartient pas au casting (personnage, corporation, structure de démo) donne 404.
- R7. Les dates des fixtures sont relatives à l'instant de la requête, pour rester plausibles quel que soit le jour du tournage.
- R8. Les fixtures sont des fichiers JSON versionnés, un par route, avec une clé par personnage quand la réponse diffère.

- R9. Le seed crée ce sans quoi deux écrans ne lisent jamais l'ESI : une configuration de structure d'industrie du propriétaire (complexe d'ingénierie `azbel`, par défaut, corporation de démo, `locationId` = `DemoCast::ASSEMBLY_STRUCTURE_ID` = 2 147 300 002) et une `CorpAssetVisibility` de la corporation de démo configurée par le propriétaire (divisions 1 à 3 visibles). `--clear` supprime les deux. La route `structures` sert aussi cette troisième structure.

## Routes servies
| Route | Réponse | Écran |
|---|---|---|
| `GET /characters/{id}/wallet/` | solde positif, différent par personnage | Dashboard, Characters |
| `GET /characters/{id}/skillqueue/` | 2 compétences ou plus, la première finit dans le futur | Dashboard, Characters |
| `GET /characters/{id}/location/`, `/online/` | système de démo, en ligne pour le premier, hors ligne pour un autre | Characters |
| `GET /characters/{id}/contracts/` | pour le personnage principal : des `item_exchange` en cours, un `item_exchange` terminé et émis par lui sur un produit d'un projet de démo, un `courier` en cours ; liste vide pour les autres | Contracts, projet |
| `GET /characters/{id}/contracts/{contractId}/items/` | objets du contrat ; 404 si le contrat n'est pas le sien | Contracts, projet |
| `GET /characters/{id}/roles/` | `Director` pour le premier personnage, liste vide sinon | rôles de corporation |
| `GET /corporations/{corpId}/structures/` | les structures de démo, carburant à échéance future | santé des structures |
| `GET /corporations/{corpId}/divisions/` | noms des divisions hangar | visibilité des assets corpo |

La note de câblage peut ajouter une route qu'un de ces écrans appelle aussi.

## Exemples (ce sont les tests)
| # | Interrupteur | Requête | Attendu |
|---|---|---|---|
| E1 | allumé | wallet du personnage principal de démo, jeton factice | 200, solde du fixture, client réel non appelé |
| E2 | éteint | la même | déléguée au client réel |
| E3 | allumé | wallet d'un autre personnage, autre jeton | déléguée |
| E4 | allumé | `/markets/10000002/history/`, sans jeton | déléguée |
| E5 | allumé | route inconnue avec jeton factice | 404, non déléguée |
| E6 | allumé | wallet d'un id hors casting avec jeton factice | 404, non déléguée |
| E7 | allumé | skillqueue, horloge fixée | `finish_date` postérieure à l'horloge, ISO 8601 |
| E8 | allumé | contrats du principal | un `courier` et un `item_exchange` `finished` avec `issuer_id` égal à son id, datés de l'instant de la requête |
| E9 | allumé | objets du contrat terminé | un seul `type_id`, produit d'un projet de démo |
| E10 | conteneur `prod`, `DEMO_FAKE_ESI=1` | compilation | `EsiClient` reçoit `TimedHttpClient` |
| E11 | conteneur `dev`, `DEMO_FAKE_ESI=1` | compilation | `EsiClient` reçoit le faux client |
| E12 | base d'intégration | `app:demo:seed` puis `--clear` | une configuration de structure et une visibilité, recréées sans doublon |

## Cas limites
- `page=N` et autres paramètres de requête : ignorés pour le choix de la route ; pas d'en-tête `X-Pages` (une page).
- Aucun en-tête de budget ni `ETag` dans les réponses factices.
- Les appels groupés (`getScalarBatch`, wallet) passent par le même `request()` : pas de cas particulier, `stream()` n'est pas utilisé par `EsiClient` et reste délégué.

## Accès et données
Aucun contrôle d'accès modifié. Le jeton factice n'existe que sur les comptes créés par la commande de démo, elle-même limitée à `dev`. Données toutes inventées.

## Tests existants modifiés
Aucune assertion modifiée ; `DemoSeedCommandTest` reçoit E12.

## Hors périmètre
Remplacer l'ESI dans les tests ; les appels publics sans jeton ; les écritures ESI (waypoint, ouverture de fenêtre en jeu) ; les syncs planifiées (les workers restent à arrêter pendant le tournage).

## Décisions (autonomes, mode nuit)
- Interrupteur par variable d'environnement plutôt que drapeau sur l'utilisateur : ni colonne ni migration.
- Discrimination par le jeton factice plutôt que par les ids d'URL : aucun vrai personnage ne peut le porter, et `/universe/structures/{id}/` n'a pas d'id de personnage.
- Faux transport plutôt que sous-classe d'`EsiClient` : le code réel (cache, parsing) reste exercé.

## Glossaire
Aucun terme métier nouveau (outil de développement).
