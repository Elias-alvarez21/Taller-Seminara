<?php

namespace App\Console\Commands;

use App\Services\LcpCatalogDownloader;
use Illuminate\Console\Command;
use Throwable;

class DownloadLcpCatalog extends Command
{
    protected $signature = 'lcp:download {--output= : Archivo destino (CSV/XLSX)} {--dry-run : Descarga y valida sin guardar}';
    protected $description = 'Descarga y valida el catálogo remoto configurado de La Casa del Palier.';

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
