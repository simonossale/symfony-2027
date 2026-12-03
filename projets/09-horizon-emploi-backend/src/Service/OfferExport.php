<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\Role;
use Doctrine\DBAL\Connection;

final readonly class OfferExport
{
    public function __construct(private Connection $db, private Access $access)
    {
    }

    /** @param resource $stream */
    public function write(int $actor, $stream): void
    {
        $this->access->requireRole($actor, Role::RECRUITER);
        $this->row($stream, ['id', 'slug', 'title', 'status', 'application_count']);
        $rows = $this->db->iterateAssociative('SELECT j.id, j.slug, j.title, j.status, count(a.id)
            FROM job_offer j LEFT JOIN application a ON a.job_offer_id=j.id WHERE j.responsible_recruiter_id=?
            GROUP BY j.id ORDER BY j.id', [$actor]);
        foreach ($rows as $row) {
            $this->row($stream, $row);
        }
    }

    /** @param resource $stream */
    private function row($stream, array $values): void
    {
        $cells = array_map(static function ($value): string {
            $text = (string) $value;

            return preg_match('/\A(?:\s*[=+@-]|\t|\r|\n)/u', $text) ? "'".$text : $text;
        }, array_values($values));
        if (fputcsv($stream, $cells, ';', '"', '') === false) {
            throw new \RuntimeException('CSV export failed.');
        }
    }
}
