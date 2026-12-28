<?php

namespace App\Services;

use App\Models\LcpRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Unattended price update: shared lock + optional DB-configured date +
 * download + snapshot/import with all-or-nothing row error policy + run history.
 */
class LcpAutoUpdateService
{
    public function __construct(
        private readonly LcpCatalogLock $lock,
        private readonly LcpScheduleService $schedule,
        private readonly LcpCatalogDownloader $downloader,
        private readonly LcpXlsxImportService $importer,
    ) {
    }

    /**
     * @return array{status:string,message:string}
     */
    public function run(bool $dryRun = false): array
    {
        $release = $this->lock->acquire();
        if ($release === null) {
            return array('status' => 'busy', 'message' => LcpCatalogLock::BUSY_MESSAGE . ' Se omitió esta ejecución.');
        }

        try {
            $scheduledAt = $this->schedule->getAutoUpdateAt();
            if ($scheduledAt === null) {
                return array('status' => 'disabled', 'message' => 'No hay actualización automática programada.');
            }
            if ($scheduledAt->greaterThan(now())) {
                return array('status' => 'pending', 'message' => 'La actualización programada aún no vence: ' . $scheduledAt->format('Y-m-d H:i') . '.');
            }
            if ($dryRun) {
                return array('status' => 'dry-run', 'message' => 'Dry-run: la actualización está vencida y se ejecutaría ahora, sin descargar ni modificar la base.');
            }

            $run = LcpRun::create(array('operation' => 'auto_update', 'status' => 'running', 'started_at' => now()));
            try {
                $path = $this->downloader->download();
                $stats = $this->importer->import($path, null, false, true);

                DB::transaction(function (): void {
                    $this->schedule->clearAutoUpdateAt();
                    $this->schedule->recordLastRun('succeeded');
                });

                $run->update(array(
                    'status' => 'succeeded',
                    'finished_at' => now(),
                    'summary' => array(
                        'message' => 'Actualización automática completada.',
                        'imported' => $stats['imported'],
                        'unavailable' => $stats['unavailable'],
                    ),
                ));

                return array('status' => 'succeeded', 'message' => 'Actualización automática completada.');
            } catch (Throwable $exception) {
                // Never persist exception messages or command output: they may contain credentials.
                Log::error('Actualización automática LCP falló', array(
                    'operation' => 'auto_update',
                    'exception' => $exception::class,
                    'code' => $exception->getCode(),
                    'location' => $exception->getFile() . ':' . $exception->getLine(),
                ));
                $error = 'La actualización automática falló. Revise la configuración y los registros locales del servidor.';
                $run->update(array('status' => 'failed', 'finished_at' => now(), 'error' => $error));
                $this->schedule->recordLastRun('failed');

                return array('status' => 'failed', 'message' => $error);
            }
        } finally {
            $release();
        }
    }
}
