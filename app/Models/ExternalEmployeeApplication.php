<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExternalEmployeeApplication extends Model
{
    protected $connection = 'external_db';

    protected $table = 'external_employee_applications';

    protected $fillable = [
        'external_employee_id',
        'dtr_date',
        'application_type',
        'custom_label',
    ];

    public const PRINT_LABELS = [
        'official_time' => 'Official Time ( OT )',
        'official_business' => 'Official Business ( OB )',
        'vacation_leave' => 'Leave (Vacation Leave)',
        'sick_leave' => 'Leave (Sick Leave)',
        'forced_leave' => 'Leave (Forced Leave)',
        'special_privilege_leave' => 'Leave (Special Privilege Leave)',
        'cto' => 'Compensatory Time Off ( C T O )',
    ];

    public function getPrintLabelAttribute(): string
    {
        if ($this->application_type === 'custom') {
            return trim((string) $this->custom_label) ?: 'Application';
        }

        return self::PRINT_LABELS[$this->application_type]
            ?? (trim((string) $this->custom_label) ?: ucwords(str_replace('_', ' ', (string) $this->application_type)));
    }
}
