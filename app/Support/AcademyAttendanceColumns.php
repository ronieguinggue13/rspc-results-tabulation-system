<?php

namespace App\Support;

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

    public static function meal(): array
    {
        return array_diff_key(self::ALL, array_flip(['time_in', 'time_out']));
    }
}
