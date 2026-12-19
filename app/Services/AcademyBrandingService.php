<?php

namespace App\Services;

use App\Models\AppSetting;

class AcademyBrandingService
{
    public const ASSETS = [
        'deped' => ['key' => 'academy_deped_logo', 'label' => 'DepEd / Bagong Pilipinas logo'],
        'regional' => ['key' => 'academy_regional_logo', 'label' => 'Regional logo'],
        'journalism' => ['key' => 'academy_journalism_logo', 'label' => 'Journalism logo'],
        'academy' => ['key' => 'academy_logo', 'label' => 'Academy logo'],
        'footer' => ['key' => 'academy_footer', 'label' => 'Footer image'],
    ];

    public function available(): array
    {
        $keys = AppSetting::query()->whereIn('key', array_column(self::ASSETS, 'key'))->pluck('key')->all();

        return array_map(fn (array $asset): bool => in_array($asset['key'], $keys, true), self::ASSETS);
    }
}
