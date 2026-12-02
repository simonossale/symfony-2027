# Corrigés du chapitre 2

## Réponses au quiz

1. $ introduit le nom d’une variable.
2. false : l’offre est clôturée.
3. Une chaîne ou null.
4. new crée un objet ; $this désigne l’objet courant.
5. private protège l’accès direct aux propriétés.
6. Une interface impose les signatures des méthodes.
7. Un trait réutilise du code ; extends crée un lien d’héritage.
8. Composer gère les dépendances et charge les classes suivant la correspondance PSR-4.
9. Non, l’attribut est une métadonnée que du code peut lire.
10. Le bloc catch correspondant traite l’exception.

## Solution 2.1. Vérifier une offre

Les trois paramètres sont booléens. $allowed est le résultat renvoyé par la fonction.

Fichier complet • corrige_01.php

```php
<?php

declare(strict_types=1);

function canApplyWithActiveAccount(
    bool $published,
    bool $closed,
    bool $candidateActive
): bool {
    return $published && !$closed && $candidateActive;
}

$allowed = canApplyWithActiveAccount(true, false, true);
var_dump($allowed);
$allowed = canApplyWithActiveAccount(true, false, false);
var_dump($allowed);
?>
```

Résultat obtenu (PHP CLI)

```text
bool(true)
bool(false)
```

Au deuxième appel, candidateActive est false. L’opérateur && rend donc le résultat false. Il ne s’agit que d’un contrôle initial.

## Solution 2.2. Enrichir ExerciseJobOffer

La classe et les tests sont réunis dans un seul fichier. $offer est une instance ; isPublished permet de lire l’état privé.

Fichier complet • corrige_02.php

```php
<?php

class ExerciseJobOffer
{
    private bool $published = false;
    public function __construct(private string $title) {}
    public function publish(): void
    {
        $this->published = true;
    }
    public function getTitle(): string
    {
        return $this->title;
    }
    public function isPublished(): bool
    {
        return $this->published;
    }
}

$offer = new ExerciseJobOffer('Développeur PHP');
var_dump($offer->isPublished());
$offer->publish();
var_dump($offer->isPublished());
?>
```

Résultat obtenu (PHP CLI)

```text
bool(false)
bool(true)
```

Le premier appel retourne false, valeur initiale. publish modifie cette propriété ; le deuxième appel renvoie true.

## Solution 2.3. Changer de canal

TestNotifier respecte la même interface que ConsoleNotifier. Nous changeons seulement l’objet fourni à ExercisePublicationService.

Fichier complet • corrige_03.php

```php
<?php

interface ExerciseNotifierInterface
{
    public function send(string $title): void;
}
class TestNotifier implements ExerciseNotifierInterface
{
    public function send(string $title): void
    {
        echo 'Test : '.$title, PHP_EOL;
    }
}
class ExercisePublicationService
{
    public function __construct(
        private ExerciseNotifierInterface $notifier
    ) {}
    public function publish(string $title): void
    {
        $this->notifier->send($title);
    }
}

$notifier = new TestNotifier();
$service = new ExercisePublicationService($notifier);
$service->publish('Développeur PHP');
?>
```

Résultat obtenu (PHP CLI)

```text
Test : Développeur PHP
```

Le service utilise le contrat ExerciseNotifierInterface. Il n’a pas besoin de connaître la classe concrète.

