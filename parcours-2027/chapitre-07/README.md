# Chapitre 7. Services, injection de dépendances et sécurité

Copier src/Service et ServiceDemoController. Exécuter make:user et make:security:form-login. Appliquer les migrations. Créer un compte de test par security:hash-password et psql comme expliqué dans le livre ; ajouter IsGranted aux contrôleurs CRUD, ainsi qu’à SkillController et CompanySearchController. Garder la configuration security.yaml générée et ajouter la hiérarchie de rôles. Tester avec un compte local ; ne pas déployer cette application.

Les corrigés sont dans corriges/. Les résultats Symfony et PostgreSQL sont à vérifier sur votre installation.

## Ressources

- [Corrigés des quiz et exercices (PDF)](corriges/Solutions.pdf).
- [Contrôleur et service](src/).

[Chapitre précédent](../chapitre-06/README.md) · [Retour au parcours](../README.md) · [Chapitre suivant](../chapitre-08/README.md)
