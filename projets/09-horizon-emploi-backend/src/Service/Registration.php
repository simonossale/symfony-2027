<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CandidateProfile;
use App\Entity\User;
use App\Enum\Role;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class Registration
{
    public function __construct(
        private OrmTransaction $transaction,
        private UserPasswordHasherInterface $hasher,
        private ValidatorInterface $validator,
        private ClockInterface $clock,
    ) {
    }

    public function register(string $email, #[\SensitiveParameter] string $password, string $firstName, string $lastName): CandidateProfile
    {
        $email = User::normalizeEmail($email);
        $firstName = trim($firstName);
        $lastName = trim($lastName);
        $errors = $this->validator->validate(
            ['email' => $email, 'password' => $password, 'firstName' => $firstName, 'lastName' => $lastName],
            new Assert\Collection(fields: [
                'email' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 180)],
                'password' => [new Assert\NotBlank(), new Assert\Length(min: 12, max: 128)],
                'firstName' => [new Assert\NotBlank(), new Assert\Length(max: 100)],
                'lastName' => [new Assert\NotBlank(), new Assert\Length(max: 100)],
            ]),
        );
        if (count($errors) !== 0) {
            throw new DomainViolation('Invalid candidate registration.');
        }

        $now = $this->clock->now();
        $user = new User($email, '', Role::CANDIDATE, true, $now, $firstName, $lastName);
        $user->replacePasswordHash($this->hasher->hashPassword($user, $password));
        $profile = new CandidateProfile($user, $now);

        try {
            $this->transaction->run(function (EntityManagerInterface $em) use ($user, $profile): void {
                $em->persist($user);
                $em->persist($profile);
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new DomainViolation('Email is already registered.', previous: $exception);
        }

        return $profile;
    }
}
