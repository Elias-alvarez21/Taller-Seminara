<?php

namespace App\Console\Commands;

use App\Services\LcpXlsxImportService;
use Illuminate\Console\Command;

class ImportLcpXlsx extends Command
{
    protected $signature = 'import:lcp-xlsx
        {--file= : Ruta al archivo XLSX (por defecto: LCP_XLSX_PATH o "La Casa Del Paliers.xlsx" en la raiz del proyecto)}
        {--proveedor= : Nombre de proveedor a usar en la clave de negocio}
        {--dry-run : Valida y calcula cambios sin escribir en la base}
        {--abort-on-error : Cancela y revierte toda la transacción ante el primer error de fila}';

    protected $description = 'Importa el catalogo local XLSX de La Casa del Palier a la tabla repuestos (upsert idempotente).';

    protected $aliases = ['import:lcp'];

    public function handle(LcpXlsxImportService $service): int
    {
        $file = (string) $this->option('file');
        if (trim($file) === '') {
            $file = (string) config('import.lcp.xlsx_path', base_path('La Casa Del Paliers.xlsx'));
        }
        $proveedor = $this->option('proveedor');
        $dryRun = (bool) $this->option('dry-run');
        $abortOnError = (bool) $this->option('abort-on-error');

        try {
            $stats = $service->import($file, is_string($proveedor) ? $proveedor : null, $dryRun, $abortOnError);
        } catch (\Throwable $e) {
            $this->error('Error al importar: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->info($dryRun ? 'Dry-run completado (sin escribir en la base).' : 'Importacion completada.');
        $this->line('Archivo: ' . $stats['file']);
        $this->line('Proveedor: ' . $stats['proveedor']);
        $this->line('Filas leidas: ' . $stats['rows_total']);
        $this->line('Importadas/aplicables: ' . $stats['imported']);
        $this->line('Creadas: ' . $stats['created']);
        $this->line('Actualizadas: ' . $stats['updated']);
        $this->line('Omitidas: ' . $stats['skipped']);
        $this->line('No disponibles: ' . $stats['unavailable']);
        if ($stats['snapshot_id'] !== null) {
            $this->line('Snapshot previo: ' . $stats['snapshot_id']);
        }
        $this->line('Errores: ' . count($stats['errors']));

        $limit = 20;
        $shown = 0;
        foreach ($stats['errors'] as $error) {
            $this->warn('- ' . $error);
            $shown++;
            if ($shown >= $limit) {
                $remaining = count($stats['errors']) - $shown;
                if ($remaining > 0) {
                    $this->warn('... y ' . $remaining . ' errores mas.');
                }
                break;
            }
        }

        return count($stats['errors']) > 0 ? self::FAILURE : self::SUCCESS;
    }
}
