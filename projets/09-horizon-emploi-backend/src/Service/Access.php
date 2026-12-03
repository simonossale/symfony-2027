<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\Role;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final readonly class Access
{
    public function __construct(private Connection $db)
    {
    }

    public function requireRole(int $actor, Role $role): void
    {
        if ($this->role($actor) !== $role) {
            throw new AccessDeniedException('Operation outside this account scope.');
        }
    }

    public function role(int $actor): Role
    {
        $role = $this->db->fetchOne('SELECT role FROM app_user WHERE id = ? AND is_active', [$actor]);

        return $role === false ? throw new AccessDeniedException('Active account required.') : Role::from($role);
    }

    public function candidate(int $actor, bool $lock = false): int
    {
        $this->requireRole($actor, Role::CANDIDATE);
        $sql = 'SELECT id FROM candidate_profile WHERE user_id = ?';
        $id = $this->db->fetchOne($sql.($lock ? ' FOR UPDATE' : ''), [$actor]);

        return $id === false ? throw new AccessDeniedException('Candidate profile required.') : (int) $id;
    }

    public function recruiter(int $actor, array $offer): void
    {
        $this->requireRole($actor, Role::RECRUITER);
        if ((int) $offer['responsible_recruiter_id'] !== $actor) {
            throw new AccessDeniedException('Offer belongs to another recruiter.');
        }
    }
}
