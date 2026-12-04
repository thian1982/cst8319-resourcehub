<?php
declare(strict_types=1);

class MaintenanceRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** @return MaintenanceNote[] newest first, with the resource name and who reported it */
    public function findPage(string $search, string $status, int $limit, int $offset): array
    {
        [$where, $params] = $this->filters($search, $status);
        $stmt = $this->pdo->prepare(
            "SELECT m.maintenance_note_id, m.resource_id, m.note, m.started_at, m.ended_at,
                    r.name AS resource_name, u.full_name AS reported_by
             FROM maintenance_notes m
             STRAIGHT_JOIN resources r ON r.resource_id = m.resource_id
             LEFT JOIN users u ON u.user_id = m.created_by_user_id
             $where
             ORDER BY m.started_at DESC, m.maintenance_note_id DESC
             LIMIT :lim OFFSET :off"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue('lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue('off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return array_map([MaintenanceNote::class, 'fromRow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function count(string $search, string $status): int
    {
        [$where, $params] = $this->filters($search, $status);
        $joins = '';
        if ($search !== '') {
            $joins = 'JOIN resources r ON r.resource_id = m.resource_id
                      LEFT JOIN users u ON u.user_id = m.created_by_user_id';
        }
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM maintenance_notes m $joins $where");
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** @return array{open:int, completed:int} */
    public function countOpenAndCompleted(): array
    {
        $row = $this->pdo->query(
            'SELECT COALESCE(SUM(ended_at IS NULL), 0) AS open_count,
                    COALESCE(SUM(ended_at IS NOT NULL), 0) AS completed_count
             FROM maintenance_notes'
        )->fetch(PDO::FETCH_ASSOC);

        return ['open' => (int) $row['open_count'], 'completed' => (int) $row['completed_count']];
    }

    public function findById(int $noteId): ?MaintenanceNote
    {
        $stmt = $this->pdo->prepare(
            'SELECT maintenance_note_id, resource_id, note, started_at, ended_at
             FROM maintenance_notes WHERE maintenance_note_id = :id'
        );
        $stmt->execute(['id' => $noteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? MaintenanceNote::fromRow($row) : null;
    }

    public function create(int $resourceId, int $userId, string $note): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO maintenance_notes (resource_id, created_by_user_id, note, started_at)
             VALUES (:resource_id, :user_id, :note, NOW())'
        );
        $stmt->execute(['resource_id' => $resourceId, 'user_id' => $userId, 'note' => $note]);

        return (int) $this->pdo->lastInsertId();
    }

    // Returns false if the note was already closed.
    public function close(int $noteId): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE maintenance_notes SET ended_at = NOW()
             WHERE maintenance_note_id = :id AND ended_at IS NULL'
        );
        $stmt->execute(['id' => $noteId]);

        return $stmt->rowCount() === 1;
    }

    public function countOpenForResource(int $resourceId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM maintenance_notes WHERE resource_id = :id AND ended_at IS NULL'
        );
        $stmt->execute(['id' => $resourceId]);

        return (int) $stmt->fetchColumn();
    }

    private function filters(string $search, string $status): array
    {
        $where = [];
        $params = [];
        if ($status === 'open') {
            $where[] = 'm.ended_at IS NULL';
        } elseif ($status === 'completed') {
            $where[] = 'm.ended_at IS NOT NULL';
        }
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $or = ['r.name LIKE :s1', 'm.note LIKE :s2', 'u.full_name LIKE :s3'];
            $params += ['s1' => $like, 's2' => $like, 's3' => $like];
            if (preg_match('/^(?:mnt-)?(\d+)$/i', $search, $m)) {
                $or[] = 'm.maintenance_note_id = :sid';
                $params['sid'] = (int) $m[1];
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }

        return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
    }
}
