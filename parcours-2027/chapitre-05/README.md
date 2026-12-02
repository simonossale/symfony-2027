# Chapitre 5. Doctrine ORM et relations entre entités

Générer Skill (name string 120 non nullable), Company (name string 160), JobOffer (title string 180), CompanyContact (email string 180). Appliquer la première migration pour Skill avant les autres entités. Puis ajouter JobOffer.company ManyToOne non nullable, inverse Company.jobOffers sans orphanRemoval ; CompanyContact.company OneToOne non nullable sans inverse ; JobOffer.skills ManyToMany unidirectionnelle vers Skill. Appliquer la seconde migration. Copier le contrôleur Skill, SkillType et le template depuis ce dossier. Les fichiers Skill et SkillRepository illustrent le résultat initial de Maker.

Les corrigés sont dans corriges/. Les résultats Symfony et PostgreSQL sont à vérifier sur votre installation.

## Ressources

- [Corrigés des quiz et exercices (PDF)](corriges/Solutions.pdf).
- [Fichiers PHP](src/) · [Formulaire Twig](templates/).

[Chapitre précédent](../chapitre-04/README.md) · [Retour au parcours](../README.md) · [Chapitre suivant](../chapitre-06/README.md)
