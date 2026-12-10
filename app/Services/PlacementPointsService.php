<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;

class PlacementPointsService
{
    private const KEY = 'placement_points';

    public function get(): array
    {
        $setting = AppSetting::query()->find(self::KEY);

        if ($setting) {
            return [
                1 => (float) $setting->value['first'],
                2 => (float) $setting->value['second'],
                3 => (float) $setting->value['third'],
            ];
        }

        return config('tabulation.placement_points');
    }

    public function getPointsMap(): array
    {
        $points = $this->get();

        return [
            1 => $points[1] ?? $points['first'] ?? 10,
            2 => $points[2] ?? $points['second'] ?? 7,
            3 => $points[3] ?? $points['third'] ?? 5,
        ];
    }

    public function update(array $values, int $userId, string $ipAddress): array
    {
        $old = $this->get();
        $new = [
            'first' => (float) $values['first'],
            'second' => (float) $values['second'],
            'third' => (float) $values['third'],
        ];

        DB::transaction(function () use ($old, $new, $userId, $ipAddress): void {
            AppSetting::query()->updateOrCreate(
                ['key' => self::KEY],
                ['value' => $new]
            );

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'updated_placement_points',
                'model' => AppSetting::class,
                'model_id' => self::KEY,
                'old' => ['placement_points' => $old],
                'new' => ['placement_points' => $new],
                'ip' => $ipAddress,
            ]);
        });

        config(['tabulation.placement_points' => [
            1 => $new['first'],
            2 => $new['second'],
            3 => $new['third'],
        ]]);

        return $new;
    }
}
