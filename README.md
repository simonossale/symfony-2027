# Symfony : Des bases aux projets professionnels
Édition 2027 • Simon P. Ossale

Ressources pédagogiques d'Horizon Emploi. Ce dépôt accompagne le livre : il contient les exemples, les solutions des quiz et exercices, les diagrammes UML et, progressivement, les six applications.

**État initial : chapitres 1 à 5.** Les projets complets, migrations, tests d’intégration et dépendances verrouillées seront ajoutés à mesure de leur développement. Les dossiers des réalisations non commencées sont des réservations, pas des applications exécutables.

## Lire et pratiquer

1. Sélectionner le tag Git `chapitre-01` à `chapitre-05` selon le chapitre étudié.
2. Suivre le README du chapitre dans `documentation/chapitres/`.
3. Résoudre les exercices dans le livre avant d’ouvrir `corriges/chapitre-NN/` sur la branche `main` pour les corrigés les plus récents. Les tags conservent les états du code par chapitre.

Les tags 01 à 05 correspondent aux ressources effectivement disponibles à la fin de chaque chapitre, pas à un clone complet d'une application Symfony. Le squelette est créé localement au chapitre 3 ; le chapitre 4 ajoute des contrôleurs au squelette.

## Organisation

- `projets/` : les six réalisations.
- `exemples/` : scripts indépendants.
- `corriges/` : réponses, solutions et fichiers associés.
- `documentation/chapitres/` : guide de chaque étape.
- `documentation/uml/` : diagrammes UML et dictionnaire de données d’Horizon Emploi (à partir du chapitre 5).
- `ressources/` : scripts et fichiers de démonstration.

## Versions et sécurité

PHP 8.5, Symfony 7.4 LTS, PostgreSQL 17. Les exemples PHP des chapitres précédents ont été testés sous PHP 8.4 ; voir les notes du chapitre. Ne jamais publier de secrets, de CV réels ou de données personnelles. Les services payants restent en mode test ; la tarification des candidatures dépend du cadre juridique.

Licence : à définir par l’auteur avant toute publication publique. Aucun droit de réutilisation supplémentaire n’est accordé par cette archive de préparation.
