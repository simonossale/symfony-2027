# Instructions pour Codex — Symfony 2027

## Mission et périmètre
Dépôt pédagogique du livre « SYMFONY — Des bases aux projets professionnels », édition 2027. Développer des applications réelles, reproductibles et testées, puis fournir les preuves permettant à l'auteur de rédiger le livre. Langue des explications et rapports : français ; noms du code : anglais. Le répertoire parcours-2027/chapitre-01 à chapitre-08 est validé ; ne pas le modifier sans autorisation. Ne pas transformer le dépôt lecteur en espace d'archives éditoriales.

## Socle technique
- Symfony 7.4 LTS (contraindre 7.4.*), PHP 8.5 comme environnement cible, Composer 2, PostgreSQL 17, Doctrine ORM/Migrations ; vérifier les versions réellement installées et la compatibilité avant toute installation.
- Windows PowerShell : commandes reproductibles ; Linux/Docker pour CI si nécessaire. PostgreSQL local et bases de tests jetables par défaut. Neon facultatif pour validation et démonstration ; Render Free pour hébergement ultérieur.
- Respecter conventions Symfony, PSR-12, typage, injection de dépendances, migrations versionnées, validation, transactions, droits d'accès, tests PHPUnit. Privilégier simplicité et lisibilité ; pas d'architecture artificiellement complexe.
- Pas de secrets, identifiants de connexion, fichiers CV réels, données personnelles ni paiements réels dans Git, rapports, logs ou fixtures. Utiliser .env.local ignoré et des valeurs d'exemple ; ne jamais lire ou exposer les secrets inutiles.
- Aucun service payant, appel IA facturable, déploiement cloud, modification de production ni migration destructive sans autorisation explicite. Les tests utilisent des fakes et une base PostgreSQL isolée. Ne pas utiliser de données de production.

## Collaboration Git
- Travailler sur feat/chapitre-09-backend pour le chapitre 9 ; vérifier git status et git branch avant modification. Ne jamais écraser des modifications locales non liées ; ne pas force-push ni réécrire l'historique.
- Ne pas pousser vers main ou fusionner sans validation explicite. Réaliser des commits cohérents après contrôles ; pousser la branche de travail pour permettre une revue distante lorsque l'utilisateur le demande.
- Ne pas modifier les chapitres validés, les projets 10 à 14 ou les archives pour la tâche 09. Ne pas déplacer les chemins existants. Ne pas committer vendor, node_modules, caches, logs, fichiers d'environnement locaux, secrets ou captures sensibles.
- Respecter les instructions AGENTS.md plus spécifiques dans les projets.

## Critères de livraison
Avant de déclarer un lot terminé : lister les fichiers modifiés et commandes exécutées, versions réelles, résultats exacts des tests (succès, échec, non exécuté), migrations, limitations, écarts au modèle et étapes suivantes. Aucun test ni résultat inventé. Chaque exemple du livre doit découler du code réellement exécuté ; fournir commandes PowerShell, sorties nettoyées et explications. Les manuscrits Word/PDF restent gérés dans le projet ChatGPT ; l'auteur valide la publication. Ne pas considérer un lint comme un test d'intégration.
