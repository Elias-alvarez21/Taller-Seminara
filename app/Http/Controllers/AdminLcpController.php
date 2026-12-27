<?php

namespace App\Http\Controllers;

use App\Models\LcpRun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class AdminLcpController extends Controller
{
    public function index(): View
    {
        return view('admin.index', ['runs' => LcpRun::latest('id')->limit(20)->get()]);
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

    private function execute(string $operation, callable $callback): RedirectResponse
    {
        $lockPath = storage_path('app/lcp-admin.lock');
        if (!is_dir(dirname($lockPath))) { mkdir(dirname($lockPath), 0775, true); }
        $lock = fopen($lockPath, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) { fclose($lock); }
            return back()->withErrors(['operation' => 'Ya hay una operación de catálogo en curso.']);
        }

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
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
