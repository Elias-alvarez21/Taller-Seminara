<?php

namespace App\Console\Commands;

use App\Services\LcpCatalogDownloader;
use Illuminate\Console\Command;
use Throwable;

class DownloadLcpCatalog extends Command
{
    protected $signature = 'lcp:download {--output= : Archivo destino XLSX} {--dry-run : Descarga y valida sin guardar}';
    protected $description = 'Descarga el catálogo JSON de La Casa del Palier y genera el XLSX para el importador.';

    public function handle(LcpCatalogDownloader $downloader): int
    {
        try {
            $path = $downloader->download($this->option('dry-run') ? null : ($this->option('output') ?: null), (bool) $this->option('dry-run'));
            $this->info($this->option('dry-run') ? 'Descarga validada; no se guardó archivo.' : 'Catálogo descargado: ' . $path);
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}
