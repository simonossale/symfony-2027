<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ResumeStorage
{
    public function __construct(
        private Connection $db,
        private Access $access,
        private ClockInterface $clock,
        #[Autowire('%kernel.project_dir%/var/private/resumes')] private string $directory,
    ) {
    }

    public function store(int $actor, string $originalName, string $contents): int
    {
        $size = strlen($contents);
        $name = basename(str_replace('\\', '/', $originalName));
        if ($size === 0 || $size > 5_000_000 || $name === '' || mb_strlen($name) > 255
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) !== 'application/pdf') {
            throw new DomainViolation('A PDF of up to 5 MB is required.');
        }
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Private resume directory is not writable.');
        }
        $key = bin2hex(random_bytes(32));
        $path = $this->path($key);
        $created = false;
        try {
            return $this->db->transactional(function () use ($actor, $name, $contents, $key, $path, $size, &$created): int {
                $candidate = $this->access->candidate($actor, lock: true);
                $stream = fopen($path, 'xb');
                if ($stream === false) {
                    throw new \RuntimeException('Unable to create private resume.');
                }
                $created = true;
                try {
                    if (fwrite($stream, $contents) !== $size || !fflush($stream)) {
                        throw new \RuntimeException('Unable to write private resume.');
                    }
                } finally {
                    fclose($stream);
                }

                return (int) $this->db->fetchOne(<<<'SQL'
                    INSERT INTO resume (candidate_id, version, storage_key, original_name, mime_type, size_bytes, sha256, created_at)
                    SELECT ?, COALESCE(MAX(version), 0) + 1, ?, ?, 'application/pdf', ?, ?, ?
                    FROM resume WHERE candidate_id = ?
                    RETURNING id
                    SQL, [$candidate, $key, $name, $size, hash('sha256', $contents), DateSql::timestamp($this->clock->now()), $candidate]);
            });
        } catch (\Throwable $error) {
            if ($created) {
                @unlink($path);
            }
            throw $error;
        }
    }

    public function archive(int $actor, int $resume): void
    {
        $candidate = $this->access->candidate($actor);
        $this->db->executeStatement('UPDATE resume SET archived_at=COALESCE(archived_at, ?) WHERE id=? AND candidate_id=?',
            [DateSql::timestamp($this->clock->now()), $resume, $candidate]);
    }

    public function download(int $actor, int $resume): string
    {
        return $this->read($this->db->fetchAssociative('SELECT storage_key, sha256 FROM resume WHERE id=? AND candidate_id=?',
            [$resume, $this->access->candidate($actor)]));
    }

    public function downloadForApplication(int $actor, int $application): string
    {
        $this->access->requireRole($actor, \App\Enum\Role::RECRUITER);

        return $this->read($this->db->fetchAssociative('SELECT r.storage_key, r.sha256 FROM resume r
            JOIN application a ON r.id=a.resume_id JOIN job_offer j ON j.id=a.job_offer_id
            WHERE a.id=? AND j.responsible_recruiter_id=?', [$application, $actor]));
    }

    private function read(array|false $resume): string
    {
        if ($resume === false) {
            throw new \Symfony\Component\Security\Core\Exception\AccessDeniedException('Resume outside this account scope.');
        }
        $contents = @file_get_contents($this->path($resume['storage_key']));
        if ($contents === false || !hash_equals($resume['sha256'], hash('sha256', $contents))) {
            throw new \RuntimeException('Resume is unavailable or corrupted.');
        }

        return $contents;
    }

    private function path(string $key): string
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $key)) {
            throw new \RuntimeException('Invalid private storage key.');
        }

        return $this->directory.DIRECTORY_SEPARATOR.$key.'.pdf';
    }
}
