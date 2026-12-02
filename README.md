# SYMFONY — Des bases aux projets professionnels

**Édition 2027 · Simon P. Ossale**

Bienvenue dans le dépôt officiel des ressources du livre. Retrouvez les exemples, les corrigés des exercices et les projets Horizon Emploi en suivant exactement l'ordre des chapitres.

## Commencer ici

- [Apprendre Symfony — chapitres 1 à 8](parcours-2027/README.md) : exemples, instructions, corrigés et UML.
- [Développer les six projets — chapitres 9 à 14](projets/README.md) : projets professionnels, à paraître progressivement.
- [Documentations officielles](parcours-2027/Documentations_officielles.md).

## Parties I et II — Démarrer et apprendre les bases

| Chapitre | Ressources | Corrigés |
| --- | --- | --- |
| 1. Découvrir et comprendre Symfony | [Consulter](parcours-2027/chapitre-01/README.md) | [Solutions PDF](parcours-2027/chapitre-01/corriges/Solutions.pdf) |
| 2. Les bases de PHP indispensables | [Consulter](parcours-2027/chapitre-02/README.md) | [Solutions PDF](parcours-2027/chapitre-02/corriges/Solutions.pdf) |
| 3. Installation, création et structure des projets Symfony | [Consulter](parcours-2027/chapitre-03/README.md) | [Solutions PDF](parcours-2027/chapitre-03/corriges/Solutions.pdf) |
| 4. Architecture MVC, routes, contrôleurs et Twig | [Consulter](parcours-2027/chapitre-04/README.md) | [Solutions PDF](parcours-2027/chapitre-04/corriges/Solutions.pdf) |
| 5. Doctrine ORM et relations entre entités | [Consulter](parcours-2027/chapitre-05/README.md) | [Solutions PDF](parcours-2027/chapitre-05/corriges/Solutions.pdf) |
| 6. Formulaires, CRUD, requêtes et fixtures | [Consulter](parcours-2027/chapitre-06/README.md) | [Solutions PDF](parcours-2027/chapitre-06/corriges/Solutions.pdf) |
| 7. Services, injection de dépendances et sécurité | [Consulter](parcours-2027/chapitre-07/README.md) | [Solutions PDF](parcours-2027/chapitre-07/corriges/Solutions.pdf) |
| 8. Analyser et modéliser une application | [Consulter](parcours-2027/chapitre-08/README.md) | [Solutions PDF](parcours-2027/chapitre-08/corriges/Solutions.pdf) |

## Partie III — Projets

| Chapitre | Projet | Disponibilité |
| --- | --- | --- |
| 9 | [Horizon Emploi Backend](projets/09-horizon-emploi-backend/README.md) | À venir |
| 10 | [Horizon Emploi API](projets/10-horizon-emploi-api/README.md) | À venir |
| 11 | [Horizon Emploi Symfony Full Stack](projets/11-horizon-emploi-symfony/README.md) | À venir |
| 12 | [Horizon Emploi React](projets/12-horizon-emploi-react/README.md) | À venir |
| 13 | [Horizon Emploi Next.js](projets/13-horizon-emploi-nextjs/README.md) | À venir |
| 14 | [Horizon Emploi SaaS et IA](projets/14-horizon-emploi-saas-ia/README.md) | À venir |

## Parties IV et V — À venir

| Chapitre | Sujet |
| --- | --- |
| 15 | Bonnes pratiques, tests et sécurité |
| 16 | Docker, Git et déploiement |
| 17 | De Symfony à Laravel |

Les ressources des annexes seront ajoutées lors de leur publication.

## Comment utiliser ce dépôt ?

1. Ouvrir le dossier du chapitre étudié, puis lire son README.
2. Reproduire les exemples dans votre environnement local. Les scripts PHP du chapitre 2 sont indépendants ; aux chapitres 3 à 7, construire la WebApp `horizon-emploi-learning`.
3. Réaliser les exercices du livre avant d'ouvrir le dossier `corriges/` du chapitre.
4. Étudier le [modèle UML d'Horizon Emploi](parcours-2027/chapitre-08/uml/README.md) au chapitre 8, puis créer le projet professionnel séparé au chapitre 9.

Pour récupérer les ressources en local :

```bash
git clone https://github.com/simonossale/symfony-2027.git
cd symfony-2027
```

Le dépôt contient des exemples et fichiers complémentaires, pas une application unique à lancer à sa racine. Les classes générées par MakerBundle et les migrations sont à produire en suivant le livre.

## Environnement

Symfony 7.4 LTS, PHP 8.5, PostgreSQL 17. Les 29 fichiers PHP livrés avec le parcours ont été contrôlés syntaxiquement ; les tests d'intégration Symfony/PostgreSQL restent à effectuer. Ne jamais publier les secrets locaux, les CV réels ou les données personnelles.

Les ressources des chapitres 1 à 8 sont disponibles. Les projets 9 à 14 sont des dossiers de présentation à ce stade, pas des applications exécutables.

---

Licence : à définir par l’auteur. Aucun droit supplémentaire de réutilisation n'est accordé par ce dépôt.

Historique éditorial : [ancienne organisation archivée](https://github.com/simonossale/symfony-2027/tree/archive/avant-reorganisation-2027). Pour suivre le livre, rester sur la branche `main`.
