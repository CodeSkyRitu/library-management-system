<?php
/**
 * MySQL-backed PHP session storage for horizontally scaled Vercel containers.
 */
declare(strict_types=1);

final class DatabaseSessionHandler implements SessionHandlerInterface
{
    private ?string $lockedSessionId = null;

    public function __construct(private PDO $pdo)
    {
        // This is idempotent and also upgrades databases imported before this
        // table was added to the bundled schema.
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS app_sessions (
                session_id VARCHAR(128) NOT NULL PRIMARY KEY,
                session_data MEDIUMBLOB NOT NULL,
                last_activity INT UNSIGNED NOT NULL,
                KEY idx_app_sessions_last_activity (last_activity)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return $this->releaseSessionLock();
    }

    public function read(string $id): string|false
    {
        $this->acquireSessionLock($id);

        $statement = $this->pdo->prepare(
            'SELECT session_data FROM app_sessions WHERE session_id = :id LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $data = $statement->fetchColumn();

        return $data === false ? '' : (string) $data;
    }

    public function write(string $id, string $data): bool
    {
        $this->acquireSessionLock($id);

        $statement = $this->pdo->prepare(
            'INSERT INTO app_sessions (session_id, session_data, last_activity)
             VALUES (:id, :data, :last_activity)
             ON DUPLICATE KEY UPDATE
                session_data = VALUES(session_data),
                last_activity = VALUES(last_activity)'
        );
        $statement->bindValue(':id', $id, PDO::PARAM_STR);
        $statement->bindValue(':data', $data, PDO::PARAM_LOB);
        $statement->bindValue(':last_activity', time(), PDO::PARAM_INT);

        return $statement->execute();
    }

    public function destroy(string $id): bool
    {
        $this->acquireSessionLock($id);

        $statement = $this->pdo->prepare(
            'DELETE FROM app_sessions WHERE session_id = :id'
        );

        return $statement->execute(['id' => $id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $cutoff = time() - $max_lifetime;
        $statement = $this->pdo->prepare(
            'DELETE FROM app_sessions WHERE last_activity < :cutoff'
        );
        $statement->execute(['cutoff' => $cutoff]);

        return $statement->rowCount();
    }

    /**
     * Lock one session for its full PHP read-modify-write request lifecycle.
     */
    private function acquireSessionLock(string $id): void
    {
        if ($this->lockedSessionId === $id) {
            return;
        }

        $this->releaseSessionLock();
        $statement = $this->pdo->prepare('SELECT GET_LOCK(:lock_name, 10)');
        $statement->execute(['lock_name' => $this->lockName($id)]);

        if ((int) $statement->fetchColumn() !== 1) {
            throw new RuntimeException('Could not acquire the database session lock.');
        }

        $this->lockedSessionId = $id;
    }

    private function releaseSessionLock(): bool
    {
        if ($this->lockedSessionId === null) {
            return true;
        }

        $id = $this->lockedSessionId;
        $this->lockedSessionId = null;

        $statement = $this->pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
        $statement->execute(['lock_name' => $this->lockName($id)]);

        return (int) $statement->fetchColumn() === 1;
    }

    private function lockName(string $id): string
    {
        // MySQL named locks allow at most 64 characters.
        return 'bookshelf_session_' . substr(hash('sha256', $id), 0, 40);
    }
}
