# Horizon Emploi Backend — Chapitre 9

## Sources de vérité
Depuis la racine du dépôt, lire intégralement avant implémentation :
- parcours-2027/chapitre-08/uml/README.md
- parcours-2027/chapitre-08/uml/dictionnaire.json (classes, tables, opérations, contraintes et groupes)
- parcours-2027/chapitre-08/uml/registre_associations.csv
- parcours-2027/chapitre-08/uml/registre_cas_utilisation.csv
- parcours-2027/chapitre-08/uml/Schema_logique_PostgreSQL.md
- Atlas_classes.pdf, Atlas_cas_utilisation.pdf, Synthese_classes.pdf si accessibles (même répertoire).
Ces ressources sont celles publiées après validation du chapitre 8 ; elles conservent les anciennes mentions « V5 - à valider ». Ne pas modifier ces sources ni supposer qu'une incohérence est résolue. Relever les écarts et demander une décision seulement lorsqu'ils empêchent une implémentation sûre ; avancer sur le reste. Ne pas inventer d'entité métier. Les chapitres 4 à 7 utilisent un modèle d'apprentissage différent.

## Périmètre
9.1 Organisation du backend et implémentation du modèle métier.
9.2 Commandes, automatisations et Symfony Messenger.
Créer une nouvelle application dans ce dossier (pas de sous-projet imbriqué). Composer skeleton Symfony 7.4.*, pas de --webapp si les dépendances ne sont pas nécessaires. Ne pas supprimer le README ni AGENTS.md existants : si l'installateur exige un répertoire vide, générer dans un dossier temporaire voisin puis intégrer de façon contrôlée. Ne pas développer l'API REST publique du ch. 10, les frontends des ch. 11–13, ni les intégrations réelles de paiement et IA du ch. 14. Préparer les abstractions, invariants et doubles de test nécessaires.

## Modèle de référence
26 entités, 51 associations, 40 cas d'utilisation, 4 acteurs humains : visiteur, candidat, recruteur, administrateur. Entreprise cliente = entité, pas compte utilisateur. Domaines du dictionnaire :
- Identité et profils : User, CandidateProfile, CareerEntry, Skill, Resume.
- Catalogue : Company, Category, JobOffer, ExternalJobSource, Favorite.
- Recrutement : Application, ApplicationActivity, Interview, Notification.
- Paiements et crédits : Plan, Subscription, Order, Payment, PaymentRefund, Entitlement, CreditConsumption, ServiceTariff, WebhookEvent.
- IA : AiAnalysis, AiUsage.
- Administration : PlatformSetting.
Utiliser les noms et types du schéma (dont app_user, recruitment_order, bigint identity, timestamptz, jsonb). Les tables de liaison ne sont pas de nouvelles entités métier. Démontrer la génération MakerBundle puis les ajustements nécessaires ; documenter le code obtenu. Préserver les contraintes SQL non exprimables directement en ORM via migrations explicites et tests d'intégration. Éviter les suppressions en cascade des historiques.

## Invariants prioritaires
- Email normalisé unique ; inscription candidat et profil atomiques, jamais choix libre du rôle. Hachage Symfony Security ; aucun hash sérialisé.
- CV privé, versionné et immuable ; vérifier la propriété par contrainte et service, jamais de CV réel dans fixtures. Une candidature par candidat/offre ; offres externes avec redirection, sans candidature interne.
- 5 candidatures gratuites par mois civil UTC, sans report, priorité au droit FREE_APPLICATION ; crédits universels distincts du quota gratuit, suivant le modèle publié. Frais de candidature désactivés par défaut : en mode interdit/non validé, aucun blocage payant après le quota. Ne pas activer la tarification sans validation juridique. Transactions atomiques, verrous ordonnés, unicité et idempotence ; retrait sans restitution.
- Droits et bénéficiaires XOR, montants en unités mineures, tarifs versionnés, snapshots immuables, webhooks vérifiés et idempotents ; doubles de test uniquement au chapitre 9. Aucun secret dans PlatformSetting.
- IA candidat seulement si service autorisé ; crédits universels réservés/confirmés/restitués sur échec définitif ; IA interne financée par l'agence. Jamais de décision d'embauche automatisée. Revue humaine obligatoire.
- États et permissions conformes aux scénarios UML ; notes internes jamais accessibles au candidat ; éviter le chevauchement d'entretiens. Notifications après commit, retries idempotents. Ne pas clôturer les offres lors d'une synchronisation externe partielle.

## Validation
Tester chaque lot dans une base jetable PostgreSQL 17, distincte de horizon_emploi_backend et de toute base existante. Vérifier la cible de DATABASE_URL avant migrations ; aucune purge ni drop hors base de test explicitement identifiée. Exécuter composer validate --strict, composer audit, php bin/console lint:container, doctrine:schema:validate (expliquer les éventuels écarts dus aux contraintes SQL manuelles), migrations sur base vide, PHPUnit ; consigner commandes et sorties réelles. Tester contraintes, transactions, concurrence/idempotence, règles de droits et cas négatifs ; ne pas remplacer PostgreSQL par SQLite pour les tests SQL spécifiques. Configurer CI GitHub Actions sur branche/PR avec PostgreSQL 17 temporaire, sans secret cloud ni déploiement automatique, une fois le code exécutable.
