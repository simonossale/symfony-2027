# PowerShell : vérification non destructive après installation.
php -v
php --ini
php --ri pdo_pgsql
composer --version
symfony -V
symfony check:requirements
symfony local:php:list
psql --version
pg_isready -h 127.0.0.1 -p 5432
git --version
# Ne pas considérer pg_isready comme une validation d'authentification.
