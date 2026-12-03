# Chapitre 9. Horizon Emploi Backend

L’application couvre le modèle métier du recrutement, sa persistance PostgreSQL et les automatisations locales. Les commandes ci-dessous s’exécutent depuis ce dossier avec PowerShell.

[Modèle UML du chapitre 8](../../parcours-2027/chapitre-08/uml/README.md) · [Traçabilité](docs/traceabilite-uml.md) · [Rapport technique](docs/rapport-technique.md) · [Parcours pédagogique](docs/parcours-pedagogique.md)

## Installation locale

Il faut PHP 8.5 avec `pdo_pgsql`, `fileinfo`, `mbstring` et les extensions requises par Composer, Composer 2 et PostgreSQL 17. Symfony CLI est facultatif. Le compte PostgreSQL doit avoir accès à la base locale dédiée `horizon_emploi_backend` et le droit d’y créer l’extension `btree_gist`. Installer d’abord l’extension avec un rôle habilité si nécessaire.

```powershell
php -v
php -m
composer --version
psql --version
composer install --no-interaction --prefer-dist
if (-not (Test-Path -LiteralPath .env.local)) {
    Copy-Item -LiteralPath .env.example -Destination .env.local
}
```

Renseigner le rôle PostgreSQL local et le mot de passe encodé pour l’URL dans `.env.local`. La commande suivante remplit `APP_SECRET` si la valeur est vide. Contrôler ensuite le nom de base et la version avant de migrer.

```powershell
$localConfig = Get-Content -Raw -LiteralPath .env.local
if ($localConfig -match '(?m)^APP_SECRET=\r?$') {
    $horizonSecret = php -r 'echo bin2hex(random_bytes(32));'
    $localConfig -replace '(?m)^APP_SECRET=\r?$', "APP_SECRET=$horizonSecret" |
        Set-Content -Encoding ascii -LiteralPath .env.local -NoNewline
    Remove-Variable horizonSecret
}
Remove-Variable localConfig
php bin/console dbal:run-sql "SELECT current_database(), current_setting('server_version')"
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console lint:container
```

## Démonstration

Le jeu de données local contient des adresses réservées à l’exemple et un fichier PDF synthétique. Reprendre les six identifiants affichés par `horizon:demo:load`. Dans une base vide, le jeu de données utilisé pour la validation a produit les identifiants des exemples suivants.

```powershell
php bin/console horizon:demo:load
php bin/console horizon:offers:import 1 demo 1 examples/offres-demo.json
php bin/console horizon:demo:submit 3 1 1
php bin/console messenger:consume async --limit=1 --time-limit=10
$export = Join-Path 'var' ('offres-' + [guid]::NewGuid().ToString('N') + '.csv')
php bin/console horizon:offers:export 2 $export
Get-Content -Encoding UTF8 -LiteralPath $export
php bin/console horizon:offers:expire
php bin/console horizon:interviews:remind
```

Le worker distribue les notifications internes dans la boîte du destinataire. La file utilise la même connexion Doctrine que la transaction métier. Le chapitre 14 raccordera les canaux et prestataires externes.

## Tests avec PostgreSQL 17

Utiliser une base jetable appelée `horizon_emploi_backend_test`. Renseigner son URL dans `.env.test.local` ou via la variable d’environnement `DATABASE_URL`. Le nom et la version sont contrôlés avant toute écriture de PHPUnit. Les tests créent des données fictives distinctes et peuvent être rejoués dans cette base de test.

```powershell
$env:APP_ENV = 'test'
php bin/console dbal:run-sql "SELECT current_database(), current_setting('server_version')"
php bin/console doctrine:migrations:migrate --no-interaction
composer validate --strict
composer audit
php bin/console lint:container
php bin/console doctrine:schema:validate --skip-sync
php vendor/bin/phpunit
Remove-Item Env:APP_ENV
```

La comparaison complète Doctrine affiche les écarts avec les contraintes SQL manuelles. Les migrations constituent la source du schéma réel. Le rapport technique détaille les différences et présente les tests qui exercent ces contraintes.

[Retour aux projets](../README.md) · [Accueil du dépôt](../../README.md)
