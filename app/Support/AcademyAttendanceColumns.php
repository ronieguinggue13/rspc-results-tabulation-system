<?php

namespace App\Support;

use App\Models\AcademyActivity;
use Carbon\CarbonPeriod;

class AcademyAttendanceColumns
{
    public const ALL = [
        'index' => 'Index Number',
        'number' => 'LRN / Employee Number',
        'name' => 'Complete Name (Last Name, First Name)',
        'role' => 'Role and Category Code',
        'division' => 'Division Code',
        'school' => 'School / Office',
        'school_paper' => 'School Paper / Station',
        'time_in' => 'Time In',
        'time_out' => 'Time Out',
        'signature' => 'Signature',
    ];

    public static function meal(AcademyActivity $activity): array
    {
        $columns = array_diff_key(self::ALL, array_flip(['time_in', 'time_out', 'signature']));
        foreach (CarbonPeriod::create($activity->start_date, $activity->end_date) as $index => $date) {
            $day = $index + 1;
            $columns['day_'.$day] = 'Day '.$day.' ('.$date->format('F j, Y').')';
        }

        return $columns;
    }
}
