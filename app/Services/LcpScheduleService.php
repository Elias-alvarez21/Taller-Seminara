<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Persists the optional auto-update datetime in the same SQLite database,
 * editable from the admin panel and readable by Artisan.
 */
class LcpScheduleService
{
    public const KEY_AUTO_UPDATE_AT = 'auto_update_at';
    public const KEY_LAST_RUN_AT = 'auto_update_last_run';
    public const KEY_LAST_RUN_STATUS = 'auto_update_status';

    public function getAutoUpdateAt(): ?CarbonImmutable
    {
        $value = $this->get(self::KEY_AUTO_UPDATE_AT);
        if ($value === null || trim($value) === '') {
            return null;
        }

        $timezone = (string) config('app.timezone', 'UTC');
        $parsed = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $value, $timezone);
        if ($parsed === false) {
            return null;
        }

        return $parsed;
    }

    public function setAutoUpdateAt(?string $dateTime): void
    {
        $this->set(self::KEY_AUTO_UPDATE_AT, $dateTime !== null && trim($dateTime) !== '' ? trim($dateTime) : null);
    }

    public function clearAutoUpdateAt(): void
    {
        $this->setAutoUpdateAt(null);
    }

    public function getLastRunAt(): ?string
    {
        return $this->get(self::KEY_LAST_RUN_AT);
    }

    public function recordLastRun(string $status): void
    {
        $now = now()->format('Y-m-d H:i:s');
        $this->set(self::KEY_LAST_RUN_AT, $now);
        $this->set(self::KEY_LAST_RUN_STATUS, $status);
    }

    /**
     * @return array{enabled:bool,date:string,hour:string,minute:string,last_run:?string,last_status:?string}
     */
    public function viewData(): array
    {
        $at = $this->getAutoUpdateAt();
        return array(
            'enabled' => $at !== null,
            'date' => $at !== null ? $at->format('Y-m-d') : '',
            'hour' => $at !== null ? $at->format('H') : '',
            'minute' => $at !== null ? $at->format('i') : '',
            'last_run' => $this->getLastRunAt(),
            'last_status' => $this->get(self::KEY_LAST_RUN_STATUS),
        );
    }

    private function get(string $key): ?string
    {
        $value = DB::table('lcp_settings')->where('key', $key)->value('value');
        return $value === null ? null : (string) $value;
    }

    private function set(string $key, ?string $value): void
    {
        $now = now();
        $existing = DB::table('lcp_settings')->where('key', $key)->first();
        if ($existing) {
            DB::table('lcp_settings')->where('id', $existing->id)->update(array(
                'value' => $value,
                'updated_at' => $now,
            ));
            return;
        }

        DB::table('lcp_settings')->insert(array(
            'key' => $key,
            'value' => $value,
            'created_at' => $now,
            'updated_at' => $now,
        ));
    }
}
