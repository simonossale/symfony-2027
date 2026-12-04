# Migrations de reconstruction — Identité et profils

Références pédagogiques générées et exécutées par l'auteur le 4 décembre 2026 dans son projet local indépendant horizon-emploi-backend, PostgreSQL 17.11. Sources : fichiers PHP et sorties PowerShell/psql transmis par l'auteur.

- Version20261204162138.php : migration générée avec make:migration --formatted ; 21 instructions SQL exécutées.
- Version20261204163254.php : migration vide générée avec doctrine:migrations:generate, puis complétée avec six CHECK ; 6 instructions SQL exécutées.

Contrôles locaux rapportés : 5 entités mappées, mapping valide (--skip-sync), 2 migrations exécutées, 0 nouvelle, 0 exécutée indisponible ; 6 tables applicatives et une table de suivi Doctrine. Les sorties psql confirment les colonnes, clés étrangères, index et six CHECK. Le test transactionnel INSERT INTO skill (name) VALUES ('symfony') a réussi ; INSERT INTO skill (name) VALUES (' Symfony ') a été refusé par chk_skill_name ; ROLLBACK a annulé les insertions.

## Utilisation dans le livre
Ces deux fichiers servent exclusivement à comparer le résultat des migrations du lecteur. Ils sont conservés hors du dossier migrations/ configuré dans Doctrine pour ne pas entrer en conflit avec les quatre migrations du backend de référence. Ne pas les copier dans migrations/ du projet complet, ni les exécuter sur une base déjà migrée. Générer ses propres versions, relire le SQL et utiliser une base locale dédiée. Les noms d'index automatiques et les horodatages peuvent varier. Attention : le down() de la première version supprime des tables et leurs données ; la seconde version est irréversible.

## Périmètre de validation
La structure du premier domaine a été reconstruite et inspectée ; les tests fonctionnels des services, les contraintes inter-domaines et les triggers de protection des historiques seront introduits ultérieurement. Les cinq autres CHECK ont été constatés dans le catalogue PostgreSQL mais leurs cas négatifs n'ont pas été transmis. Aucun test supplémentaire n'est revendiqué. Les migrations de référence de Codex restent inchangées. La reconstruction doit être poursuivie avant validation globale du chapitre.
