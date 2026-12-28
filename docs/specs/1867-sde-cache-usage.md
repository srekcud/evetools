# #1867 : usage du cache SDE dans le processus web

## Contexte

Le cache SDE inter-requêtes (`PooledSdeReadCache`, pool `sde.cache`, `cache.adapter.system`) n'est observable nulle part en production. APCu est partagé par les threads du processus web ; une commande console ne le voit pas. Sans mode worker, rien ne survit à la requête hors APCu.

## Règles

1. `GET /api/admin/sde-cache`, ressource API Platform réservée aux admins (`AdminChecker`), sans donnée métier. 401 sans utilisateur, 403 pour un non-admin.
2. Réponse : `apcuEnabled`, `usedMemoryBytes`, `totalMemoryBytes`, `hits`, `misses`, `since` (date ATOM de démarrage d'APCu, donc du processus web).
3. APCu désactivé : `apcuEnabled` vaut `false` et les cinq autres champs valent `null` (inconnu, jamais 0).
4. Un hit est une lecture de `PooledSdeReadCache::remember` servie par le pool, un miss une lecture qui appelle le chargeur et enregistre. Sans build SDE importée, le pool n'est pas utilisé : rien n'est compté.
5. Les compteurs sont tenus en mémoire pendant la requête et ajoutés à APCu une seule fois, à `kernel.terminate`. Ils sont ensuite remis à zéro en mémoire (deux écritures ne comptent pas deux fois).
6. APCu activé et aucune lecture comptée : `hits` et `misses` valent 0 (compte réel).
7. Les valeurs lues et mises en cache ne changent pas.

## Exemples

| Entrée | Sortie attendue |
|---|---|
| APCu actif, 3 lectures de clés distinctes puis les 3 mêmes, une écriture des compteurs | hits 3, misses 3 |
| deux requêtes successives de 2 hits chacune | hits 4 |
| écriture des compteurs deux fois sans lecture entre les deux | hits inchangé |
| pas de build SDE importée, 5 lectures | hits 0, misses 0 |
| APCu désactivé | apcuEnabled false, reste null |

## Accès et fraîcheur

Contrôle : `AdminChecker::isAdmin` sur le personnage principal, comme `AdminStatusProvider`. Aucun identifiant reçu en entrée.

## Tests existants touchés

`tests/Unit/Industry/Infrastructure/Sde/PooledSdeReadCacheTest.php` : le constructeur reçoit le compteur ; assertions inchangées.

## Hors périmètre

Carte sur la page admin, statistiques des autres pools, historique, remise à zéro manuelle.

## Décisions

- Ressource seule, sans carte front (l'issue l'autorise).
- APCu absent en CLI et en test : l'accès à APCu passe par une interface, remplacée en test.
