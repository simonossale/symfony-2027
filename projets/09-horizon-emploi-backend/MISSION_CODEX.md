# Mission de développement — chapitre 9

Lire AGENTS.md à la racine et dans ce dossier. Démarrer sur la branche feat/chapitre-09-backend. Réaliser le backend complet du chapitre 9, par lots vérifiables ; ne pas s'arrêter à un plan ou à une liste de fichiers.

## Lot 0 — environnement et traçabilité
Vérifier git status, PHP, Composer, Symfony CLI si disponible, pdo_pgsql, PostgreSQL local ou Docker. Relever les versions et les éventuels blocages. Lire le modèle publié. Créer un tableau classe/table, association A01–A51, contraintes et scénarios UC01–UC40, avec couverture prévue par chapitre et tests. Les scénarios hors chapitre 9 doivent être identifiés comme reportés, non comme implémentés. Conserver la traçabilité dans docs/traceabilite-uml.md. Installer le squelette dans ce dossier en préservant les fichiers existants, verrouiller les dépendances, configurer la base locale (horizon_emploi_backend) et une base de test séparée. Préparer .env.example sans secrets et commandes PowerShell. Ne jamais utiliser les credentials Neon sans autorisation spécifique.

## Lot 1 — identité et catalogue
Implémenter les 10 entités des deux premiers domaines, enums et repositories nécessaires. Respecter les associations dépendant de droits (les créer au lot 3 si nécessaires pour la FK complète). Utiliser MakerBundle lorsque pertinent et consigner les commandes exactes, puis compléter le mapping, contraintes et tests. Prévoir l'ordre de migrations selon les dépendances réelles. Démontrer l'inscription candidat transactionnelle, les rôles, le catalogue et les offres internes/externes, CV et favoris.

## Lot 2 — recrutement
Implémenter Application, ApplicationActivity, Interview, Notification ; règles de statut, droits, historique et rendez-vous. Définir les services métier, tests négatifs et transactions. Traiter les dépendances vers tarifs/droits au lot 3, ne pas simuler une candidature réussie si le débit requis n'est pas implémenté.

## Lot 3 — droits, paiements, IA, administration
Implémenter les 12 entités restantes et associations avec les invariants du modèle. Tester le quota gratuit UTC, réservations et consommations, erreurs, idempotence, concurrence, bénéficiaires, historiques, politiques désactivées par défaut ; interfaces et doubles déterministes pour prestataires. Ne pas appeler de prestataire ni déclencher de paiement/IA réel. Compléter la traçabilité des 26 classes et 51 associations, vérifier les 40 scénarios et délimiter ceux des chapitres suivants.

## Lot 4 — commandes et automatisations
Développer fixtures fictives (test/dev uniquement), import d'offres depuis une source de démonstration contrôlée, export autorisé, clôture des offres expirées, rappels, notifications et Messenger avec réessais et idempotence. Aucun service cloud permanent. Tester échecs, doublons et synchronisation partielle.

## Lot 5 — validation et restitution
Exécuter réellement les tests et migrations PostgreSQL sur une base isolée. Mettre en place un workflow CI dédié au chemin de ce projet, permissions minimales, runner standard, PostgreSQL 17 jetable, aucune publication automatique. Actualiser le README d'installation après exécution. Fournir docs/rapport-technique.md : versions, fichiers, commandes réellement exécutées et résultats, tests par règle, écarts et limites. Fournir docs/parcours-pedagogique.md : séquence de construction, commandes Maker, explications des changements, sorties réellement obtenues, exemples à reprendre dans le livre et pistes d'exercices. Ne pas rédiger les chapitres Word/PDF ici. Signaler ce qui reste non testé. Ne pas fusionner vers main. Préparer un commit de travail cohérent et donner à l'auteur la commande de push de la branche, sauf autorisation de pousser déjà donnée.
