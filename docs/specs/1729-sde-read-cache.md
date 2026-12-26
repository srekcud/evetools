# #1729 : cache des lectures SDE entre les requêtes

Décision de Sylvain (2026-12-26) : à faire, avec un pool `cache.adapter.system` (fichiers PHP + APCu), clé = build SDE importée + version du code. Pas de Redis par clé (un aller-retour par lecture, environ 800 par requête).

## Règles

1. Pool `sde.cache` (`cache.adapter.system`, tableau en test). Les lectures sont enveloppées par `SdeReadCache::remember(clé, chargeur)` ; `PooledSdeReadCache` en production, `UncachedSdeReads` par défaut des constructeurs (tests unitaires inchangés).
2. Préfixe de clé : `sde<build SDE importée>_<version du code>_` suivi du hachage de la clé de lecture. La build importée vient de `sde_build_state` (`SdeBuildStateRepository::importedBuildNumber`, une lecture par requête ou message, `reset()` entre deux) ; un import change donc toutes les clés sans purge. La version du code est la date de modification du conteneur compilé (`%kernel.build_dir%/%kernel.container_class%.php`) : un déploiement ou un `cache:clear` change toutes les clés.
3. Sans build importée, ou sans conteneur lisible : aucune mise en cache, chaque lecture va au chargeur. Un chargeur qui échoue n'écrit rien.
4. Lectures couvertes : recettes (`MemorizedBlueprintCatalog`), valeurs dogma (`DogmaAttributeValues`, qui alimente `SdeRigBonusReader` et `MiningBoostShipCapacities`), effets des rigs (`SdeRigBonusReader`), catégorie de rig d'un produit (`SdeRigCategories`), volumes (`SdeItemVolumes`), liste d'adjacence des sauts (`SdeJumpDistances`). La mémoire de requête de ces classes reste devant le pool.
5. `null` est une valeur en cache comme une autre (produit sans recette, type sans volume).

## Hors périmètre

Cache des autres lectures SDE (noms, groupes, structures), purge manuelle, mesure en production (à faire par Sylvain après déploiement : requêtes SQL et durée de `work-stations`, `overview`).

## Décisions prises en autonomie

- Version du code = mtime du conteneur compilé, car l'image n'expose aucune variable de version à l'application ; le répertoire de cache du pool étant propre au conteneur, un déploiement repart de toute façon à vide.
