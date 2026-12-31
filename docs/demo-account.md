# Compte de démonstration (environnement `dev`)

`app:demo:seed` crée un compte fictif pour enregistrer des vidéos sans aucune donnée de joueur réel. La commande n'existe qu'en environnement `dev`.

## Prérequis

Dans cet ordre, dans le conteneur `app` (`docker compose exec app php bin/console …`) :

1. `make sde-import`
2. `app:sync-jita-market` (les prix Jita expirent après 2 h : le relancer avant de créer le compte et avant de filmer)
3. `app:sync-adjusted-prices`
4. `app:sync-cost-indices`
5. `app:import-moon-compositions <url-export-csv>`

La commande s'arrête avec un message qui nomme le prérequis quand un type du SDE ou un prix Jita manque. Rien n'est alors écrit.

## Utilisation

```bash
docker compose exec app php bin/console app:demo:seed           # crée le compte, ne fait rien s'il existe
docker compose exec app php bin/console app:demo:seed --clear   # le supprime puis le recrée
```

## Contenu

- Trois projets industrie : un Ishtar en cours (une unité vendue), un Hammerhead II terminé, un projet de groupe. Le projet terminé vend exactement sa production, au prix qui donne une marge nette de 20 % sur son coût ; quelques matériaux sont achetés au-dessus du besoin pour que le tableau du surplus ait des lignes valorisées.
- Deux structures configurées avant les projets, pour que chaque étape ait sa station : l'Azbel de Perimeter (fabrication, copie, invention) et un Athanor à Tama (réactions), avec leurs rigs, Perimeter et Tama en systèmes favoris.
- Deux ordres de vente de l'Ishtar à Jita 4-4 pour les unités non vendues du projet en cours : un en tête du carnet, un sous-coté depuis 3 heures, lus sans worker ni faux ESI.

`--clear` supprime les comptes des personnages fictifs et les données de leur corporation fictive. Les autres comptes ne sont pas touchés. L'historique de marché inventé (seulement pour les types qui n'en avaient pas) reste en base après `--clear`.

## Connexion

La commande affiche l'UUID du compte :

1. `docker compose exec app php bin/console lexik:jwt:generate-token <uuid> --user-class="App\Entity\User"`
2. Dans la console du navigateur : `localStorage['jwt_token'] = '<jeton>'`, puis recharger.

## Pendant l'enregistrement

- Arrêter le worker (`docker compose stop worker worker-on-demand`) : les synchronisations planifiées appelleraient l'ESI avec les jetons factices.

## Faux ESI

Sans lui, les écrans qui lisent l'ESI à l'ouverture (solde wallet, file de compétences, localisation, contrats, rôles de corporation, santé des structures) restent vides ou « inconnu ».

1. Ajouter `DEMO_FAKE_ESI=1` dans `.env.local` (lu par Symfony dans le conteneur, rien à changer dans les fichiers compose).
2. `docker compose exec app php bin/console cache:clear`, puis `docker compose restart app`.
3. Remettre `0` après le tournage.

Il n'existe qu'en environnement `dev`. Seules les requêtes portant le jeton factice du compte de démo sont servies, depuis `src/Service/Demo/FakeEsi/fixtures/` ; les autres partent à l'ESI réel. Une route sans fixture répond 404 et est journalisée. Les dates des fixtures écrites `@…` sont relatives à l'instant de la requête.

Restent inconnus :

- les rôles miniers, lus sans jeton sur `/characters/{id}/` : la requête part à l'ESI réel avec un identifiant fictif ;
- `/ship/` et `/mining/`, qui répondent 404 ;
- `/characters/{id}/skills/`, qui répond 404 : les compétences des trois personnages du propriétaire sont déjà en cache après `app:demo:seed` (Accounting et Broker Relations, compétences d'industrie, compétences d'invention de l'Ishtar lues dans le SDE, niveau 5), donc ne pas lancer « synchroniser les compétences » pendant le tournage. Les marges de l'Ishtar et les frais de vente (*Où vendre*) sont calculés pour le personnage principal.

Les réponses réelles et factices passent par le cache d'`EsiClient` : vider le cache après un changement d'interrupteur ou de fixture.
