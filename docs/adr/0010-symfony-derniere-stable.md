# ADR-0010 — Suivre la dernière version stable de Symfony

- **Statut** : Acceptée (remplace [ADR-0007](0007-symfony-lts.md))
- **Date** : 2026-12-29

## Contexte

L'ADR-0007 gardait le projet sur Symfony 7.4 LTS jusqu'à la 8.4 LTS (fin 2027), pour éviter une montée de version tous les six mois. Décision de Sylvain du 2026-12-28 : suivre la dernière version stable. La 8.2 est publiée, et le passage de 7.4 à 8.2 a demandé peu de changements dans le code : une option de configuration supprimée, trois pools de cache à désigner par `#[Target]`, un alias d'autowiring et des doubles de test.

## Décision

- Symfony suit la **dernière version stable**, LTS ou non. Version actuelle : 8.2.
- `extra.symfony.require` fixe la version mineure (`8.2.*`). Une montée de version se fait dans une PR dédiée, qui change cette valeur et les contraintes `symfony/*` de `composer.json`.
- Une version mineure est adoptée après sa sortie stable, jamais en bêta ni en RC.

## Conséquences

- Une montée de version mineure est à prévoir tous les six mois, avant la fin de support de la version en place.
- Chaque montée commence par la lecture du fichier `UPGRADE` de la version visée et se termine sans dépréciation Symfony, à la compilation du conteneur comme dans les suites de tests.
- Les bundles tiers (API Platform, Doctrine, Lexik JWT, Mercure) doivent accepter la version visée : un bundle en retard bloque la montée.
- Pendant un déploiement ou un retour arrière, les messages Messenger en file sont lus par une autre version de Symfony que celle qui les a écrits. Leur compatibilité est vérifiée à chaque montée.
