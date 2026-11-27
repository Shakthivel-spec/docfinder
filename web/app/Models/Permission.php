<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends Model
{
    /** Modules a (hospital) admin can be given access to. Each has view / create / update / delete permissions. */
    public const MODULES = [
        'doctors' => 'Doctors',
        'patients' => 'Patients',
        'appointments' => 'Appointments',
        'payments' => 'Payments',
        'specialties' => 'Specialties',
        'notifications' => 'Notification templates',
        'reports' => 'Reports',
        'settings' => 'Settings',
        'admins' => 'Admin users',
        'audit' => 'Activity log',
        'hospital' => 'Hospital profile',
    ];

    public const ACTIONS = ['view' => 'View', 'create' => 'Create', 'update' => 'Update', 'delete' => 'Delete'];

    /**
     * Keys from before the per-action model. A stored legacy grant still works: it expands to every action of its
     * module. A legacy key that code asks about means "can open the module" (view).
     */
    public const LEGACY = [
        'manage_doctors' => 'doctors',
        'manage_specialties' => 'specialties',
        'manage_patients' => 'patients',
        'manage_appointments' => 'appointments',
        'manage_payments' => 'payments',
        'manage_notifications' => 'notifications',
        'view_reports' => 'reports',
        'manage_settings' => 'settings',
        'manage_admins' => 'admins',
        'view_audit_log' => 'audit',
    ];

    /** Permission keys that can be granted to non-super admins: "doctors.view" => "Doctors: View". */
    public const CATALOG = [
        'doctors.view' => 'Doctors: View', 'doctors.create' => 'Doctors: Create', 'doctors.update' => 'Doctors: Update', 'doctors.delete' => 'Doctors: Delete',
        'patients.view' => 'Patients: View', 'patients.create' => 'Patients: Create', 'patients.update' => 'Patients: Update', 'patients.delete' => 'Patients: Delete',
        'appointments.view' => 'Appointments: View', 'appointments.create' => 'Appointments: Create', 'appointments.update' => 'Appointments: Update', 'appointments.delete' => 'Appointments: Delete',
        'payments.view' => 'Payments: View', 'payments.create' => 'Payments: Create', 'payments.update' => 'Payments: Update', 'payments.delete' => 'Payments: Delete',
        'specialties.view' => 'Specialties: View', 'specialties.create' => 'Specialties: Create', 'specialties.update' => 'Specialties: Update', 'specialties.delete' => 'Specialties: Delete',
        'notifications.view' => 'Notification templates: View', 'notifications.create' => 'Notification templates: Create', 'notifications.update' => 'Notification templates: Update', 'notifications.delete' => 'Notification templates: Delete',
        'reports.view' => 'Reports: View', 'reports.create' => 'Reports: Create', 'reports.update' => 'Reports: Update', 'reports.delete' => 'Reports: Delete',
        'settings.view' => 'Settings: View', 'settings.create' => 'Settings: Create', 'settings.update' => 'Settings: Update', 'settings.delete' => 'Settings: Delete',
        'admins.view' => 'Admin users: View', 'admins.create' => 'Admin users: Create', 'admins.update' => 'Admin users: Update', 'admins.delete' => 'Admin users: Delete',
        'audit.view' => 'Activity log: View', 'audit.create' => 'Activity log: Create', 'audit.update' => 'Activity log: Update', 'audit.delete' => 'Activity log: Delete',
        'hospital.view' => 'Hospital profile: View', 'hospital.create' => 'Hospital profile: Create', 'hospital.update' => 'Hospital profile: Update', 'hospital.delete' => 'Hospital profile: Delete',
    ];

    protected $fillable = ['key', 'label'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** The key to test for a requested permission (legacy "manage_x" becomes "x.view"). */
    public static function normalize(string $key): string
    {
        return isset(self::LEGACY[$key]) ? self::LEGACY[$key].'.view' : $key;
    }

    /**
     * Expands granted keys: a legacy grant covers every action of its module.
     *
     * @param  iterable<string>  $granted
     * @return list<string>
     */
    public static function expand(iterable $granted): array
    {
        $out = [];
        foreach ($granted as $key) {
            if (isset(self::LEGACY[$key])) {
                foreach (array_keys(self::ACTIONS) as $action) {
                    $out[] = self::LEGACY[$key].'.'.$action;
                }
            } else {
                $out[] = $key;
            }
        }

        return array_values(array_unique($out));
    }
}
