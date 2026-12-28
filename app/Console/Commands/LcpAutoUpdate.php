<?php

namespace App\Console\Commands;

use App\Services\LcpAutoUpdateService;
use Illuminate\Console\Command;

class LcpAutoUpdate extends Command
{
    protected $signature = 'lcp:auto-update {--dry-run : Comprueba la fecha y el lock sin descargar ni modificar la base}';

    protected $description = 'Ejecuta la actualización automática opcional de precios programada desde el panel de administración.';

    public function handle(LcpAutoUpdateService $service): int
    {
        $result = $service->run((bool) $this->option('dry-run'));

        if ($result['status'] === 'failed') {
            $this->error($result['message']);
            return self::FAILURE;
        }
        if ($result['status'] === 'busy') {
            $this->warn($result['message']);
            return self::SUCCESS;
        }

        $this->info($result['message']);
        return self::SUCCESS;
    }
}
