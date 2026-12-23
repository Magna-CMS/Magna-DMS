<?php

declare(strict_types=1);

namespace Magna\Dms\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Key/value settings stored in `dms_settings` as JSON. The only one today is
 * the default plan.
 */
final class DmsSettings
{
    public const DEFAULT_PLAN = 'default_plan';

    /** @return array{enabled: bool, storage_mb: int|null, files: int|null} */
    public function defaultPlan(): array
    {
        $stored = $this->get(self::DEFAULT_PLAN);
        $seed = config('dms.default_plan');
        $plan = is_array($stored) ? $stored : (is_array($seed) ? $seed : []);

        return [
            'enabled' => (bool) ($plan['enabled'] ?? false),
            'storage_mb' => $this->nullableInt($plan['storage_mb'] ?? null),
            'files' => $this->nullableInt($plan['files'] ?? null),
        ];
    }

    /** @param  array{enabled: bool, storage_mb: int|null, files: int|null}  $plan */
    public function setDefaultPlan(array $plan): void
    {
        $this->put(self::DEFAULT_PLAN, $plan);
    }

    public function get(string $key): mixed
    {
        if (! Schema::hasTable('dms_settings')) {
            return null;
        }

        $raw = DB::table('dms_settings')->where('key', $key)->value('value');

        return is_string($raw) ? json_decode($raw, true) : null;
    }

    public function put(string $key, mixed $value): void
    {
        $now = now();

        DB::table('dms_settings')->upsert(
            [['key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now]],
            ['key'],
            ['value', 'updated_at'],
        );
    }

    private function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
