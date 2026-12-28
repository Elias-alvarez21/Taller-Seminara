<?php

namespace App\Http\Controllers;

use App\Models\LcpRun;
use App\Services\LcpCatalogLock;
use App\Services\LcpScheduleService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class AdminLcpController extends Controller
{
    public function __construct(
        private readonly LcpCatalogLock $lock,
        private readonly LcpScheduleService $schedule,
    ) {
    }

    public function index(): View
    {
        return view('admin.index', array(
            'runs' => LcpRun::latest('id')->limit(20)->get(),
            'schedule' => $this->schedule->viewData(),
        ));
    }

    public function download(Request $request): RedirectResponse
    {
        $validated = $request->validate(['mode' => ['required', 'in:validate,download']]);
        return $this->execute($validated['mode'] === 'validate' ? 'validate' : 'download', function () use ($validated): array {
            $code = Artisan::call('lcp:download', $validated['mode'] === 'validate' ? ['--dry-run' => true] : []);
            if ($code !== 0) { throw new \RuntimeException('La validación o descarga no pudo completarse.'); }
            return ['message' => $validated['mode'] === 'validate' ? 'Catálogo validado; no se guardó archivo.' : 'Catálogo descargado.'];
        });
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['catalog' => ['required', 'file', 'mimes:xlsx', 'max:51200']]);
        return $this->execute('import', function () use ($request): array {
            $path = $request->file('catalog')->storeAs('admin-imports', 'lcp-' . bin2hex(random_bytes(8)) . '.xlsx', 'local');
            try {
                $code = Artisan::call('import:lcp-xlsx', ['--file' => Storage::disk('local')->path($path)]);
                if ($code !== 0) { throw new \RuntimeException('La importación no pudo completarse; revise el archivo XLSX.'); }
                return ['message' => 'Importación XLSX completada.'];
            } finally {
                Storage::disk('local')->delete($path);
            }
        });
    }

    public function saveSchedule(Request $request): RedirectResponse
    {
        $validated = $request->validate(array(
            'auto_update_enabled' => array('required', 'in:0,1'),
            'auto_update_date' => array('required_if:auto_update_enabled,1', 'nullable', 'date_format:Y-m-d'),
            'auto_update_hour' => array('required_if:auto_update_enabled,1', 'nullable', 'integer', 'between:0,23'),
            'auto_update_minute' => array('required_if:auto_update_enabled,1', 'nullable', 'integer', 'between:0,59'),
        ));

        $scheduledAt = null;
        if ($validated['auto_update_enabled'] === '1') {
            $combined = $validated['auto_update_date'] . ' '
                . sprintf('%02d:%02d', (int) $validated['auto_update_hour'], (int) $validated['auto_update_minute']);
            $parsed = Carbon::createFromFormat('Y-m-d H:i', $combined, (string) config('app.timezone', 'UTC'));
            if ($parsed === false || !$parsed->isFuture()) {
                return back()->withErrors(array('auto_update_date' => 'La fecha y hora de actualización deben ser futuras.'))->withInput();
            }
            $scheduledAt = $parsed->format('Y-m-d H:i:s');
        }

        return $this->execute('schedule', function () use ($scheduledAt): array {
            $this->schedule->setAutoUpdateAt($scheduledAt);
            return array('message' => $scheduledAt !== null
                ? 'Actualización automática programada para ' . $scheduledAt . '.'
                : 'Actualización automática desactivada.');
        });
    }

    private function execute(string $operation, callable $callback): RedirectResponse
    {
        $release = $this->lock->acquire();
        if ($release === null) {
            return back()->withErrors(['operation' => LcpCatalogLock::BUSY_MESSAGE]);
        }

        try {
            $run = LcpRun::create(['operation' => $operation, 'status' => 'running', 'started_at' => now()]);
            try {
                $run->update(['status' => 'succeeded', 'finished_at' => now(), 'summary' => $callback()]);
                return back()->with('status', 'La operación terminó correctamente.');
            } catch (Throwable $exception) {
                // Never persist command output or exception messages: they may contain credentials or local details.
                // Se registra en el log local solo el tipo y la ubicacion de la excepcion (sin mensaje),
                // para poder diagnosticar sin volcar posibles credenciales en la BD ni en el log.
                Log::error('Operación LCP falló', [
                    'operation' => $operation,
                    'exception' => $exception::class,
                    'code' => $exception->getCode(),
                    'location' => $exception->getFile() . ':' . $exception->getLine(),
                ]);
                $run->update(['status' => 'failed', 'finished_at' => now(), 'error' => 'La operación falló. Revise la configuración y los registros locales del servidor.']);
                return back()->withErrors(['operation' => 'La operación falló. Revise la configuración y los registros locales del servidor.']);
            }
        } finally {
            $release();
        }
    }
}
