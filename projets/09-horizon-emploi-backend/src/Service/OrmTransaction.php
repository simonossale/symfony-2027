<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

final readonly class OrmTransaction
{
    public function __construct(private ManagerRegistry $doctrine)
    {
    }

    /**
     * @template T
     * @param callable(EntityManagerInterface): T $work
     * @return T
     */
    public function run(callable $work): mixed
    {
        /** @var EntityManagerInterface $manager */
        $manager = $this->doctrine->getManager();
        try {
            return $manager->getConnection()->transactional(function () use ($work, $manager): mixed {
                $result = $work($manager);
                $manager->flush();

                return $result;
            });
        } catch (\Throwable $error) {
            // A DBAL rollback does not undo changes to PHP objects.
            if ($manager->isOpen()) {
                $manager->clear();
            } else {
                $this->doctrine->resetManager();
            }

            throw $error;
        }
    }
}
