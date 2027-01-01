# Spec #2219 — Doctrine de flotte depuis des fits EFT, avec les pilotes qui peuvent la voler

Mode nuit : spec validée en autonomie, questions tranchées sur la recommandation (section « Décisions »).

## Contexte

Un joueur vérifie à la main quels personnages peuvent voler les fits d'une doctrine. Les compétences sont en cache (`CachedCharacterSkill`), le dogma du SDE est importé (`DgmTypeAttribute`, lu par `DogmaAttributeValues`), la règle « niveau inconnu, jamais 0 » existe (`MissingSkillsRule`, `CharacterSkills`, `SkillCoverage`, glossaire « Compétences manquantes d'une étape »). Il manque un lecteur EFT et la notion de doctrine. `ItemParserService::parseLine` ne lit que « N x Nom ».

## Règles métier

1. **Doctrine de flotte** : nom (1 à 80 caractères) et 1 à 30 **fits**, propriété d'un utilisateur. Au plus 50 doctrines par utilisateur (422 au-delà).
2. **Fit EFT** : texte collé au format EFT. En-tête obligatoire `[Coque, Nom du fit]` (le nom du fit peut contenir des virgules : découpe à la première virgule). Un collage peut contenir plusieurs fits : un en-tête est une ligne `^\[[^,\]]+,.+\]$` (`[Empty High slot]` n'en est pas un). Texte de 20 000 caractères au plus, 422 sinon.
3. **Lignes lues** : module (`Nom`), module chargé (`Nom, Charge`, la charge compte), module hors ligne (`Nom /OFFLINE`, suffixe retiré), drone ou chasseur (`Nom xN`). Lignes vides et `[Empty … slot]` ignorées. Une ligne `Nom xN` d'un type qui n'est ni drone ni chasseur (soute : munitions, carburant) n'est pas une exigence de pilotage.
4. **Résolution** : coque et noms résolus en type SDE publié (comme `ItemParserService::resolveItemNames`, espaces normalisés). Un nom introuvable est conservé dans `unresolvedNames` du fit ; une coque introuvable rend le collage invalide (422, aucun fit enregistré).
5. **Compétences requises d'un fit** : union des exigences dogma de la coque, de chaque type distinct de module, de charge et de drone, au niveau le plus haut demandé par skill. Exigence d'un type = attributs dogma `requiredSkill1..6` (182, 183, 184, 1285, 1289, 1290) appariés à `requiredSkill1..6Level` (277, 278, 279, 1286, 1287, 1288) ; un type sans ces attributs n'exige rien. Pas de prérequis récursifs (le niveau détenu d'une compétence implique déjà les siens).
6. **Verdict d'un personnage pour un fit** (`MissingSkillsRule::coverageOf`) :
   - `can_fly` : aucune lacune et aucun nom introuvable ;
   - `cannot_fly` : au moins une lacune connue (niveau détenu connu et inférieur) ;
   - `unknown` : sinon (lacunes seulement inconnues, ou le fit a des noms introuvables et aucune lacune connue).
   Un personnage jamais synchronisé (aucune compétence en cache, `CharacterSkills::neverSynchronised`) a tous ses niveaux inconnus : il est `unknown`, jamais `cannot_fly`. Un personnage synchronisé à qui une compétence manque la détient au niveau 0 (l'ESI ne rend que les compétences entraînées) : lacune connue.
7. **Pilotes** : les personnages de l'utilisateur propriétaire seulement (voir Décisions). Chaque ligne porte les lacunes : compétence (id et nom), niveau requis, niveau détenu ou `null` (inconnu). Tri : `can_fly`, `unknown`, `cannot_fly`, puis nom du personnage.
8. **Synthèse** : chaque fit porte aussi le nombre de pilotes par verdict.

9. **Compétences de combat en cache** (constat de l'architecte : la sync n'écrit que les compétences d'industrie, donc Gunnery ou Drones n'y sont jamais) : `SyncCharacterSkillsProcessor` écrit désormais toutes les compétences entraînées rendues par l'ESI (lignes `isManual` intactes) et pose `Character::$allSkillsSyncedAt` après l'écriture. Marqueur `null` (jamais resynchronisé depuis ce lot, ou seules des lignes manuelles) : `CharacterSkills::neverSynchronised()`, donc `unknown` ; sinon `CharacterSkills::synchronised(niveaux du cache)`. La démo (`DemoSkills`) pose aussi le marqueur. Les personnages déjà synchronisés restent `unknown` jusqu'à la prochaine synchro (`POST /api/industry/character-skills/sync`) ; le front le dit et propose la synchro.
10. **Un fit est 1 à 30 par doctrine** : supprimer le dernier fit est refusé en 422 (supprimer la doctrine). Une coque dont le type n'est pas de la catégorie vaisseau est invalide comme une coque introuvable (422).

## Exemples chiffrés (ce seront les tests rouges)

| Cas | Entrée | Sortie |
|---|---|---|
| Lecture | `[Rifter, Fit A]` + `200mm AutoCannon I, EMP S` + `Warrior I x5` + `Nanite Repair Paste x100` | coque Rifter, nom « Fit A » ; modules et charge EMP S, drone Warrior I ; la pâte (soute) ignorée |
| Virgule dans le nom | `[Rifter, Fit A, v2]` | nom « Fit A, v2 » |
| Plusieurs fits | deux en-têtes dans un collage | 2 fits |
| Hors ligne | `Damage Control II /OFFLINE` | Damage Control II |
| Exigence maximale | module exigeant Gunnery 3, autre module Gunnery 5 | Gunnery 5 |
| Requis A3 B5, détenu A5 B5 | personnage synchronisé | `can_fly` |
| Requis A3 B5, détenu A2 B5 | personnage synchronisé | `cannot_fly`, lacune A (requis 3, détenu 2) |
| Requis A3, A absente du cache | personnage synchronisé | `cannot_fly`, lacune A (requis 3, détenu 0) |
| Requis A3, aucun cache | personnage jamais synchronisé | `unknown`, lacune A (requis 3, détenu `null`) ; **jamais `cannot_fly`** |
| Nom introuvable | un module inconnu, personnage sans lacune | `unknown`, `unresolvedNames` non vide |
| Aucune exigence | fit dont aucun type n'exige de compétence | `can_fly` pour tout personnage, jamais synchronisé compris (aucune lacune, rien d'inconnu) |

## Cas limites

- Dogma d'un type illisible (valeur nulle, `DogmaAttributeValues` lève) : l'erreur remonte (pas de `?? 0`), la doctrine n'est pas servie en 200 avec un verdict inventé : 500 journalisé, jamais `can_fly`.
- Une compétence sans nom SDE : affichée par son identifiant, nom `null`.
- Ligne EFT non reconnue (ni module, ni `xN`, ni vide) : traitée comme un module ; si elle ne se résout pas, elle va dans `unresolvedNames`.
- Doctrine sans personnage : liste de pilotes vide.
- Suppression d'une doctrine : ses fits partent avec elle (cascade).

## Accès et fraîcheur

- Routes sous `/api/industry/doctrines`, `security: is_granted('ROLE_USER')`. Chaque lecture et écriture filtre sur `owner = utilisateur courant` : la doctrine d'un autre, ou inconnue, rend 404 (pas 403, pas de fuite d'existence).
- Les pilotes sont lus par `User::getCharacters()` du propriétaire ; les compétences viennent du cache (`cachedAt` non exposé dans ce lot), rien n'appelle l'ESI.
- Aucune donnée d'un autre utilisateur ni de la corporation n'est exposée. Pas de nouveau scope ESI.

## Périmètre

API (API Platform, un Provider ou Processor par opération, `uriVariables` avec `Link` pour `{doctrineId}`) :
`GET /industry/doctrines` (liste, synthèse par fit), `GET /industry/doctrines/{id}` (fits, exigences, pilotes), `POST /industry/doctrines` (`name`, `eft`), `POST /industry/doctrines/{id}/fits` (`eft`, 422 au-delà de 30 fits), `DELETE /industry/doctrines/{id}/fits/{fitId}`, `DELETE /industry/doctrines/{id}` (provider qui renvoie la ressource). Migration : tables `fleet_doctrines` et `fleet_doctrine_fits`, colonne `characters.all_skills_synced_at` (texte EFT brut conservé, coque résolue, entrées résolues en JSON, noms introuvables). Couche : noyau pur `App\Industry\Domain\FleetDoctrine\` (lecteur EFT, exigences, verdict), port et adaptateur dogma dans Application et Infrastructure.
Front : onglet « Doctrines » de `Industry.vue` (`DoctrinesTab.vue`, store `stores/industry/doctrines.ts`), FR et EN : formulaire (nom, zone de collage), liste, matrice fit × personnage avec badge de verdict et lacunes au survol ou au clic ; composants partagés existants tels quels (`btn-*`, `UnknownValue`, `ErrorBanner`).

## Tests existants contredits ou modifiés

`SyncCharacterSkillsProcessorTest` (test de la compétence hors liste synchronisée, `SKILL_OUTSIDE_THE_SYNCED_LIST`) : inversé par la règle 9, raison au journal ; listes d'onglets en dur de trois fichiers de tests front ; snapshot OpenAPI. `ItemParserService` n'est pas modifié.

## Hors périmètre

- Doctrine partagée à la corporation et pilotes des autres utilisateurs (consentement à trancher, voir Décisions) ; fits sauvegardés en jeu (`esi-fittings.read_fittings.v1`, nouveau scope) ; simulateur de fit ; implants ; cible de Stockpile et coût de fabrication du stock de doctrine ; édition du nom ou du texte d'un fit (on supprime et on recolle) ; plan de compétences vers une cible.

## Glossaire ajouté

**Doctrine de flotte** / Fleet doctrine : ensemble nommé de fits EFT d'un utilisateur. **Fit EFT** / EFT fit : coque et équipement collés au format EFT. **Verdict de pilotage** / Flying verdict : `can_fly`, `cannot_fly` ou `unknown` d'un personnage pour un fit (règle 6).

## Décisions (prises en autonomie)

1. **Pilotes = personnages du propriétaire** : lire les compétences d'autres utilisateurs de la corporation expose des données personnelles sans leur consentement ; un consentement (partage opt-in des compétences) est un choix produit à faire. Question pour Sylvain : opt-in par utilisateur pour un tableau corporation ?
2. **La phrase de l'issue « compétence absente du cache → inconnu » est lue par la règle du glossaire** : aucun cache = inconnu ; cache synchronisé sans la compétence = niveau 0, lacune connue (sinon un personnage sans Gunnery ne serait jamais « ne peut pas voler »).
3. Les lignes `xN` de soute ne sont pas des exigences (munitions, paste) ; seules les charges chargées dans un module, les drones et les chasseurs comptent.
4. Limites fixées en constantes : 50 doctrines, 30 fits, 20 000 caractères, nom de 80 caractères.
5. Issue traitée en partie : pas de `Closes`, commentaire sur l'issue (doctrine corporation, Stockpile).
