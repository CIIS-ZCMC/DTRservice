<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $table = "attendances";

    protected $fillable = [
        'title',
        'attendance_key',
        'open_date',
        'closing_date',
        'pull_start_time',
        'pull_end_time',
    ];

    public function informations()
    {
        return $this->hasMany(AttendanceInformation::class, 'attendances_id');
    }
}
