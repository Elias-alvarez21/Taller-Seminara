<?php

namespace App\Services;

use RuntimeException;

/**
 * Shared non-blocking flock used by both the admin panel and Artisan commands
 * so a scheduled run cannot overlap a manual operation on the same SQLite DB.
 */
class LcpCatalogLock
{
    public const BUSY_MESSAGE = 'Ya hay una operación de catálogo en curso.';

    /**
     * @return (callable(): void)|null Releaser when acquired, null when another operation is running.
     */
    public function acquire(): ?callable
    {
        $lockPath = storage_path('app/lcp-admin.lock');
        if (!is_dir(dirname($lockPath))) {
            @mkdir(dirname($lockPath), 0775, true);
        }

        $lock = @fopen($lockPath, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            return null;
        }

        return function () use ($lock): void {
            flock($lock, LOCK_UN);
            fclose($lock);
        };
    }

    /**
     * Runs a callback while holding the shared lock; releases it even on failure.
     */
    public function run(callable $callback): mixed
    {
        $release = $this->acquire();
        if ($release === null) {
            throw new RuntimeException(self::BUSY_MESSAGE);
        }

        try {
            return $callback();
        } finally {
            $release();
        }
    }
}
