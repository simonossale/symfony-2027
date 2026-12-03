# Reconstruction pédagogique du chapitre 9

## 9.1 Préparer une copie de travail

Partir d’un squelette Symfony 7.4 dans un répertoire à part.

```powershell
composer create-project 'symfony/skeleton:7.4.*' horizon-reconstruction --no-interaction --no-install
Set-Location horizon-reconstruction
New-Item -ItemType Directory -Path src/Entity, migrations, public
```

Reprendre `composer.json`, `composer.lock`, `symfony.lock`, `bin/console`, `.env`, `src/Kernel.php`, `src/Doctrine/PostgresqlDateTimeTzType.php`, `config/bundles.php` et les configurations `framework.yaml`, `doctrine.yaml` et `doctrine_migrations.yaml`. Renseigner l’URL locale dédiée à la reconstruction dans `.env.local`. Utiliser une configuration de services minimale pendant la génération. Celle-ci a servi pour MakerBundle dans la copie de révision.

```yaml
services:
    _defaults: { autowire: true, autoconfigure: true }
    App\:
        resource: '../src/'
        exclude:
            - '../src/Entity/'
            - '../src/Doctrine/'
            - '../src/Kernel.php'
```

Pour `make:user`, commencer avec le hasher `auto` pour `Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface` et un fournisseur `memory`. Après la génération de User, configurer son fournisseur Doctrine. Ajouter progressivement les autres services et leurs configurations à mesure que les classes cibles deviennent disponibles.

```powershell
composer install --no-interaction --prefer-dist
php bin/console dbal:run-sql "SELECT current_database(), current_setting('server_version')"
```

Dans l’essai de cette révision, le squelette et les dépendances étaient déjà installés. MakerBundle 1.68.0 a été exécuté dans une copie ignorée du projet. L’installation initiale et ses commandes Composer sont consignées dans le [rapport technique](rapport-technique.md). [Documentation Symfony 7.4 sur Doctrine](https://symfony.com/doc/7.4/doctrine.html)

### Convention de mapping

- Pour chaque classe, ajouter `id` en `Types::BIGINT` et `#[ORM\GeneratedValue(strategy: 'IDENTITY')]`. Déclarer explicitement le nom de la table. Les autres colonnes sont indiquées ci-dessous avec leur type SQL. Le suffixe `?` indique `nullable: true`.
- Transformer les noms de colonnes en noms de propriétés PHP en camelCase. Nommer les associations comme dans le registre, par exemple `responsibleRecruiter` et `createdBy`, avec leurs noms physiques `responsible_recruiter_id` et `created_by_user_id`. Le destinataire de `Notification` s’appelle `recipient` et utilise `user_id`.
- Utiliser `Types::DATETIMETZ_IMMUTABLE` pour les instants, `DATE_IMMUTABLE` pour les jours civils et `JSONB` pour les objets ou tableaux JSON. Reprendre `src/Doctrine/PostgresqlDateTimeTzType.php` et son enregistrement dans `config/packages/doctrine.yaml`. La conversion conserve les microsecondes des colonnes `timestamptz`. Pour `char(3)` et `char(64)`, préciser `options: ['fixed' => true]`.
- Remplacer les champs de statut et les rôles générés par les enums du projet, mappés avec `enumType` sur la colonne de longueur indiquée. Reprendre `src/Enum/` selon les groupes. La colonne `role` stocke un seul rôle par utilisateur, parmi les trois valeurs possibles.
- Configurer A01 en `OneToOne` côté CandidateProfile, A42 et A43 en `ManyToMany` avec tables et colonnes de jointure explicites. Les autres associations sortantes se configurent en `ManyToOne`. Le `JoinColumn` a `nullable: false` pour une cible de multiplicité 1 et `onDelete: 'RESTRICT'`. Maker ajoute par défaut `cascade: ['persist', 'remove']` dans l’exemple A01. Retirer cette option pour garder un traitement explicite des historiques et du compte.

Lancer les commandes de chaque groupe pour obtenir les squelettes. La forme sans `--no-interaction` ouvre ensuite les questions sur les champs. Donner à Maker le type et la longueur des champs simples. Pour une relation, saisir `relation`, la classe cible, la cardinalité et la nullabilité, puis confirmer le mapping dans le PHP généré. Reprendre les fichiers complémentaires ci-dessous depuis la révision validée du dépôt GitHub.

Les deux saisies suivantes ont été exécutées après la création des squelettes. Elles ont produit `#[ORM\Column(length: 120)]` pour Skill et `#[ORM\OneToOne(...)]` avec `#[ORM\JoinColumn(nullable: false)]` pour CandidateProfile.

```powershell
@('name', 'string', '120', 'no', '') | php bin/console make:entity Skill --no-ansi
@('user', 'relation', 'User', 'OneToOne', 'no', 'no', '') | php bin/console make:entity CandidateProfile --no-ansi
```

Pour chaque palier, utiliser la même séquence de vérification. Examiner l’écart avant de produire une migration. Après ajout des contraintes du palier et application sur la base de reconstruction, passer au groupe suivant.

```powershell
php bin/console doctrine:schema:validate --skip-sync
php bin/console doctrine:schema:update --dump-sql
php bin/console make:migration --formatted
php bin/console doctrine:migrations:migrate --dry-run --no-interaction
php bin/console doctrine:migrations:migrate --no-interaction
```

Les tests d’intégration nécessitent les six groupes, les garanties SQL manuelles et la file Messenger. Les tests unitaires d’entités s’exécutent avec `php vendor/bin/phpunit --filter EntityOperationsTest` dès que les classes et leurs dépendances sont présentes. Pour vérifier la suite sur PostgreSQL, sélectionner la base dédiée `horizon_emploi_backend_test` dans `DATABASE_URL` et lancer `php vendor/bin/phpunit --testdox`. Les résultats ci-dessous viennent des exécutions de cette révision.

### 1. Identité et profils

Relier le profil à User dès sa création. Ajouter les compétences après Skill, puis les expériences, formations et versions de CV.

```powershell
php bin/console make:user User --is-entity --identity-property-name=email --with-password --no-interaction
php bin/console make:entity CandidateProfile --no-interaction
php bin/console make:entity Skill --no-interaction
php bin/console make:entity CareerEntry --no-interaction
php bin/console make:entity Resume --no-interaction
```

Dans User, remplacer `roles` et son tableau JSON par `role` et l’enum Role. Mapper le hash sous `password_hash` et garder les contrats Symfony de chargement et de hachage.

| Classe / table | Propriétés hors identifiant et associations | Associations à configurer | Opérations UML |
| --- | --- | --- | --- |
| User / `app_user` | `email varchar(180) UQ (normalisé)`, `password_hash varchar(255)`, `role varchar(30)`, `is_active boolean`, `verified_at timestamptz?`, `created_at timestamptz`, `first_name varchar(100)`, `last_name varchar(100)`, `phone varchar(30)?` | — | `activate(): void` · `deactivate(): void` · `changeRole(Role $role): void` · `updateIdentity(string $email, string $firstName, string $lastName, ?string $phone): void` |
| CandidateProfile / `candidate_profile` | `city varchar(120)?`, `headline varchar(200)?`, `summary text?`, `updated_at timestamptz` | A01 `user` → User (1) · A42 `skills` → Skill (0..*) | `updateProfile(?string $city, ?string $headline, ?string $summary, DateTimeImmutable $at): void` · `addSkill(Skill $skill): void` |
| Skill / `skill` | `name varchar(120) UQ (normalisé)` | — | `rename(string $name): void` |
| CareerEntry / `career_entry` | `type varchar(30)`, `organization varchar(160)`, `title varchar(160)`, `start_date date`, `end_date date?`, `description text?` | A02 `candidate` → CandidateProfile (1) | `changePeriod(DateTimeImmutable $start, ?DateTimeImmutable $end): void` · `isOngoing(): bool` |
| Resume / `resume` | `version int`, `storage_key varchar(255) UQ`, `original_name varchar(255)`, `mime_type varchar(100)`, `size_bytes bigint`, `sha256 char(64)`, `created_at timestamptz`, `archived_at timestamptz?` | A03 `candidate` → CandidateProfile (1) | `archive(DateTimeImmutable $at): void` |

**Fichiers complémentaires.** src/Enum/{Role,CareerEntryType}.php et src/Repository/UserRepository.php. Ajouter ensuite src/Service/{Registration,Access,CandidateAccount,ResumeStorage}.php et config/packages/security.yaml.

**Migration.** Après les cinq tables et A01 à A03, A42. Vérifier l’unicité du compte, les deux uniques de Resume et la clé primaire de candidate_skill.

**Vérification.** EntityOperationsTest couvre l’identité, le profil, le parcours et l’archivage. IdentityRecruitmentTest vérifie l’inscription atomique, le CV privé, les liens avec les compétences et la précision des écritures ORM. Tous ces tests ont réussi.

### 2. Catalogue

Créer les référentiels avant l’offre. Le créateur et le recruteur responsable sont deux associations distinctes à User. Configurer A10 après Entitlement au groupe 4.

```powershell
php bin/console make:entity Company --no-interaction
php bin/console make:entity Category --no-interaction
php bin/console make:entity ExternalJobSource --no-interaction
php bin/console make:entity JobOffer --no-interaction
php bin/console make:entity Favorite --no-interaction
```

| Classe / table | Propriétés hors identifiant et associations | Associations à configurer | Opérations UML |
| --- | --- | --- | --- |
| Company / `company` | `name varchar(180)`, `registration_no varchar(80)?`, `contact_email varchar(180)?`, `contact_name varchar(160)?`, `phone varchar(30)?`, `billing_address text?`, `is_active boolean`, `created_at timestamptz` | — | `deactivate(): void` |
| Category / `category` | `name varchar(120)`, `slug varchar(140) UQ`, `is_active boolean` | — | `rename(string $name): void` · `deactivate(): void` |
| ExternalJobSource / `external_job_source` | `code varchar(80) UQ`, `name varchar(120)`, `enabled boolean`, `last_sync_at timestamptz?` | — | `enable(): void` · `recordSync(DateTimeImmutable $at): void` |
| JobOffer / `job_offer` | `external_id varchar(200)?`, `external_url text?`, `external_company_name varchar(180)?`, `title varchar(180)`, `slug varchar(200) UQ`, `description text`, `city varchar(120)`, `contract_type varchar(30)`, `experience_level varchar(30)`, `status varchar(30)`, `published_at timestamptz?`, `deadline_at timestamptz?`, `created_at timestamptz`, `updated_at timestamptz` | A06 `company` → Company (0..1) · A07 `category` → Category (1) · A08 `responsibleRecruiter` → User (0..1) · A09 `externalSource` → ExternalJobSource (0..1) · A10 `publicationEntitlement` → Entitlement (0..1) · A43 `requiredSkills` → Skill (0..*) · A44 `createdBy` → User (0..1) | `publish(DateTimeImmutable $at, ?Entitlement $entitlement = null): void` · `close(DateTimeImmutable $at): void` · `reopen(DateTimeImmutable $at): void` · `archive(DateTimeImmutable $at): void` · `acceptsApplications(DateTimeImmutable $at): bool` |
| Favorite / `favorite` | `created_at timestamptz` | A04 `candidate` → CandidateProfile (1) · A11 `jobOffer` → JobOffer (1) | Construction et lecture. |

**Fichiers complémentaires.** src/Enum/JobOfferStatus.php, src/Service/{Catalogue,ExternalImport,OfferExport}.php et examples/offres-demo.json.

**Migration.** Après Favorite et job_offer_skill. Ajouter le contrôle d’origine de l’offre à ce stade. La FK publication_entitlement_id viendra au groupe 4.

**Vérification.** EntityOperationsTest couvre les changements d’état de l’offre et de sa source. AutomationTest vérifie import partiel, doublons, échéance et export. IdentityRecruitmentTest couvre les favoris. Ces tests ont réussi.

### 3. Recrutement

Configurer A05, A12 et A13 avant la création de l’activité et de l’entretien. A45 attend ServiceTariff au groupe 4.

```powershell
php bin/console make:entity Application --no-interaction
php bin/console make:entity ApplicationActivity --no-interaction
php bin/console make:entity Interview --no-interaction
php bin/console make:entity Notification --no-interaction
```

| Classe / table | Propriétés hors identifiant et associations | Associations à configurer | Opérations UML |
| --- | --- | --- | --- |
| Application / `application` | `cover_letter text?`, `status varchar(30)`, `submitted_at timestamptz`, `updated_at timestamptz`, `submission_key varchar(180) UQ`, `charged_credits int` | A05 `candidate` → CandidateProfile (1) · A12 `jobOffer` → JobOffer (1) · A13 `resume` → Resume (1) · A45 `tariff` → ServiceTariff (0..1) | `withdraw(DateTimeImmutable $at): void` · `transitionTo(ApplicationStatus $status, DateTimeImmutable $at): void` |
| ApplicationActivity / `application_activity` | `type varchar(30)`, `message text?`, `previous_status varchar(30)?`, `new_status varchar(30)?`, `visibility varchar(30)`, `created_at timestamptz` | A16 `application` → Application (1) · A17 `actor` → User (0..1) | Construction et lecture. |
| Interview / `interview` | `scheduled_at timestamptz`, `duration_minutes int`, `mode varchar(30)`, `location_or_url text`, `status varchar(30)`, `created_at timestamptz` | A14 `application` → Application (1) · A15 `recruiter` → User (1) | `reschedule(DateTimeImmutable $start, int $minutes, InterviewMode $mode, string $location, DateTimeImmutable $at): void` · `cancel(): void` · `complete(DateTimeImmutable $at): void` |
| Notification / `notification` | `event_key varchar(180) UQ`, `type varchar(50)`, `subject varchar(200)`, `body text`, `read_at timestamptz?`, `sent_at timestamptz?`, `created_at timestamptz` | A18 `recipient` → User (1) | `markRead(DateTimeImmutable $at): void` · `markSent(DateTimeImmutable $at): void` |

**Fichiers complémentaires.** src/Enum/{ApplicationStatus,ActivityType,ActivityVisibility,InterviewMode,InterviewStatus}.php, src/Service/{Recruitment,Interviews,Notifications,NotificationDelivery}.php et src/Message/DeliverNotification.php.

**Migration.** Après les quatre tables. Ajouter à ce stade la FK composite du CV, btree_gist et la contrainte d’exclusion des entretiens. Ajouter le contrôle des crédits facturés avec A45.

**Vérification.** EntityOperationsTest couvre les transitions de candidature et d’entretien et les dates de notification. IdentityRecruitmentTest vérifie l’historique, les notes privées et la concurrence. AutomationTest vérifie la visibilité après commit. Ces tests ont réussi.

### 4. Paiements et crédits

Construire le contrat avant les paiements. Revenir à JobOffer pour A10 et à Application pour A45. Construire CreditConsumption avec AiAnalysis au groupe suivant pour que ses deux cibles existent.

```powershell
php bin/console make:entity Plan --no-interaction
php bin/console make:entity Subscription --no-interaction
php bin/console make:entity Order --no-interaction
php bin/console make:entity Payment --no-interaction
php bin/console make:entity PaymentRefund --no-interaction
php bin/console make:entity Entitlement --no-interaction
php bin/console make:entity ServiceTariff --no-interaction
php bin/console make:entity WebhookEvent --no-interaction
```

| Classe / table | Propriétés hors identifiant et associations | Associations à configurer | Opérations UML |
| --- | --- | --- | --- |
| Plan / `plan` | `code varchar(80) UQ`, `name varchar(160)`, `kind varchar(30)`, `price_minor bigint`, `currency char(3)`, `quota int`, `duration_days int?`, `interval_unit varchar(12)?`, `is_active boolean` | — | `deactivate(): void` |
| Subscription / `subscription` | `provider varchar(30)`, `provider_subscription_id varchar(200)?`, `status varchar(30)`, `period_start timestamptz?`, `period_end timestamptz?`, `cancel_at_period_end boolean`, `created_at timestamptz`, `plan_snapshot jsonb` | A21 `company` → Company (0..1) · A22 `candidate` → CandidateProfile (0..1) · A29 `plan` → Plan (1) | `scheduleCancellation(): void` · `recordPeriod(DateTimeImmutable $start, DateTimeImmutable $end): void` |
| Order / `recruitment_order` | `billing_period_start timestamptz?`, `reference varchar(100) UQ`, `amount_minor bigint`, `currency char(3)`, `plan_snapshot jsonb`, `status varchar(30)`, `created_at timestamptz`, `paid_at timestamptz?`, `invoice_reference varchar(100)? UQ` | A19 `company` → Company (0..1) · A20 `candidate` → CandidateProfile (0..1) · A25 `plan` → Plan (1) · A26 `subscription` → Subscription (0..1) · A27 `createdBy` → User (0..1) · A28 `jobOffer` → JobOffer (0..1) | `markPaid(DateTimeImmutable $at): void` · `cancel(): void` |
| Payment / `payment` | `provider varchar(30)`, `provider_payment_id varchar(200)?`, `checkout_reference varchar(200)?`, `amount_minor bigint`, `currency char(3)`, `status varchar(30)`, `refunded_minor bigint`, `created_at timestamptz`, `confirmed_at timestamptz?` | A30 `order` → Order (1) | `confirm(DateTimeImmutable $at): void` · `recordRefund(int $amount): void` |
| PaymentRefund / `payment_refund` | `provider_refund_id varchar(200)?`, `request_key varchar(180) UQ`, `amount_minor bigint`, `reason text?`, `status varchar(30)`, `created_at timestamptz`, `confirmed_at timestamptz?` | A49 `payment` → Payment (1) · A50 `requestedBy` → User (0..1) | `confirm(DateTimeImmutable $at, string $providerRefundId): void` · `fail(string $providerRefundId): void` |
| Entitlement / `entitlement` | `kind varchar(30)`, `quota int`, `used int`, `valid_from timestamptz`, `valid_until timestamptz?`, `revoked_at timestamptz?`, `month_start date?`, `updated_at timestamptz` | A23 `company` → Company (0..1) · A24 `candidate` → CandidateProfile (0..1) · A31 `order` → Order (0..1) · A32 `jobOffer` → JobOffer (0..1) | `remaining(DateTimeImmutable $at): int` · `reserve(int $units, DateTimeImmutable $at): void` · `release(int $units, DateTimeImmutable $at): void` · `revoke(DateTimeImmutable $at): void` |
| ServiceTariff / `service_tariff` | `service_code varchar(80)`, `version int`, `credit_cost int`, `effective_from timestamptz`, `effective_until timestamptz?`, `created_at timestamptz` | A48 `createdBy` → User (1) | `isEffectiveAt(DateTimeImmutable $at): bool` |
| WebhookEvent / `webhook_event` | `provider varchar(30)`, `external_event_id varchar(200)`, `event_type varchar(100)`, `payload jsonb`, `status varchar(30)`, `received_at timestamptz`, `processed_at timestamptz?`, `error_message text?` | A33 `payment` → Payment (0..1) | `markProcessed(Payment $payment, DateTimeImmutable $at): void` · `markFailed(string $error, DateTimeImmutable $at): void` |

**Fichiers complémentaires.** src/Enum/{PlanKind,SubscriptionStatus,OrderStatus,PaymentStatus,RefundStatus,EntitlementKind,ServiceCode,WebhookStatus,ConsumptionStatus}.php et src/Service/{Pricing,Commerce,PaymentVerifier,DemoPaymentVerifier,CreditLedger,CandidateRights}.php.

**Migration.** Après l’ajout de A10 et A45. Ajouter les CHECK de bénéficiaire, les uniques partiels de capture et de quota, et l’exclusion des périodes tarifaires. Les triggers transverses se posent après les six groupes.

**Vérification.** EntityOperationsTest couvre plan, contrat, capture, remboursement, droits, tarif et événement. CommerceAiTest vérifie signature, idempotence, remboursements, renouvellement et droit de publication. IdentityRecruitmentTest vérifie aussi le passage de mois UTC. Ces tests ont réussi.

### 5. Intelligence artificielle et allocations

Relier AiAnalysis au tarif et à la candidature déjà mappés. Créer AiUsage après AiAnalysis. Terminer CreditConsumption en branchant ses deux cibles optionnelles A40 et A41 et sa source A39.

```powershell
php bin/console make:entity AiAnalysis --no-interaction
php bin/console make:entity AiUsage --no-interaction
php bin/console make:entity CreditConsumption --no-interaction
```

| Classe / table | Propriétés hors identifiant et associations | Associations à configurer | Opérations UML |
| --- | --- | --- | --- |
| AiAnalysis / `ai_analysis` | `kind varchar(40)`, `status varchar(30)`, `request_key varchar(180) UQ`, `input jsonb`, `result jsonb?`, `error_code varchar(80)?`, `created_at timestamptz`, `completed_at timestamptz?`, `reviewed_at timestamptz?`, `charged_credits int` | A34 `requestedBy` → User (1) · A35 `reviewedBy` → User (0..1) · A36 `resume` → Resume (0..1) · A37 `jobOffer` → JobOffer (0..1) · A46 `tariff` → ServiceTariff (0..1) · A47 `application` → Application (0..1) | `start(): void` · `complete(array $result, DateTimeImmutable $at): void` · `fail(string $errorCode, DateTimeImmutable $at): void` · `cancel(DateTimeImmutable $at): void` · `review(User $reviewer, DateTimeImmutable $at): void` |
| AiUsage / `ai_usage` | `attempt_no int`, `provider varchar(30)`, `model varchar(120)`, `input_tokens bigint?`, `output_tokens bigint?`, `cost_minor_estimate bigint?`, `currency char(3)?`, `created_at timestamptz` | A38 `analysis` → AiAnalysis (1) | Construction et lecture. |
| CreditConsumption / `credit_consumption` | `units int`, `status varchar(30)`, `allocation_key varchar(180) UQ`, `operation_key varchar(180)`, `created_at timestamptz`, `finalized_at timestamptz?` | A39 `entitlement` → Entitlement (1) · A40 `application` → Application (0..1) · A41 `analysis` → AiAnalysis (0..1) | `commit(DateTimeImmutable $at): void` · `release(DateTimeImmutable $at): void` |

**Fichiers complémentaires.** src/Enum/AnalysisStatus.php et src/Service/{AiAssistance,AiProvider,DemoAiProvider}.php. CreditLedger et ConsumptionStatus viennent du groupe précédent.

**Migration.** Après les trois tables. Ajouter les deux index partiels d’allocation, le CHECK XOR et les contraintes de revue et d’usage. Les écritures sont réconciliées par les triggers finaux.

**Vérification.** EntityOperationsTest couvre réservation, consommation, restitution, expiration et revue. CommerceAiTest vérifie l’échec définitif, les réessais du double, la revue humaine et le plafond agence. Ces tests ont réussi.

### 6. Administration

Relier updatedBy à User. Une mise à jour valide conserve le code et incrémente version sous contrôle du service.

```powershell
php bin/console make:entity PlatformSetting --no-interaction
```

| Classe / table | Propriétés hors identifiant et associations | Associations à configurer | Opérations UML |
| --- | --- | --- | --- |
| PlatformSetting / `platform_setting` | `code varchar(100) UQ`, `value jsonb`, `updated_at timestamptz`, `version int` | A51 `updatedBy` → User (1) | `changeValue(array $value, User $actor, DateTimeImmutable $at): void` |

**Fichiers complémentaires.** src/Service/{PlatformPolicy,Backoffice}.php et config/packages/monolog.yaml. Configurer les alias de doubles dans config/services.yaml et les services de test dans config/services_test.yaml.

**Migration.** Après A51 et le CHECK version positive. Installer ensuite les fonctions PL/pgSQL, leurs triggers et le transport Messenger dans des versions identifiables.

**Vérification.** EntityOperationsTest couvre la validation de valeur, la version et le bornage d’un tarif. CommerceAiTest vérifie la version attendue et les refus d’activation. IdentityRecruitmentTest vérifie les droits d’administration et la protection des affectations. Ces tests ont réussi.

### Signatures et écritures métier

Les dates passées aux opérations proviennent de l’horloge du service. Elles fixent les périodes et rendent les tests déterministes. Les signatures de mise à jour indiquent les nouvelles valeurs, les entités liées ou l’identifiant prestataire déjà vérifié. Ainsi `WebhookEvent::markProcessed()` reçoit le paiement rapproché et `PaymentRefund::confirm()` la référence de remboursement validée. `AiAnalysis::review()` conserve le relecteur et la date, avec autorisation préalable du service. `Entitlement::remaining()` reçoit l’instant de consultation pour traiter la borne UTC et l’expiration.

| Méthode supplémentaire | Raison d’être |
| --- | --- |
| `CandidateProfile::removeSkill()` | Retrait de la liaison dans UC06. |
| `CareerEntry::edit()`, `Company::rename()`, `Category::activate()` | Éditions déjà offertes par les services. La modification du parcours réutilise `changePeriod()`. |
| `ExternalJobSource::rename()`, `disable()` | Modifications et désactivation de la source dans UC37. |
| `JobOffer::edit()`, `unpublish()` | Édition et dépublication prévues par UC15. |
| `AiAnalysis::recordRetry()`, `getReviewedResult()` | Conserver l’erreur temporaire pendant une tentative et filtrer la lecture avant la revue. |
| `ServiceTariff::endAt()` | Borne de fin à la création de la version suivante, sous les garanties SQL qui protègent les utilisations passées. |

Les méthodes de l’offre et de la candidature portent désormais les transitions auparavant déclarées dans Symfony Workflow. Le service traduit une action en appel métier et contrôle son auteur. `OrmTransaction` encadre les verrous et le flush. Les requêtes DBAL gardent les sélections ordonnées `FOR UPDATE`, les verrous consultatifs, les projections d’accès et d’agrégats, les insertions idempotentes nécessaires et les opérations de masse de la synchronisation et de la clôture. Doctrine reste responsable des écritures des entités dans les parcours usuels.


## Migrations reconstruites à partir du mapping

Dans la copie de reconstruction, `make:migration --formatted --no-interaction --no-ansi` a été exécutée contre une seconde base vide. Le brouillon hors Git contenait **28 créations de table, 53 clés étrangères simples et 29 index uniques**. Les 28 tables comprennent les 26 classes et les deux liaisons. Le brouillon a servi à contrôler le DDL généré. La suite PostgreSQL du projet s’appuie sur les quatre migrations de référence.

### Ce que génère Doctrine

| Famille | Éléments à vérifier dans le brouillon |
| --- | --- |
| Colonnes et identifiants | Noms, longueurs, nullabilité, `bigint identity` comme PK, dates et instants, `char` fixe et `jsonb`. Les deux liaisons `candidate_skill` et `job_offer_skill` ont une PK composite. |
| Clés étrangères | Les 49 associations unitaires A01 à A51 hors A42 et A43, et les quatre FK des liaisons A42 et A43. Contrôler la table cible et `ON DELETE RESTRICT`. |
| Unicité simple | `app_user.email`, `candidate_profile.user_id`, `skill.name`, `resume.storage_key`, `category.slug`, `job_offer.slug`, `external_job_source.code`, `application.submission_key`, `notification.event_key`, `plan.code`, `recruitment_order.reference` et `invoice_reference`, `payment_refund.request_key`, `credit_consumption.allocation_key`, `ai_analysis.request_key`, `platform_setting.code`. |
| Unicité composite | `resume(candidate_id,version)` et `(id,candidate_id)`, `job_offer(external_source_id,external_id)`, `favorite(candidate_id,job_offer_id)`, `application(candidate_id,job_offer_id)`, `subscription(provider,provider_subscription_id)`, `recruitment_order(subscription_id,billing_period_start)`, `payment(provider,provider_payment_id)`, `payment_refund(payment_id,provider_refund_id)`, `entitlement(order_id,kind)`, `service_tariff(service_code,version)`, `webhook_event(provider,external_event_id)`, `ai_usage(analysis_id,attempt_no)`. Les déclarations `UniqueConstraint` servent à les reproduire. |
| Index ordinaires | Reprendre les attributs `Index` des entités. En particulier `application(job_offer_id,status)` et `(candidate_id,submitted_at)`, `job_offer(status,published_at)` et `(status,deadline_at)`, `notification(user_id,read_at)`, `interview(recruiter_id,scheduled_at)`, `application_activity(application_id,created_at)`, `credit_consumption(operation_key)`, `entitlement(candidate_id,valid_until)`. Vérifier la couverture des FK par un index ou un préfixe d’index. |

Les uniques ordinaires sur colonnes facultatives admettent plusieurs lignes dont la valeur est `NULL`. PostgreSQL applique l’unicité lorsque les valeurs sont renseignées. [Documentation PostgreSQL 17 sur les contraintes](https://www.postgresql.org/docs/17/ddl-constraints.html)

### Ajouts SQL PostgreSQL à écrire séparément

À chaque étape, ajouter au brouillon les garanties de la table concernée ou créer une version vide avec `php bin/console doctrine:migrations:generate` pour séparer le DDL généré du SQL manuel. Donner à chaque ajout un nom et un test négatif. Les fonctions transverses se placent après toutes les tables qu’elles consultent. La comparaison ORM ultérieure sert à lire l’écart, y compris quand Doctrine suggère de supprimer des objets ajoutés à la main.

| Garantie | Reproduction |
| --- | --- |
| CV du même candidat | Garder l’unique ORM `resume(id,candidate_id)`. Ajouter une deuxième FK pour `application(resume_id,candidate_id)` qui référence ces deux colonnes avec `ON DELETE RESTRICT`. L’association Doctrine à Resume reste simple. |
| Paiement capturé unique | Créer `uniq_payment_captured_order` sur `payment(order_id)` avec prédicat `status IN ('CAPTURED','REFUNDED')`. Les tentatives hors de ces deux états restent multiples. |
| Quota gratuit unique par mois | Créer `uniq_entitlement_free_month` sur `entitlement(candidate_id,month_start)` avec prédicat `kind='FREE_APPLICATION'`. Borner ensuite le quota à cinq et la validité au mois civil UTC `[début, fin[`. |
| Unicité des allocations | Créer `uniq_consumption_application_lot` sur `(application_id,entitlement_id)` quand `application_id IS NOT NULL`, et `uniq_consumption_analysis_lot` sur `(analysis_id,entitlement_id)` quand `analysis_id IS NOT NULL`. |
| Intervalles | Installer `btree_gist`. `no_recruiter_interview_overlap` exclut le chevauchement entre plages `tsrange` en UTC pour un même recruteur et les seuls entretiens `SCHEDULED`. Convertir `scheduled_at` en timestamp UTC dans l’expression et ajouter la durée en minutes. `no_tariff_overlap` exclut le chevauchement des `tstzrange(effective_from,effective_until,'[)')` pour un même service. Les deux intervalles ont une borne de fin exclue. |

Voici deux DDL courts issus des garanties vérifiées avec les migrations de référence.

```sql
ALTER TABLE application
    ADD CONSTRAINT fk_application_resume_owner
    FOREIGN KEY (resume_id, candidate_id)
    REFERENCES resume (id, candidate_id) ON DELETE RESTRICT;

CREATE UNIQUE INDEX uniq_entitlement_free_month
    ON entitlement (candidate_id, month_start) WHERE kind = 'FREE_APPLICATION';
```

#### CHECK à établir

| Tables | Expressions métier à traduire |
| --- | --- |
| Toutes les colonnes d’enum | Ajouter `CHECK (colonne IN (...))` avec les valeurs des enums mappés. Sont concernés `app_user.role`, `career_entry.type`, le statut de l’offre et de la candidature, le type, la visibilité et les deux statuts de l’activité, le mode et le statut de l’entretien, les types de plan et de droit, les statuts d’abonnement, commande, paiement, remboursement, webhook, analyse et consommation, et `service_tariff.service_code`. |
| `app_user`, `skill`, `career_entry`, `resume` | E-mail et nom de compétence non vides, normalisés avec `lower(btrim(...))`. Fin du parcours absente ou postérieure ou égale au début. Taille et version de CV strictement positives et SHA-256 hexadécimal minuscule. |
| `job_offer`, `application`, `application_activity`, `interview` | Origine d’offre interne avec entreprise et recruteur, ou externe avec source, identifiant et URL HTTPS et sans droit de publication. Publication datée et échéance locale après publication. Crédit de candidature positif ou nul et tarif présent si facturé. NOTE interne non vide, acteur requis, statuts absents. STATUS_CHANGE avec statut cible et précédent absent seulement au premier dépôt, acteur requis pour acceptation et refus. Durée d’entretien strictement positive. |
| `plan`, `subscription`, `recruitment_order`, `payment`, `payment_refund` | Prix en unités mineures positif ou nul, quota et durée valides, code devise de trois lettres. Bénéficiaire XOR pour abonnement et commande. Période d’abonnement absente ou strictement croissante. Commande payée et date de paiement cohérentes, créateur requis hors renouvellement automatique, période de facturation liée à l’abonnement et offre requise pour FEATURED. Paiement confirmé uniquement pour CAPTURED ou REFUNDED, remboursement cumulé borné et total pour REFUNDED. Montant du remboursement strictement positif et date de confirmation réservée à SUCCEEDED. |
| `entitlement`, `credit_consumption`, `service_tariff` | Bénéficiaire XOR, dates, quota et débit bornés. Contrôler les colonnes autorisées pour chaque type de droit et les bornes UTC de FREE_APPLICATION. Cible de consommation XOR, unités positives et date de finalisation absente exactement pour RESERVED. Version et coût en crédits du tarif positifs, borne de fin supérieure au début. |
| `ai_analysis`, `ai_usage`, `platform_setting` | Crédit d’analyse positif ou nul avec tarif si facturé, date et acteur de revue présents ensemble. Numéro de tentative positif, tokens et coût estimé positifs ou nuls lorsqu’ils sont fournis, devise requise pour le coût. Version du réglage positive. |

#### Fonctions PL/pgSQL et triggers

Les CHECK valident une ligne. Utiliser des triggers pour consulter des références, empêcher la réécriture d’une ligne ou vérifier un total à la fin d’une transaction.

Générer une version vide et ajouter les instructions `CREATE FUNCTION` dans `up()` avec `$this->addSql()`. Déclarer les triggers après leurs fonctions. Pour une réconciliation, déclencher sur les deux tables qui peuvent modifier le total et lire leurs valeurs finales au commit. Prévoir un test où les deux écritures réussissent, puis un test où une seule écriture provoque le rollback.

| Fonction | Tables et moment | Condition à vérifier |
| --- | --- | --- |
| `protect_history()` | `protect_activity` et `protect_ai_usage` avant UPDATE ou DELETE. `protect_credit_delete`, `protect_resume_delete` et `protect_refund_delete` avant DELETE. | Refuser la réécriture ou la suppression selon la table. |
| `protect_snapshot()` | Avant UPDATE sur `resume`, `service_tariff`, `recruitment_order`, `subscription`. | Autoriser l’archivage unique du CV, préserver les termes tarifaires utilisés et l’historique des périodes, empêcher la modification du plan et du bénéficiaire contractuels. Préserver les autres champs immuables de commande. |
| `enforce_references()` | Avant INSERT ou UPDATE sur `candidate_profile`, `job_offer`, `application`, `interview`, `recruitment_order`, `payment`, `entitlement`, `ai_analysis`. `enforce_role_references` avant UPDATE OF `role` sur `app_user`. | Vérifier le rôle et les dépendances historiques, le recruteur et le droit de publication de l’offre, l’origine interne et les états terminaux de la candidature, l’affectation de l’entretien, les bénéficiaires et montants commerciaux, l’existence d’un achat confirmé et la concordance CV/offre avec la candidature de l’analyse. |
| `enforce_consumption()` | Avant INSERT ou UPDATE sur `credit_consumption`. | Verrouiller cible et lot. Contrôler bénéficiaire, validité, type de lot, exclusivité de l’allocation gratuite et transition d’une réservation unique. |
| `check_credit_total()` | Après INSERT ou UPDATE sur `entitlement` et `credit_consumption`, `DEFERRABLE INITIALLY DEFERRED`. | Comparer `used` à la somme des unités RESERVED et COMMITTED pour les droits gratuits et universels. |
| `enforce_refund()` | Avant INSERT ou UPDATE sur `payment_refund`. | Verrouiller le paiement, imposer le plafond des remboursements confirmés et en attente, préserver les termes de la demande et les états finaux. |
| `check_refund_total()` | Après INSERT ou UPDATE sur `payment` et `payment_refund`, `DEFERRABLE INITIALLY DEFERRED`. | Comparer `refunded_minor` à la somme des remboursements SUCCEEDED. |
| `enforce_activity_actor()` | Avant INSERT sur `application_activity`. | Réserver dépôt et retrait au candidat, les notes et les décisions au recruteur responsable. |

Le schéma logique et la [traçabilité UML](traceabilite-uml.md) donnent la cible de chaque référence. Le brouillon généré contenait zéro CHECK, exclusion, trigger et table Messenger. Pour vérifier la suite manuelle, consulter `pg_constraint`, `pg_indexes` et `pg_trigger` dans la base jetable puis exécuter les tests d’intégration qui tentent également des écritures SQL directes. [Documentation PostgreSQL sur les plages](https://www.postgresql.org/docs/17/rangetypes.html)

## 9.2 Commandes et Symfony Messenger

La file `async` et la file `failed` partagent `messenger_messages` sur la même connexion que les écritures métier. Reprendre `config/packages/messenger.yaml`, `src/Command/`, le message et son handler. La configuration garde `auto_setup: false`, et le filtre du schéma ORM exclut la table de transport.

Dans la **base jetable de reconstruction**, créer temporairement le transport avec les commandes suivantes. Reprendre le DDL obtenu dans une version dédiée, puis appliquer cette version sur une base vide en reconstruction. Le contrôle `psql` de cette révision a confirmé `bigint GENERATED BY DEFAULT AS IDENTITY`, six colonnes supplémentaires et un index `(queue_name, available_at, delivered_at, id)`. Donner un nom explicite à cet index si souhaité, comme `idx_messenger_delivery` dans la référence.

```powershell
php bin/console messenger:setup-transports --no-interaction --no-ansi
# Utiliser le rôle et le nom de la base jetable de reconstruction.
psql -d horizon_emploi_backend_maker_test -c '\d public.messenger_messages'
pg_dump --schema-only --no-owner --no-privileges --table=public.messenger_messages horizon_emploi_backend_maker_test
```

`messenger:setup-transports`, `psql \d` et `pg_dump --schema-only` ont été exécutées sur la base de reconstruction. Le dump a confirmé l’identité, la clé primaire et l’index du transport. [Documentation Symfony 7.4 sur le transport Doctrine](https://symfony.com/doc/7.4/messenger.html#doctrine-transport)

Étudier `Notifications::enqueue()`, `Notification::markSent()` et `NotificationDelivery`. La transaction inscrit la notification et le message ensemble. Le handler fixe la date d’envoi au premier passage, la boîte interne filtre sur cette date et `markRead()` conserve la première lecture. Les tests vérifient l’invisibilité du message avant le commit, la livraison idempotente et la portée du destinataire.

```powershell
php bin/console horizon:demo:load
php bin/console horizon:offers:import 1 demo 1 examples/offres-demo.json
php bin/console horizon:demo:submit 3 1 1
php bin/console messenger:consume async --limit=1 --time-limit=10
```

Les identifiants correspondent à ceux obtenus lors de la première exécution sur base vide. Les fixtures affichent les valeurs à utiliser pour la base courante. L’import distingue instantané complet et partiel. Pour l’expliquer, exécuter le test `testPartialImportDoesNotCloseMissingOffers` et observer la clôture seulement après l’instantané complet.

## Résultats de la révision

- MakerBundle a généré les **26 squelettes**. Les deux saisies interactives de Skill et CandidateProfile ont réussi. La génération d’un brouillon depuis le mapping complet et l’installation isolée des deux files ont réussi.
- Les **10 tests unitaires d’entités, 91 assertions**, ont réussi séparément.
- La suite complète du projet a réussi sous PostgreSQL 17.11 avec **27 tests et 284 assertions**. Elle conserve les 16 tests initiaux, ajoute le test de persistance ORM du profil et des microsecondes et inclut les 10 tests d’entités.
- La comparaison complète Doctrine conserve son écart attendu pour le SQL manuel. Le mapping seul a été validé. Voir le [rapport technique](rapport-technique.md) pour les commandes et le détail des résultats.

## Exercices

1. Créer une offre locale et expliquer le refus d’une publication lorsque l’échéance est passée. Montrer la condition portée par `JobOffer::publish()` et celle portée par PostgreSQL.
2. Importer deux annonces, puis rejouer un instantané partiel avec une seule annonce. Passer l’instantané en mode complet et vérifier le changement de statut de l’offre absente.
3. Ajouter au test des entretiens deux plages contiguës, puis faire déborder la deuxième d’une minute. Comparer le refus lors de la planification et le refus d’une écriture SQL directe.
4. Expliquer, à partir des lignes de `credit_consumption`, pourquoi le retrait d’une candidature conserve son débit, tandis que l’échec définitif d’une analyse libère sa réservation.
