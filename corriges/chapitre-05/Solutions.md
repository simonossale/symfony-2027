# Chapitre 5. Analyser et modéliser une application — Corrigés

## Réponses au quiz

1. L'entreprise cliente n’a ni compte ni espace ; les recruteurs gèrent ses informations.
2. Un acteur interagit avec le système ; une classe représente un concept du domaine.
3. Non. C’est une vérification interne du scénario de dépôt.
4. Une offre peut recevoir zéro, une ou plusieurs candidatures.
5. Du côté N : chaque ligne référence son parent.
6. Par la table `candidate_skill`, avec deux clés étrangères et une clé primaire composée.
7. Une contrainte `UNIQUE(candidate_id, job_offer_id)`.
8. Pour interdire l’utilisation du document privé d’un autre utilisateur ; une clé étrangère composite renforce cette règle.
9. Les droits gratuits, les lots de crédits universels et les droits de prestations, en distinguant leurs types.
10. Pour éviter une candidature enregistrée sans consommation requise, ou des crédits consommés sans candidature.

## Exercice 5.1

Cas UC08 : Gérer ses favoris. L’acteur est le candidat authentifié. Il choisit une offre, le système vérifie son accès, puis enregistre le favori. Le candidat retrouve sa liste et peut retirer un favori. Si la paire existe, aucun second enregistrement n’est créé.

La classe `Favorite` porte la date d’enregistrement et relie `CandidateProfile` et `JobOffer`. Les deux références sont obligatoires. La contrainte `UNIQUE(candidate_id, job_offer_id)` interdit le doublon.

## Exercice 5.2

Dans le modèle complet d’Horizon Emploi, une offre référence zéro ou une entreprise et zéro ou un utilisateur responsable. Une entreprise ou un utilisateur peuvent être liés à plusieurs offres.

| Association | Multiplicités |
|---|---|
| JobOffer.company | JobOffer 0..* ; Company 0..1 |
| JobOffer.responsibleRecruiter | JobOffer 0..* ; User 0..1 |

La multiplicité globale tient compte des offres externes. Une offre interne exige toutefois une entreprise et un responsable ayant le rôle recruteur. La contrainte conditionnelle appartient au modèle et sera imposée par la validation métier et les contraintes adaptées.

Les associations A06 et A08 des [diagrammes UML complets](../../documentation/uml/) permettent de vérifier le dessin.

## Exercice 5.3

Les deux demandes doivent être traitées dans des transactions concurrentes correctement verrouillées. Chaque demande vérifie l’offre, le propriétaire du CV et l’absence de candidature identique. Les droits sont ensuite contrôlés sous verrou du candidat ou du droit mensuel.

1. La première transaction utilise le cinquième droit gratuit et enregistre la candidature, l’activité et la consommation.
2. La seconde attend, relit le compteur à jour et constate que le quota est épuisé.
3. Si les frais sont interdits ou désactivés, la candidature peut être déposée sans débit payant.
4. Si les frais sont autorisés et activés, les crédits universels nécessaires doivent être disponibles ; sinon le dépôt est refusé sans écriture partielle.

**Contraintes à prévoir :** un droit FREE_APPLICATION unique par candidat et mois, un compteur compris entre zéro et le quota, une candidature unique par candidat et offre, et des clés d’opération et d’allocation empêchant les répétitions de débit.

Le verrou doit être détenu jusqu’à la validation de la transaction. Une erreur annule toutes les écritures de ce dépôt. Le résultat est indépendant du nombre d’appels concurrents.

Ces solutions constituent des modèles de conception. Les migrations et les tests de concurrence restent à exécuter.
