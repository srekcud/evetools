# Spec — L'import du SDE ne vide plus la production (#1555)

## Contexte

`SdeImportService::downloadAndImport()` appelle des importeurs qui commencent chacun par `truncateTable()` (`TRUNCATE ... CASCADE`) puis insèrent en autocommit. Un import interrompu après un vidage laisse la table vide, sans retour arrière, et un import sain laisse les tables vides l'une après l'autre pendant plusieurs minutes. Le 2026-12-23, `sde_inv_types` était vide en production.

Vérifications faites avant d'écrire cette spec :
- Clés étrangères pointant vers `sde_*` (migrations et `pg_constraint` de la base de dev) : toutes viennent d'autres tables `sde_*` (`inv_groups`→`inv_categories`, `inv_market_groups`→elle-même, `inv_types`→`inv_groups` et `inv_market_groups`, `map_constellations`→`map_regions`, `map_solar_systems`→`map_constellations`, `sta_stations`→`map_solar_systems`, `planet_schematic_types`→`planet_schematics`). Aucune table applicative ne référence une table SDE (les entités applicatives gardent un identifiant brut) : le `CASCADE` n'effaçait aucune donnée applicative, et `DELETE` ne change rien de ce côté.
- Aucun cache n'est dérivé du SDE : le pool `doctrine.result_cache_pool` n'est consommé par aucune requête (`enableResultCache` absent de `src/`), les pools Redis servent l'ESI. Seule mémoire concernée : l'identity map de l'`EntityManager`, que les importeurs (DBAL) contournent.

## Règles

- **R1.** Tout l'import (toutes les sections demandées, y compris l'enregistrement du build importé) s'exécute dans **une seule transaction** ouverte sur la connexion de l'`EntityManager`, validée après la dernière section. Le téléchargement et l'extraction de l'archive restent hors transaction.
- **R2.** `SdeImportTrait::truncateTable()` est remplacé par un vidage par `DELETE FROM <table>` : plus aucun `TRUNCATE` dans `src/Service/Sde/`. Le vidage garde la séquence actuelle `session_replication_role = replica`, suppression, retour à `DEFAULT`, mais avec `SET LOCAL` (la valeur ne survit ni au commit ni au retour arrière). Les insertions qui suivent gardent donc le contrôle des clés étrangères, comme aujourd'hui.
- **R3.** Pendant l'import, les lecteurs voient l'ancien SDE jusqu'au commit (MVCC) : aucun `TRUNCATE`, donc aucun verrou exclusif sur les tables `sde_*`.
- **R4.** Un échec à n'importe quel moment (exception d'un importeur, JSON illisible, fichier manquant, erreur SQL) annule toute la transaction : toutes les tables `sde_*` et l'état du build importé retrouvent exactement leur contenu d'avant. L'exception remonte telle quelle à l'appelant, après un message d'erreur dans le journal (`error`) qui dit que le SDE précédent est conservé. L'archive extraite reste sur disque (relance sans retéléchargement), comme aujourd'hui.
- **R5.** `SdeImportCommand` renvoie déjà `Command::FAILURE` et affiche « Import failed! » sur une exception : comportement inchangé, jamais de succès silencieux. L'import n'a pas de suivi `SyncTracker` aujourd'hui : on n'en ajoute pas (voir Décisions).
- **R6.** Après le commit seulement : `EntityManagerInterface::clear()`, puis le nettoyage du dossier temporaire d'un import complet. Aucun de ces deux gestes n'a lieu si la transaction est annulée.
- **R7.** L'import partiel (`--only`) passe aussi par la même transaction ; un import partiel n'enregistre toujours pas de build (inchangé).
- **R8.** Les importeurs ne changent pas de signature publique. `SdeImportService` reçoit `EntityManagerInterface` en plus (constructeur, avant `ClockInterface`) ; c'est la seule modification de câblage.

## Exemples

| # | Cas | Attendu |
|---|---|---|
| E1 | Import complet réussi sur une base qui contient d'anciens types | Les anciens types ont disparu, les types du fichier sont lisibles, le build importé est enregistré, `commit` appelé une fois |
| E2 | `importTypes` lève une exception après `importCategories`, `importGroups`, `importMarketGroups` | `rollBack` appelé, pas de `commit`, pas d'enregistrement du build, pas de `clear()`, pas de nettoyage du dossier temporaire, l'exception d'origine remonte |
| E3 | Même échec, base réelle : `types.jsonl` illisible après catégories et groupes valides | Après l'échec, les anciennes catégories, groupes et types sont lisibles avec leurs anciennes valeurs |
| E4 | Import partiel `inventory` réussi | Les tables de la section sont remplacées, les autres tables `sde_*` (carte, dogma) sont intactes |
| E5 | Import partiel `inventory` en échec | Toutes les tables, y compris celles de la section, gardent l'ancien contenu |
| E6 | Un import réussi puis lecture de `session_replication_role` sur la même connexion | `origin` (valeur par défaut) |
| E7 | Un import en échec puis lecture de `session_replication_role` | `origin` (valeur par défaut) |
| E8 | Les sources de `src/Service/Sde/` | Aucune occurrence de `TRUNCATE`, `getTruncateTableSQL` ni `truncateTable` |

## Cas limites

- Ordre transactionnel : `beginTransaction` avant la première section, `commit` après l'enregistrement du build, `clear()` après `commit`, nettoyage après `clear()`.
- Un échec du nettoyage du dossier temporaire après le commit n'annule rien : le SDE est déjà en place (l'exception remonte, mais la base est cohérente).
- Les tests Integration tournent déjà dans une transaction (dama) : la transaction de l'import y devient un point de sauvegarde, le retour arrière doit y fonctionner.
- Un fichier `types.jsonl` vide ou absent après un `DELETE` de `sde_inv_types` : l'importeur lève déjà « SDE file not found » ou insère zéro ligne ; seul le premier cas est une erreur, c'est le comportement actuel et il n'est pas modifié ici.

## Hors périmètre

- Limite mémoire du conteneur, `.docker/`, compose (traité en #1546).
- Tables de staging et échange : non retenues, aucune contrainte réelle ne l'impose (aucune clé étrangère applicative, volume traité en une transaction).
- Verrou consultatif contre deux imports simultanés ; suivi `SyncTracker` de l'import ; import automatique à la détection d'une nouvelle build (alerte seulement, inchangé).

## Décisions

1. Une transaction, `DELETE` à la place de `TRUNCATE ... CASCADE` (décision de la nuit du 2026-12-23, recommandation de l'issue).
2. Pas de `SyncTracker` pour l'import : il n'en a pas aujourd'hui et la commande échoue déjà de façon explicite (code de sortie, message) ; à ouvrir en issue si Sylvain veut un suivi côté admin.
3. Pas d'invalidation de cache Redis : aucun cache dérivé du SDE n'existe ; l'identity map est vidée après le commit.
4. Mesure de durée et de mémoire sur une base isolée consignée dans la PR (le `DELETE` remplace un `TRUNCATE` instantané ; les lignes supprimées laissent des tuples morts pour l'autovacuum).
