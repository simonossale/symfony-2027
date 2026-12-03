# Rapport technique du chapitre 9

## Révision pédagogique après le commit `562b023`

La révision a été réalisée sur `feat/chapitre-09-backend`. Le dictionnaire, le schéma, les deux registres et les 28 pages des trois atlas PDF ont été relus. Un contrôle par réflexion PHP a confirmé la présence publique des **51 opérations UML sur les 23 classes qui en déclarent**.

| Fichiers de la révision | Contenu |
| --- | --- |
| `src/Entity/` | Opérations sur AiAnalysis, Application, CandidateProfile, CareerEntry, Category, Company, CreditConsumption, Entitlement, ExternalJobSource, Interview, JobOffer, Notification, Order, Payment, PaymentRefund, Plan, PlatformSetting, ServiceTariff, Skill, Subscription, User et WebhookEvent. L’archivage déjà présent dans Resume a été raccordé au service. |
| `src/Service/` | Access, AiAssistance, Backoffice, CandidateAccount, Catalogue, Commerce, CreditLedger, ExternalImport, Interviews, NotificationDelivery, Notifications, PlatformPolicy, Pricing, Recruitment, Registration et ResumeStorage. Ajout de `OrmTransaction.php` pour resynchroniser la gestion des objets après un rollback. |
| `src/Doctrine/PostgresqlDateTimeTzType.php`, `config/packages/doctrine.yaml` | Conversion des instants avec fuseau et microsecondes dans les deux sens. |
| `config/packages/workflow.yaml`, `src/Service/WorkflowStatus.php`, `config/services.yaml`, fichiers Composer | Retrait de l’ancien support. `JobOffer` et `Application` portent la matrice des transitions. |
| `tests/EntityOperationsTest.php`, `tests/IdentityRecruitmentTest.php`, `tests/CommerceAiTest.php`, `config/services_test.yaml` | Dix tests unitaires et un test d’intégration supplémentaires. Le double IA existant reçoit le service transactionnel révisé. |
| `docs/parcours-pedagogique.md`, `docs/traceabilite-uml.md`, `docs/rapport-technique.md` | Reconstruction progressive, garanties à reproduire et résultats observés. |

Les écritures ordinaires passent par les objets et le flush ORM. Les verrous et la file utilisent la même connexion Doctrine. DBAL conserve les projections, les verrous, les agrégats ciblés, les insertions idempotentes du quota, du webhook et de la notification, ainsi que les opérations de masse. Les paramètres ajoutés aux opérations donnent la date, la nouvelle valeur ou la référence vérifiée. Les méthodes supplémentaires et leur raison d’être figurent dans le [parcours de reconstruction](parcours-pedagogique.md).

### Commandes et résultats

Le cluster jetable de révision a été initialisé avec `initdb -D $cluster -U horizon_test --auth=trust --locale=C --encoding=UTF8` et démarré avec `pg_ctl -D $cluster -l (Join-Path $cluster 'startup.log') -o '-h 127.0.0.1 -p 55441' -w start`. `psql -X` a renvoyé `horizon_emploi_backend_test|17.11|55441|t` pour le nom, la version, le port et l’absence initiale de `app_user`.

| Commande exécutée | Résultat |
| --- | --- |
| `php bin/console doctrine:migrations:migrate --no-interaction --no-ansi` | Quatre versions de référence appliquées sur base vide, 210 requêtes SQL. `doctrine:migrations:status` a confirmé quatre versions exécutées et zéro nouvelle. |
| `php vendor/bin/phpunit --colors=never` | Avant révision, puis après la conversion ORM, **16 tests et 186 assertions** réussis. |
| `php bin/console cache:clear --no-ansi` et `php bin/console lint:container --no-ansi` | Succès en `test` et en `dev` avec `APP_DEBUG=0`. Un premier passage avait utilisé l’ancien cache compilé et produit 16 erreurs d’injection. La recompilation a corrigé l’écart. |
| `php vendor/bin/phpunit --colors=never --filter EntityOperationsTest` | **10 tests et 91 assertions**, succès. |
| `php vendor/bin/phpunit --colors=never --testdox` | **27 tests et 284 assertions**, succès sur PostgreSQL 17.11. Concurrence, quota UTC, paiements, protection des notes, chevauchements et microsecondes vérifiés. |
| `php bin/console doctrine:schema:validate --no-ansi` puis `--skip-sync` | Mapping valide. Comparaison complète en code **2**, contrôle du seul mapping réussi. |
| `php bin/console doctrine:schema:update --dump-sql --no-ansi` | Écarts de la référence reproduits, dont la FK composite du CV, les index partiels et d’exclusion et les noms d’index. La comparaison ne propose aucune modification de colonne. |
| `composer remove symfony/workflow --no-interaction --no-scripts`, `composer validate --strict`, `composer audit --no-interaction` | Seul Workflow 7.4.24 est retiré du lock. Validation réussie et aucun avis de sécurité signalé. |
| `php -l` et `php bin/console lint:yaml config --no-ansi` | Succès sur 92 fichiers PHP du projet et 15 fichiers YAML de configuration. |
| `make:user`, `make:entity`, `help make:migration` et les saisies interactives du [parcours](parcours-pedagogique.md) | 26 squelettes et deux exemples générés dans la copie ignorée. La première tentative avait signalé l’absence de `src/Entity` dans cette copie. |
| `php bin/console make:migration --formatted --no-interaction --no-ansi` puis `php bin/console doctrine:migrations:migrate --dry-run --no-interaction --no-ansi` | Brouillon généré depuis le mapping complet dans `horizon_emploi_backend_maker_test`, initialement vide. Il contient 28 tables, 53 FK et 29 index uniques. La simulation a affiché 173 requêtes. |
| `php bin/console messenger:setup-transports --no-interaction --no-ansi`, `psql \d`, `pg_dump --schema-only --table=public.messenger_messages` | Création isolée de `async` et `failed`. L’inspection confirme l’identité, la clé primaire et l’index de distribution. |
| `php bin/console messenger:consume async --limit=5 --time-limit=10 --no-interaction --no-ansi` | Cinq notifications nouvellement livrées sur la base de test. Le passage précédent avec `--limit=1` avait consommé un message déjà traité par le test du handler, sans ajouter de nouvelle livraison. |
| `composer check-platform-reqs` | Toutes les exigences sont compatibles avec PHP 8.5.11, dont `pdo_pgsql` 8.5.11. |

Le catalogue de la base de référence contient **44 CHECK, 54 FK, 30 clés primaires, 29 contraintes uniques, deux exclusions et 25 triggers applicatifs**, dont quatre triggers de contrainte différés. Quatre index d’unicité partiels figurent dans le schéma. La section migrations du parcours décrit comment reconstituer ces garanties au-delà du brouillon généré.

Les quatre migrations suivies sont identiques à celles de `562b023`. Le brouillon a été généré hors Git et inspecté en simulation. Les tests d’intégration utilisent le schéma complet des migrations de référence. Le cluster de révision a été arrêté avec `pg_ctl -D $cluster -m fast -w stop` après validation. L’auteur garde la génération, l’exécution et la publication des versions définitives de sa reconstruction. La CI distante et le transfert vers la file d’échec après épuisement des tentatives Messenger restent à vérifier pour cette révision.


## Première réalisation du chapitre (`562b023`)

Branche `feat/chapitre-09-backend`, depuis le commit `02a1c9b`. L’application, les tests et la documentation sont dans le dossier du projet. Le workflow GitHub Actions constitue le seul fichier ajouté à la racine du dépôt.

### Versions vérifiées sous Windows PowerShell

| Outil ou dépendance | Version observée |
| --- | --- |
| PHP CLI x64 et extension `pdo_pgsql` | 8.5.11 |
| Composer | 2.10.3 |
| Symfony CLI | 5.22.2 |
| Symfony affiché par `bin/console about` | 7.4.25 LTS |
| FrameworkBundle et Messenger verrouillés | 7.4.24 |
| PostgreSQL client et serveur des bases jetables | 17.11 |
| Doctrine ORM, DBAL et Migrations | 3.8.0, 4.6.0 et 3.10.0 |
| DoctrineBundle et DoctrineMigrationsBundle | 3.4.2 et 4.0.1 |
| MakerBundle et PHPUnit | 1.68.0 et 12.5.45 |
| Monolog et MonologBundle | 3.13.0 et 4.1.0 |
| pypdf, utilisé pour lire les atlas locaux | 7.2.0 |

### Livrables et vérifications par lot

| Lot | Fichiers et preuves |
| --- | --- |
| 0 — Socle | `composer.json`, `composer.lock`, `symfony.lock`, `.env`, `.env.example`, `.env.test`, `.gitignore`, `.editorconfig`, `LICENSE-SYMFONY-SKELETON`, `bin/`, `config/`, `public/index.php`, `src/Kernel.php`. Les deux CSV concordent avec le JSON pour chaque association et scénario. Les 28 pages des trois PDF ont été extraites avec pypdf. |
| 1 — Identité et catalogue | `src/Entity/` (10 classes d’identité et de catalogue), `src/Repository/UserRepository.php`, `src/Enum/`, `src/Service/{Access,Backoffice,CandidateAccount,Catalogue,Registration,ResumeStorage}.php`. PHPUnit vérifie l’inscription, la normalisation, l’unicité, le profil, les versions privées de CV, les favoris et l’affectation des recruteurs. |
| 2 — Recrutement | `src/Entity/{Application,ApplicationActivity,Interview,Notification}.php`, `src/Service/{Recruitment,Interviews,Notifications}.php`, `config/packages/workflow.yaml`. Les tests vérifient le périmètre, le CV lié, le retrait, les transitions terminales, la confidentialité des notes et le rejet de deux plages superposées aux niveaux métier et SQL. |
| 3 — Droits, paiements, IA | Les 12 classes métier restantes de `src/Entity/`, `src/Service/{AiAssistance,AiProvider,CandidateRights,Commerce,CreditLedger,DemoAiProvider,DemoPaymentVerifier,PaymentVerifier,PlatformPolicy,Pricing}.php` et les quatre migrations. Les tests exercent les droits UTC, les lots universels, les verrous, les remboursements, la capture signée, les bénéficiaires, le renouvellement, la révocation totale et la revue humaine. |
| 4 — Automatisation | `src/Command/`, `src/Message/DeliverNotification.php`, `src/Service/{ExternalImport,OfferExport,NotificationDelivery}.php`, `config/packages/messenger.yaml`, `examples/offres-demo.json`. Les tests et la démonstration valident import partiel, échec, doublon, export autorisé, clôture, rappels et distribution locale. |
| 5 — Restitution | `phpunit.dist.xml`, `tests/`, `config/services_test.yaml`, `README.md`, `docs/` et `../../.github/workflows/horizon-emploi-backend.yml`. Le workflow est limité au chemin du chapitre et utilise PostgreSQL 17 jetable. |

La liste exhaustive des fichiers suivis est disponible dans le commit de ce lot avec `git show --stat --oneline 562b023` et `git diff-tree --no-commit-id --name-only -r 562b023`.

### Commandes exécutées et difficultés résolues

- `git status --short --branch` et `git branch --show-current` ont confirmé la branche et un état initial propre. `php -v`, `php -m`, `composer --version`, `symfony version`, `psql --version` et `pg_isready` ont établi l’environnement. L’instance PostgreSQL déjà en écoute sur 5432 a servi au contrôle de disponibilité.
- `python -m pip install --disable-pip-version-check --target "$env:TEMP/horizon-uml-pdf" pypdf` a installé le lecteur temporaire. Le premier essai sous accès réseau restreint a échoué. La lecture avec `PdfReader` a ensuite extrait 14, 7 et 7 pages avec accès à ce dossier.
- `composer create-project`, `composer update` et les commandes `composer require` figurent dans le bloc d’installation initiale ci-dessous. Flex a installé le squelette `v7.4.99`. La première installation a interrompu le bump automatique pendant l’amorçage. `composer config bump-after-update false` puis la reprise ont corrigé le verrouillage. L’argument PHPUnit avec caret a été interprété comme la version exacte `12.5.0`, bloquée par Composer. La contrainte explicite `12.5.*` a installé le correctif 12.5.45. `composer require symfony/monolog-bundle --no-interaction` a ajouté le journal local d’audit.
- `php bin/console make:entity Category --no-interaction` et `php bin/console make:user User --is-entity --identity-property-name=email --with-password --no-interaction --no-ansi` ont réussi. L’essai initial `make:user User --with-password --quiet` manquait du champ d’identité. La première compilation du mapping adapté a également nécessité la méthode de compatibilité `UserInterface::eraseCredentials()` de Symfony 7.4.
- Le cluster de travail écoutait sur 55439. Un second cluster indépendant a vérifié la chaîne complète à partir d’une base vide sur 55440. Les deux étaient liés à `127.0.0.1` et utilisaient la base jetable `horizon_emploi_backend_test`.

```powershell
$env:APP_ENV = 'test'
$env:APP_DEBUG = '0'
$cluster = Join-Path $PWD '.pg-test-final.local'
initdb -D $cluster -U horizon_test --auth=trust --locale=C --encoding=UTF8
pg_ctl -D $cluster -l (Join-Path $cluster 'startup.log') -o '-h 127.0.0.1 -p 55440' -w start
createdb -h 127.0.0.1 -p 55440 -U horizon_test horizon_emploi_backend_test
$env:DATABASE_URL = 'postgresql://horizon_test@127.0.0.1:55440/horizon_emploi_backend_test'
psql -X -h 127.0.0.1 -p 55440 -U horizon_test -d horizon_emploi_backend_test -Atc "SELECT current_database(), current_setting('server_version'), inet_server_port(), to_regclass('public.app_user') IS NULL"
php bin/console doctrine:migrations:migrate --no-interaction --no-ansi
php bin/console doctrine:migrations:status --no-ansi
```

La cible a renvoyé `horizon_emploi_backend_test|17.11|55440|t`. Ci-dessous, un extrait nettoyé de la migration et de la démonstration.

```text
4 migrations executed, 210 sql queries
Successfully migrated to version: DoctrineMigrations\Version20261203040000
Already at the latest version ("DoctrineMigrations\Version20261203040000")
Fixtures fictives disponibles. Admin 1, recruteur 2, candidat 3, catégorie 1, offre 1, CV 1.
1 offres reçues, 0 clôturées (complet).
Candidature 1 enregistrée.
Candidature 1 enregistrée.
1|1|1|0
Export CSV terminé.
0 offres clôturées.
0 rappels programmés.
```

La dernière ligne SQL correspond aux compteurs dans l’ordre candidature, consommation, notification livrée et message restant. `horizon:demo:load` puis `horizon:demo:submit 3 1 1` ont été rejouées chacun deux fois. `messenger:consume async --limit=1 --time-limit=10 -vv --no-interaction --no-ansi` a consommé le message. Les commandes d’import, d’export, de clôture et de rappel du README ont été exécutées dans ce même cluster. PHPUnit vérifie aussi la clôture et le rappel avec des données éligibles.

### Contrôles finaux

| Commande | Résultat |
| --- | --- |
| `composer validate --strict` | Succès. `./composer.json is valid`. |
| `composer audit` | Succès. `No security vulnerability advisories found.` |
| `composer check-platform-reqs` | Succès pour toutes les exigences installées, dont PHP et `pdo_pgsql` 8.5.11. |
| `php bin/console lint:container --no-ansi` | Succès. |
| `php bin/console lint:yaml config ../../.github/workflows/horizon-emploi-backend.yml --no-ansi` | Succès, 17 fichiers. |
| `php -l` sur les fichiers PHP de `src`, `migrations`, `tests`, `public` et `config` | Succès, 90 fichiers du projet et le fichier de référence Symfony généré localement. |
| `php bin/console doctrine:schema:validate --no-ansi` | Mapping valide. Comparaison SQL divergente, code 2 sur le cluster final. |
| `php bin/console doctrine:schema:validate --skip-sync --no-ansi` | Succès du mapping ORM. |
| `php vendor/bin/phpunit --colors=never` | Succès sur PostgreSQL 17.11, **16 tests, 186 assertions**. |

`doctrine:schema:update --dump-sql --no-ansi` a affiché les différences sans les appliquer. Doctrine propose de retirer la FK composite CV/profil, les index partiels, les index d’exclusion des plages et de renommer plusieurs index d’unicité et de liaison. Le schéma de référence est celui des migrations. Les triggers différés réconcilient les compteurs au commit. PostgreSQL gère l’exclusion des plages par intervalle semi-ouvert, ce qui autorise deux rendez-vous consécutifs. [Documentation PostgreSQL 17 sur les plages](https://www.postgresql.org/docs/17/rangetypes.html)

### Migrations et limites

1. `Version20261203010000` crée les 26 tables métier, les deux liaisons, les clés étrangères et les premiers index.
2. `Version20261203020000` ajoute les contraintes composites, partielles, temporelles et les protections d’historique dans PostgreSQL.
3. `Version20261203030000` versionne la table du transport Messenger.
4. `Version20261203040000` contrôle les bénéficiaires et la validité des allocations, la réconciliation des écritures ainsi que les acteurs du journal.

Les migrations conservent les historiques et déclarent leur retour arrière irréversible. Les scénarios et choix d’implémentation sont détaillés dans la [traçabilité UML](traceabilite-uml.md). La base de développement dédiée est prévue par la configuration locale. Les exécutions PostgreSQL de ce rapport ont utilisé les deux bases jetables. L’exécution GitHub Actions reste à vérifier au premier push. Les tests ont rejoué le handler Messenger et prouvé la visibilité transactionnelle. Le transfert après épuisement réel des tentatives vers la file d’échec reste à vérifier.

Les paiements et analyses utilisent des doubles locaux en `dev` et `test`. La capture et les remboursements utilisent des événements synthétiques signés. Le corps brut et la signature restent le temps de la requête. Seule une empreinte d’événement rejoint l’historique de dédoublonnage, avec l’identifiant externe, le statut et la relation paiement. L’analyse fictive conserve des résultats privés jusqu’à revue humaine. Le journal local d’audit conserve 14 fichiers quotidiens. L’installation de production devra définir la durée de conservation des métadonnées commerciales et le transport réel lors des chapitres concernés.

Les appels externes, le checkout hébergé, les écrans, la récupération d’accès, l’authentification HTTP et les déploiements sont dans la suite du parcours.

Les deux clusters jetables ont été arrêtés avec `pg_ctl -D $directory -m fast -w stop`. Le dépôt réserve le choix de licence à l’auteur. La notice MIT fournie par le squelette est conservée séparément sous son nom.

### Installation initiale et démonstration Maker

```powershell
composer create-project 'symfony/skeleton:7.4.*' .setup.local --no-interaction --no-install
Set-Location .setup.local
composer update --no-interaction --prefer-dist
composer config bump-after-update false
composer config name horizon-emploi/backend
composer config description 'Backend Symfony du projet Horizon Emploi'
composer require 'php:~8.5.0' 'ext-pdo_pgsql:*' 'ext-fileinfo:*' 'symfony/orm-pack' 'symfony/security-bundle:7.4.*' 'symfony/validator:7.4.*' 'symfony/workflow:7.4.*' 'symfony/messenger:7.4.*' 'symfony/doctrine-messenger:7.4.*' 'symfony/clock:7.4.*' 'symfony/intl:7.4.*' --no-interaction
composer require --dev 'symfony/maker-bundle' 'phpunit/phpunit:12.5.*' --no-interaction
php bin/console make:entity Category --no-interaction
php bin/console make:user User --is-entity --identity-property-name=email --with-password --no-interaction --no-ansi
```
