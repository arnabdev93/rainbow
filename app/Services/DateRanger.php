<?php

namespace App\Services;
use Illuminate\Support\Carbon;
class DateRanger
{
    public static function resolveDateRange(string $preset, ?string $from, ?string $to): array
    {
        try {
            return match ($preset) {
                'today' => [now()->startOfDay(), now()->endOfDay()],
                '7days' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
                '30days' => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
                'custom' => [
                    $from ? Carbon::parse($from)->startOfDay() : null,
                    $to ? Carbon::parse($to)->endOfDay() : null,
                ],
                default => [null, null],
            };
        } catch (\Throwable $e) {
            return [now()->startOfDay(), now()->endOfDay()];
        }
    }
}
