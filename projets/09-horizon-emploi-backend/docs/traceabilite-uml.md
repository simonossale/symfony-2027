# Traçabilité du modèle du chapitre 8

Les registres CSV et le dictionnaire V5 concordent pour les 51 associations et les 40 scénarios. L’atlas des classes (14 pages), l’atlas des cas d’utilisation (7 pages) et la synthèse (7 pages) ont complété la lecture du schéma logique. Les quatre acteurs humains sont le visiteur, le candidat, le recruteur et l’administrateur. Une entreprise est une entité du catalogue.

[Sources UML publiées](../../../parcours-2027/chapitre-08/uml/README.md)

## Classes, tables et contraintes

Les quatre migrations de référence créent les tables métier, ajoutent les contraintes PostgreSQL, créent le transport Messenger et contrôlent les références et écritures comptables. Le mapping Doctrine couvre chaque classe. Les descriptions des contraintes ci-dessous viennent du dictionnaire publié. Le [parcours de reconstruction](parcours-pedagogique.md) indique les opérations, les signatures PHP et les ajouts SQL à reproduire à chaque étape.

| Domaine | Classe | Table | Lot | Contraintes du modèle |
| --- | --- | --- | --- | --- |
| Identité et profils | User | `app_user` | 1 | Email normalisé unique ; rôle unique CANDIDATE, RECRUITER ou ADMIN. Prénom, nom et téléphone communs. Profil candidat créé en transaction si rôle candidat ; pas de profil recruteur. Hash jamais sérialisé. Un changement de rôle ne doit pas invalider une affectation ou un historique existant. |
| Identité et profils | CandidateProfile | `candidate_profile` | 1 | user_id unique ; rôle CANDIDATE. Relations compétences via candidate_skill (PK composite). |
| Identité et profils | CareerEntry | `career_entry` | 1 | Type EXPERIENCE ou EDUCATION ; organization reprend employer ou institution ; title reprend title ou degree. Date de fin >= date de début si renseignée. Accès réservé au candidat propriétaire. Deux rubriques UI distinctes. |
| Identité et profils | Skill | `skill` | 1 | Nom normalisé unique ; pas de suppression des profils/offres lors de suppression d’un lien. |
| Identité et profils | Resume | `resume` | 1 | UQ(candidate_id, version) ; UQ(id, candidate_id) ; version et taille > 0. Fichier privé, contenu immuable après dépôt. |
| Catalogue des offres | Company | `company` | 1 | Entreprise sans authentification. Désactivation plutôt que suppression des références historiques. |
| Catalogue des offres | Category | `category` | 1 | Slug unique ; ne pas supprimer une catégorie référencée. |
| Catalogue des offres | JobOffer | `job_offer` | 1 | Locale : entreprise et recruteur responsable obligatoires ; source externe, identifiant et URL absents. Externe : source, identifiant et URL obligatoires ; candidature interne interdite. UQ(source, external_id). Slug unique. Publication locale avec échéance future. Relation publicationEntitlement facultative, uniquement droit PUBLICATION du même bénéficiaire ; réouverture sans nouveau débit. Responsable : User ROLE_RECRUITER autorisé ; distinct du créateur (User). |
| Catalogue des offres | ExternalJobSource | `external_job_source` | 1 | Code unique ; secrets en configuration protégée ; URL externe HTTPS autorisée. |
| Catalogue des offres | Favorite | `favorite` | 1 | UQ(candidate_id, job_offer_id). Lien supprimable par le candidat. |
| Recrutement | Application | `application` | 2 | UQ(candidate_id, job_offer_id) ; FK composite (resume_id, candidate_id) vers Resume(id,candidate_id). submission_key unique côté serveur. charged_credits >= 0 ; tarif requis si > 0. Statuts terminaux non modifiables. Retrait sans restitution. |
| Recrutement | ApplicationActivity | `application_activity` | 2 | Type NOTE ou STATUS_CHANGE. NOTE : acteur humain habilité obligatoire, message non vide, visibilité INTERNAL, statuts NULL. STATUS_CHANGE : new_status obligatoire, previous_status NULL seulement à la création, acteur NULL uniquement événement système autorisé, message = motif facultatif ; visibilité CANDIDATE ou INTERNAL selon règle, motif interne non exposé. Journal append-only ; décisions finales humaines ; aucune note interne dans les DTO candidat. |
| Recrutement | Interview | `interview` | 2 | Durée > 0 ; date future à la planification ; pas de chevauchement du recruteur (verrou + contrôle). Recruteur habilité pour la candidature. Le recruteur est un User habilité ROLE_RECRUITER. |
| Recrutement | Notification | `notification` | 2 | event_key unique par notification logique (inclure destinataire) ; émission après commit ; retries idempotents. |
| Paiements et crédits | Plan | `plan` | 3 | Code unique ; prix en unité mineure >= 0, quota > 0, devise ISO ; kind PUBLICATION, FEATURED ou UNIVERSAL_CREDIT ; durée positive si renseignée ; interval_unit pour récurrence. |
| Paiements et crédits | Subscription | `subscription` | 3 | Bénéficiaire XOR entreprise/candidat. UQ(provider, provider_subscription_id) si renseigné ; contrat et prix figés dans plan_snapshot ; period_end > period_start. Renouvellement par commande distincte. |
| Paiements et crédits | Order | `recruitment_order` | 3 | Bénéficiaire XOR ; UQ(reference), UQ(invoice_reference) si renseignée ; UQ(subscription_id,billing_period_start) pour renouvellements. createdBy NULL uniquement renouvellement automatique. Plan snapshot immuable ; cible offre requise pour FEATURED. Un paiement réussi maximum ; même bénéficiaire que l’abonnement. |
| Paiements et crédits | Payment | `payment` | 3 | UQ(provider, provider_payment_id) si renseigné ; index unique partiel sur order_id pour paiement capturé (inclut remboursé). Montant/devise identiques à commande. 0 <= refunded_minor <= amount_minor ; total confirmé des remboursements. |
| Paiements et crédits | PaymentRefund | `payment_refund` | 3 | UQ(request_key) ; UQ(payment_id,provider_refund_id) si renseigné ; montant > 0 ; somme confirmée + réservée <= montant capturé. Statuts PENDING, SUCCEEDED, FAILED. Révocation des droits restants après confirmation ; traitement partiel manuel, historique conservé. |
| Paiements et crédits | Entitlement | `entitlement` | 3 | Bénéficiaire XOR entreprise/candidat. FREE_APPLICATION : candidat seul, order_id et job_offer_id NULL, month_start obligatoire (premier jour mois civil UTC), quota=5, valid_from et valid_until bornent le mois UTC [début, fin), pas de report ; UQ partielle(candidate_id,month_start) WHERE kind=FREE_APPLICATION. Autres droits : order_id obligatoire, month_start NULL, UQ(order_id,kind), même bénéficiaire que la commande payée vérifiée. UNIVERSAL_CREDIT : candidat seul, aucune offre ; PUBLICATION : entreprise, multi-offres ; FEATURED : entreprise, offre obligatoire égale à Order.jobOffer. 0 <= used <= quota ; valid_until > valid_from si renseignée ; used inclut réservations actives. Le quota gratuit est prioritaire ; tarification des candidatures désactivée si interdite/non validée, aucun blocage payant. |
| Paiements et crédits | CreditConsumption | `credit_consumption` | 3 | Source Entitlement obligatoire, cible XOR Application/AiAnalysis. units > 0 ; allocation_key unique, operation_key commun aux lots. UQ partielles (application_id,entitlement_id) et (analysis_id,entitlement_id). FREE_APPLICATION : application seule, units=1, COMMITTED, une seule allocation gratuite par candidature et pas de cumul avec crédits payants. UNIVERSAL_CREDIT : même candidat, lots actifs ; IA uniquement droits universels. Réservation/confirmation/restitution transactionnelles sous verrou, RESERVED/COMMITTED/RELEASED ; pas de suppression ni double restitution ; lot expiré non rendu disponible. Retrait de candidature sans restitution. En mode frais interdits, aucune allocation payante requise après quota. |
| Paiements et crédits | ServiceTariff | `service_tariff` | 3 | UQ(service_code, version) ; crédit > 0 ; périodes non chevauchantes par service ; tarif immuable une fois utilisé. Codes APPLICATION_EXTRA, CV_ANALYSIS, CV_ADVICE, COVER_LETTER, INTERVIEW_PREP, MATCH_FACTS, JOB_SEARCH, ASSISTANT. |
| Paiements et crédits | WebhookEvent | `webhook_event` | 3 | UQ(provider, external_event_id). Signature et authenticité vérifiées avant traitement ; références/montant/devise vérifiés ; payload minimisé et durée de conservation définie. |
| Intelligence artificielle | AiAnalysis | `ai_analysis` | 3 | request_key unique ; charged_credits >= 0, tarif requis si > 0. Si application fournie, CV et offre concordent ; accès selon propriétaire/périmètre. Agence : zéro crédit candidat. Résultat non décisionnel ; revue humaine avant publication/envoi. |
| Intelligence artificielle | AiUsage | `ai_usage` | 3 | UQ(analysis_id, attempt_no) ; tentative positive ; tokens et coût estimé non négatifs ; devise si coût renseigné. Une tentative = un appel fournisseur ; coût réel peut différer. |
| Administration | PlatformSetting | `platform_setting` | 3 | Code unique, version optimiste ; valeur validée par schéma et liste de clés permises. Aucun secret. Paramètres de légalité, limites IA internes, activation des services ; changement par admin habilité et journalisé. |

## Associations

Les associations unitaires utilisent des clés étrangères sans suppression en cascade. A42 et A43 utilisent les deux tables de liaison à clé primaire composite. A13 possède aussi une clé étrangère composite portant l’identifiant du profil. La colonne de publication A10 et les tarifs A45/A46 créent des dépendances entre lots.

| ID | Source | Cible | Rôle | Multiplicités source → cible | Origine V4 |
| --- | --- | --- | --- | --- | --- |
| A01 | CandidateProfile | User | `user` | 0..1 → 1 | R01 |
| A02 | CareerEntry | CandidateProfile | `candidate` | 0..* → 1 | R03 |
| A03 | Resume | CandidateProfile | `candidate` | 0..* → 1 | R05 |
| A04 | Favorite | CandidateProfile | `candidate` | 0..* → 1 | R06 |
| A05 | Application | CandidateProfile | `candidate` | 0..* → 1 | R07 |
| A06 | JobOffer | Company | `company` | 0..* → 0..1 | R09 |
| A07 | JobOffer | Category | `category` | 0..* → 1 | R10 |
| A08 | JobOffer | User | `responsibleRecruiter` | 0..* → 0..1 | R11 |
| A09 | JobOffer | ExternalJobSource | `externalSource` | 0..* → 0..1 | R12 |
| A10 | JobOffer | Entitlement | `publicationEntitlement` | 0..* → 0..1 | R13 |
| A11 | Favorite | JobOffer | `jobOffer` | 0..* → 1 | R14 |
| A12 | Application | JobOffer | `jobOffer` | 0..* → 1 | R15 |
| A13 | Application | Resume | `resume` | 0..* → 1 | R16 |
| A14 | Interview | Application | `application` | 0..* → 1 | R17 |
| A15 | Interview | User | `recruiter` | 0..* → 1 | R18 |
| A16 | ApplicationActivity | Application | `application` | 0..* → 1 | R19 |
| A17 | ApplicationActivity | User | `actor` | 0..* → 0..1 | R20 |
| A18 | Notification | User | `recipient` | 0..* → 1 | R23 |
| A19 | Order | Company | `company` | 0..* → 0..1 | R24 |
| A20 | Order | CandidateProfile | `candidate` | 0..* → 0..1 | R25 |
| A21 | Subscription | Company | `company` | 0..* → 0..1 | R26 |
| A22 | Subscription | CandidateProfile | `candidate` | 0..* → 0..1 | R27 |
| A23 | Entitlement | Company | `company` | 0..* → 0..1 | R28 |
| A24 | Entitlement | CandidateProfile | `candidate` | 0..* → 0..1 | R29 |
| A25 | Order | Plan | `plan` | 0..* → 1 | R30 |
| A26 | Order | Subscription | `subscription` | 0..* → 0..1 | R31 |
| A27 | Order | User | `createdBy` | 0..* → 0..1 | R32 |
| A28 | Order | JobOffer | `jobOffer` | 0..* → 0..1 | R33 |
| A29 | Subscription | Plan | `plan` | 0..* → 1 | R34 |
| A30 | Payment | Order | `order` | 0..* → 1 | R35 |
| A31 | Entitlement | Order | `order` | 0..* → 0..1 | R36 |
| A32 | Entitlement | JobOffer | `jobOffer` | 0..* → 0..1 | R37 |
| A33 | WebhookEvent | Payment | `payment` | 0..* → 0..1 | R38 |
| A34 | AiAnalysis | User | `requestedBy` | 0..* → 1 | R39 |
| A35 | AiAnalysis | User | `reviewedBy` | 0..* → 0..1 | R40 |
| A36 | AiAnalysis | Resume | `resume` | 0..* → 0..1 | R41 |
| A37 | AiAnalysis | JobOffer | `jobOffer` | 0..* → 0..1 | R42 |
| A38 | AiUsage | AiAnalysis | `analysis` | 0..* → 1 | R43 |
| A39 | CreditConsumption | Entitlement | `entitlement` | 0..* → 1 | R45 |
| A40 | CreditConsumption | Application | `application` | 0..* → 0..1 | R46 |
| A41 | CreditConsumption | AiAnalysis | `analysis` | 0..* → 0..1 | R47 |
| A42 | CandidateProfile | Skill | `skills` | 0..* → 0..* | R48 |
| A43 | JobOffer | Skill | `requiredSkills` | 0..* → 0..* | R49 |
| A44 | JobOffer | User | `createdBy` | 0..* → 0..1 | R50 |
| A45 | Application | ServiceTariff | `tariff` | 0..* → 0..1 | R51 |
| A46 | AiAnalysis | ServiceTariff | `tariff` | 0..* → 0..1 | R52 |
| A47 | AiAnalysis | Application | `application` | 0..* → 0..1 | R53 |
| A48 | ServiceTariff | User | `createdBy` | 0..* → 1 | R54 |
| A49 | PaymentRefund | Payment | `payment` | 0..* → 1 | R55 |
| A50 | PaymentRefund | User | `requestedBy` | 0..* → 0..1 | R56 |
| A51 | PlatformSetting | User | `updatedBy` | 0..* → 1 | R57 |

## Cas d’utilisation

Le chapitre 9 livre les services et les commandes. Le chapitre 10 porte l’API et l’exposition HTTP. Les chapitres 11 à 13 portent les interfaces. Le chapitre 14 porte les prestataires réels. La colonne de vérification indique les tests ou commandes qui exercent la partie livrée.

| ID | Objectif | Acteurs | Chapitre 9 | Suite | Vérification |
| --- | --- | --- | --- | --- | --- |
| UC01 | Consulter les offres | Visiteur, Candidat, Recruteur, Administrateur | Recherche, consultation et cible de redirection HTTPS dans le catalogue. | 10–11, routes publiques et redirection HTTP. | Import externe et contrôle des offres internes. |
| UC02 | Créer un compte candidat | Visiteur | Inscription et profil transactionnels, fournisseur d’utilisateurs Symfony. | 10–11, formulaire et exposition. | Inscription, validation et unicité. |
| UC03 | Se connecter | Visiteur | Contrat User et chargement des comptes actifs. | 10–13, connexion et session. | Hachage et rôle. Flux HTTP reporté. |
| UC04 | Récupérer son accès | Visiteur | Reporté. | 10–13, jeton et récupération. | Flux reporté. |
| UC05 | Se déconnecter | Candidat, Recruteur, Administrateur | Reporté. | 10–13, fin de session. | Flux reporté. |
| UC06 | Gérer son profil | Candidat | Identité, profil, parcours et compétences. | 10–11, interfaces et API. | Dates et propriété du parcours. |
| UC07 | Gérer ses CV | Candidat | Dépôt PDF privé, versions, archivage et lecture par propriétaire. | 10–11, échange HTTP des fichiers. | Versions, intégrité, confidentialité et type MIME. |
| UC08 | Gérer ses favoris | Candidat | Ajout et retrait idempotents. | 10–11, interface. | Unicité et portée. |
| UC09 | Consulter ses notifications | Candidat | Boîte interne et lecture. | 10–11, interface. | Visibilité après livraison, propriété. |
| UC10 | Déposer une candidature | Candidat | Dépôt et débit transactionnels. | 10–11, point d’entrée HTTP. | Quota, concurrence, CV, offre externe, crédits et rollback. |
| UC11 | Suivre ses candidatures | Candidat | Historique filtré et liste du candidat. | 10–11, interface. | Notes et motifs internes exclus. |
| UC12 | Retirer une candidature | Candidat | Retrait par le candidat, sans restitution. | 10–11, interface. | Retrait et états terminaux. |
| UC13 | Consulter ses entretiens | Candidat | Consultation des entretiens liés. | 10–11, interface. | Portée des rendez-vous. |
| UC14 | Gérer les entreprises | Recruteur | Création, modification du nom et désactivation. | 10–12, consultation et coordonnées de gestion. | Création utilisée dans les tests. |
| UC15 | Gérer les offres | Recruteur | Édition, Workflow, échéance, publication et compteurs CSV. | 10–12, interface et lecture du périmètre. | Publication, clôture et export. |
| UC16 | Importer / exporter des données | Recruteur | Import contrôlé par un administrateur et export agrégé par recruteur. | 12, import recruteur d’offres internes et interface. | Dédoublonnage, refus de source et portée CSV. |
| UC17 | Traiter les candidatures | Recruteur | Transitions humaines, notes, CV autorisé et consultation. | 10–12, interface. | Transitions, refus de permissions et immutabilité. |
| UC18 | Gérer les entretiens | Recruteur | Planification, report, annulation et fin. | 10–12, interface. | Tout chevauchement actif est refusé. |
| UC19 | Notifier un candidat | Recruteur | Notifications internes autorisées via Messenger. | 12 et 14, interface et adaptateur de courriel selon besoin. | Portée, transport et livraison unitaire. |
| UC20 | Gérer les comptes et rôles | Administrateur | Création du personnel, changement d’état et référentiels. | 10–13, interface d’administration. | Protection d’une affectation et création de profil. |
| UC21 | Superviser les recrutements | Administrateur | Supervision agrégée justifiée et journalisée. | 13, détail et interface. | Test d’autorisation et motif. |
| UC22 | Consulter les journaux et statistiques | Administrateur | Journal local d’audit et statistiques agrégées. | 13, consultation des journaux via interface. | Supervision avec motif. |
| UC23 | Configurer les paramètres métier | Administrateur | Paramètres contrôlés, versions et journal. | 13, interface. | Clés, version et activation légalement validée. |
| UC24 | Acheter des crédits universels | Candidat, Prestataire de paiement | Commande personnelle et activation par double signé. | 11 et 14, parcours et checkout hébergé. | Signature, montant, montant unique et bénéficiaire. |
| UC25 | Consulter son quota et ses droits | Candidat | Quota et historique personnel des droits, paiements et abonnements. | 10–11, affichage. | Quota UTC, droit universel et deux paiements de renouvellement. |
| UC26 | Gérer son abonnement | Candidat | Création récurrente, annulation programmée et renouvellement. | 11 et 14, interface et intégration prestataire. | Renouvellement distinct et annulation. |
| UC27 | Gérer les prestations entreprises | Recruteur | Commande entreprise et droit de publication ou mise en avant. | 12 et 14, transmission de lien et prestataire. | Contrôle d’entreprise et publication sur droit. |
| UC28 | Administrer les offres et tarifs | Administrateur | Création/désactivation des plans et tarifs versionnés. | 13, interface. | Tarif effectif, fenêtre et bornage. |
| UC29 | Superviser les opérations commerciales | Administrateur | Indicateurs de rapprochement agrégés. | 13 et 14, détail et rapprochement externe. | Commande, paiement, droit cohérents. |
| UC30 | Gérer les remboursements et le rapprochement | Administrateur | Réservation, confirmation signée, révocation totale et traitement manuel du partiel. | 13 et 14, interface et rapprochement. | Plafond, idempotence et révocation intégrale. |
| UC31 | Traiter les événements de paiement | Prestataire de paiement | Webhook HMAC fictif, événements minimisés, dédoublonnage. | 14, endpoint et prestataire réels. | Signature, événement divergent, paiement et remboursement. |
| UC32 | Demander un service IA | Candidat, Fournisseur IA | Demande autorisée, réserve, succès ou restitution sur échec. | 11 et 14, interface et adaptateur IA. | Réservé, trois tentatives, restitué, consommé. |
| UC33 | Consulter ses résultats IA | Candidat | Résultat de la demande personnelle après revue. | 10–11, interface. | Revue requise et lecture par propriétaire. |
| UC34 | Demander une assistance IA interne | Recruteur, Administrateur, Fournisseur IA | Simulation agence, rôles et limite quotidienne UTC. | 12–14, interface et budget fournisseur. | Limite et zéro débit candidat. |
| UC35 | Relire et valider un résultat IA | Recruteur, Administrateur | Validation humaine par le personnel autorisé. | 12–14, circuit de publication/envoi. | Refus de revue candidat et contrôle recruteur. |
| UC36 | Superviser et configurer les services IA | Administrateur | Paramètres IA et agrégats de coût. | 13–14, supervision et modèles fournisseurs. | Permissions, limite et usage fictif. |
| UC37 | Configurer les sources externes | Administrateur | Configuration et activation d’une source fictive. | 13–14, administration et connecteur. | Configuration et import administrateur. |
| UC38 | Synchroniser les offres externes | Administrateur, Agrégateur externe | Synchronisation locale complète ou partielle. | 14, connecteur réseau. | Échec, doublons et absence de clôture si partiel. |
| UC39 | Exécuter les tâches planifiées | Planificateur | Commandes d’échéance et de rappels. | Planification externe à l’exploitation. | Clôture et rappel idempotents. |
| UC40 | Distribuer les notifications | Messagerie | File Doctrine Messenger, retries et boîte interne. | 14, canal de courriel si requis. | Transaction visible après commit et traitement répété. |

## Opérations et persistance après révision

| Groupe | Opérations | Point de contrôle |
| --- | --- | --- |
| Identité et profils | `User` active, désactive, change de rôle et modifie l’identité. `CandidateProfile` modifie le profil et associe une compétence. `CareerEntry` contrôle la période, `Skill` normalise le nom et `Resume` archive une version. | ORM pour les comptes, profils, liaisons, parcours et métadonnées de CV. Permission et stockage privé dans les services, unicité et historique en base. |
| Catalogue | `Category` renomme et désactive, `Company` désactive, `ExternalJobSource` active et date la synchronisation. `JobOffer` porte les transitions et l’éligibilité des candidatures. `Favorite` reste une liaison simple. | ORM pour les opérations unitaires, avec verrou sur le droit de publication. DBAL pour la synchronisation d’un instantané et la clôture en masse. |
| Recrutement | `Application` change d’état et se retire, `Interview` se reporte, s’annule et se termine. `Notification` garde les premières dates de livraison et de lecture. `ApplicationActivity` reste un journal sans mutation métier. | ORM pour les transitions et les écritures du journal. PostgreSQL protège les plages d’entretien, le lien composite du CV et l’identité des acteurs. |
| Paiements et crédits | `Plan` désactive, `Subscription` renouvelle sa période et programme l’annulation, `Order` se paie ou s’annule, `Payment` confirme et cumule ses remboursements, `PaymentRefund` confirme ou échoue. `Entitlement` calcule, réserve, restitue et révoque. `CreditConsumption` confirme ou restitue. `ServiceTariff` teste la période d’effet. `WebhookEvent` marque le résultat du traitement. | ORM pour les contrats et les écritures. Verrous DBAL pour l’ordre des lots et dédoublonnage des événements. Contraintes différées pour les totaux et points de sauvegarde pour les webhooks. |
| Intelligence artificielle | `AiAnalysis` démarre, réussit, échoue, s’annule et reçoit la revue humaine. `AiUsage` reste append-only. | ORM pour les tentatives et états. Le service vérifie l’habilitation, applique les limites et règle les réservations. |
| Administration | `PlatformSetting` contrôle la valeur et incrémente sa version. | Le service vérifie la version attendue sous verrou, l’autorisation et la journalisation. |

La relecture du dictionnaire par réflexion vérifie que les 51 opérations prévues sur 23 entités sont publiques. `Favorite`, `ApplicationActivity` et `AiUsage` ont uniquement les méthodes techniques ou de lecture nécessaires.

## Interprétations du modèle

- Le schéma et les atlas distinguent les rôles de créateur et de responsable d’offre. Les deux colonnes restent autonomes et peuvent référencer le même compte recruteur. UC15 permet à un recruteur de créer et de gérer sa propre offre.
- Le modèle évoque les transitions sans publier de matrice exhaustive. `JobOffer` et `Application` portent la matrice des transitions utilisée par les services. La présélection précède l’acceptation, le refus est possible depuis les états actifs et les états terminaux sont fermés.
- Le recruteur responsable de l’offre concentre le périmètre des candidatures et entretiens. Les entreprises sont un référentiel commun aux recruteurs. La supervision administrative remonte des agrégats et exige un motif prédéfini.
- Les codes de contrat et d’expérience restent des chaînes bornées comme dans le schéma. L’import définit un hôte HTTPS fictif unique. Une synchronisation partielle actualise les entrées présentes et laisse intactes les absences et la date de dernière synchronisation complète.
- La période tarifaire ouverte peut être bornée lors de la publication d’une version suivante si les utilisations passées restent dans l’ancienne période. Le coût, la version et la date d’effet d’un tarif utilisé sont protégés.
- Le code de source de paiement est `demo`, l’IA utilise `demo-v1` et la livraison vise la boîte interne. Les agrégats de coûts à zéro proviennent du double local. Les résultats de candidature demeurent des décisions humaines.
