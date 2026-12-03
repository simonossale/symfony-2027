# Parcours pédagogique du chapitre 9

## 9.1 Organiser l’application et établir le modèle

Le squelette a été installé dans un dossier intermédiaire vide, puis ses fichiers d’application ont été repris ici. Les composants de production ont été choisis pour les usages de la mission. MakerBundle et PHPUnit appartiennent aux dépendances de développement. Symfony 7.4 reste contraint dans Composer et le lock fixe les versions installées.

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

Maker a créé `src/Entity/Category.php` et `src/Repository/CategoryRepository.php`, puis `src/Entity/User.php` et `src/Repository/UserRepository.php`. La génération de `User` a également modifié la configuration Security. Les deux commandes ont affiché `Success!`. Le répertoire intermédiaire permet d’observer les fichiers produits en répétant l’exercice sur un squelette indépendant.

Le mapping final reprend la structure générée et applique les noms et types UML. Ainsi l’utilisateur est stocké dans `app_user`, son identifiant est un `bigint identity` et son rôle devient un enum PHP. `UserRepository` convertit l’identifiant de connexion en email normalisé et ne charge que les comptes actifs. Les autres entités utilisent les repositories Doctrine standards pour la lecture d’objets. Les services de commande utilisent DBAL quand ils ont besoin du SQL PostgreSQL, de verrous explicites ou de mises à jour conditionnelles.

Lire ensuite `Registration::register()`. Le validateur contrôle toutes les données. Le rôle candidat est imposé par le service, le composant PasswordHasher calcule le hash, puis Doctrine écrit le compte et son profil dans une transaction. La contrainte unique neutralise les doublons concurrents. Le test d’intégration tente deux inscriptions avec la même adresse normalisée et vérifie qu’un seul profil subsiste.

Poursuivre avec `Recruitment::submit()`. Le verrou sur le profil sérialise les écritures d’un candidat. La clé stable identifie le dépôt d’une offre précise. Les droits gratuits sont bornés par le début du mois civil UTC et l’étape de débit partage la transaction avec la candidature, l’activité initiale et sa notification. PostgreSQL impose aussi le lien composite CV/propriétaire et réconcilie le compteur de crédits avec les allocations.

Les tests traversent le passage du 31 janvier au 1ᵉʳ février UTC, les cinq consommations gratuites, le sixième dépôt sans frais, puis le mode tarifé fictif avec répartition sur deux lots. Deux commandes Symfony lancées en parallèle attendent simultanément le verrou du profil. Elles obtiennent le même identifiant et génèrent une seule consommation.

## 9.2 Commandes et Messenger

Ouvrir `ExternalImport::import()` et le fixture `examples/offres-demo.json`. L’import valide la structure entière, normalise les champs et effectue un upsert sur l’identifiant de source et l’identifiant externe. Seul un instantané complet clôture les offres manquantes. L’export produit le catalogue du recruteur et ses compteurs dans un CSV. Il neutralise le préfixe des cellules interprétables comme formules par les tableurs.

Comparer `Notifications::enqueue()` et `NotificationDelivery`. La notification et le message sont écrits dans la même base. Une deuxième connexion PostgreSQL confirme leur invisibilité avant commit. Le worker consomme ensuite le message et fixe `sent_at` une seule fois. Le transport prévoit trois réessais et une file d’échec. Les rappels sont identifiés par l’entretien, son horaire et son destinataire, avec une fenêtre de 24 heures.

Ces extraits ont été obtenus lors de la démonstration sur une base PostgreSQL jetable.

```text
Fixtures fictives disponibles. Admin 1, recruteur 2, candidat 3, catégorie 1, offre 1, CV 1.
1 offres reçues, 0 clôturées (complet).
Candidature 1 enregistrée.
Candidature 1 enregistrée.
1|1|1|0
```

Les deux dépôts ont renvoyé le même identifiant. Après le passage du worker, PostgreSQL comptait une candidature, une consommation et une notification livrée. La file était vide.

## Exercices

1. Créer une offre locale et expliquer le refus d’une publication lorsque l’échéance est passée. Montrer quelle garde est portée par le service et quelle contrainte est portée par PostgreSQL.
2. Importer deux annonces, puis rejouer un instantané partiel avec une seule annonce. Passer l’instantané en mode complet et vérifier le changement de statut de l’offre absente.
3. Ajouter au test des entretiens deux plages contiguës, puis faire déborder la deuxième d’une minute. Observer la différence entre la validation du service et le refus direct de la base.
4. Expliquer, à partir des lignes de `credit_consumption`, pourquoi le retrait d’une candidature conserve son débit, tandis que l’échec définitif d’une analyse libère sa réservation.
