<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class CrmSetting extends Model
{
    protected $fillable = ['key', 'value', 'group'];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        return Cache::remember("crm_setting:{$key}", 300, function () use ($key, $default) {
            $setting = self::where('key', $key)->first();

            return $setting ? $setting->value : $default;
        });
    }

    public static function getJson(string $key, array $default = []): array
    {
        $raw = self::getValue($key);
        if (! $raw) {
            return $default;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : $default;
    }

    public static function setValue(string $key, mixed $value, string $group = 'general'): self
    {
        $stored = is_array($value) ? json_encode($value) : (is_bool($value) ? ($value ? '1' : '0') : (string) ($value ?? ''));

        $setting = self::updateOrCreate(
            ['key' => $key],
            ['value' => $stored, 'group' => $group]
        );

        Cache::forget("crm_setting:{$key}");

        return $setting;
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $val = self::getValue($key);
        if ($val === null || $val === '') {
            return $default;
        }

        return in_array(strtolower((string) $val), ['1', 'true', 'yes', 'on'], true);
    }
}
