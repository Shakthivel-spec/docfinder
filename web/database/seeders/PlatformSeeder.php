<?php

namespace Database\Seeders;

use App\Models\NotificationTemplate;
use App\Models\Permission;
use App\Models\Specialty;
use App\Notifications\AppointmentNotification;
use Illuminate\Database\Seeder;

/**
 * Reference data required in every environment (including production):
 * admin permission catalogue, notification templates and starter specialties.
 * Idempotent. Contains NO accounts and NO credentials.
 */
class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Permission::CATALOG as $key => $label) {
            Permission::updateOrCreate(['key' => $key], ['label' => $label]);
        }

        // Pre-CRUD keys stay in the table so grants made before the per-action model keep working (see Permission::LEGACY).
        foreach (Permission::LEGACY as $key => $module) {
            Permission::updateOrCreate(['key' => $key], ['label' => 'Legacy: full access to '.$module]);
        }

        // Built-in role for the administrator of a hospital. Editable by the super admin, not deletable.
        $hospitalAdmin = \App\Models\AdminRole::updateOrCreate(
            ['key' => 'hospital-admin'],
            ['name' => 'Hospital admin', 'description' => 'Runs one hospital: doctors, schedules, patients, appointments, payments and reports.', 'is_system' => true],
        );
        if ($hospitalAdmin->wasRecentlyCreated) {
            $hospitalAdmin->permissions()->sync(Permission::whereIn('key', [
                'doctors.view', 'doctors.create', 'doctors.update', 'patients.view', 'patients.create', 'patients.update',
                'appointments.view', 'appointments.update', 'payments.view', 'payments.update', 'specialties.view',
                'reports.view', 'admins.view', 'admins.create', 'admins.update', 'audit.view', 'hospital.view', 'hospital.update',
            ])->pluck('id'));
        }

        $names = [
            'booked' => 'Appointment booked',
            'cancelled' => 'Appointment cancelled',
            'rescheduled' => 'Appointment rescheduled',
            'status_changed' => 'Appointment status updated',
            'time_changed' => 'Appointment time changed by support',
            'reminder_30m' => 'Reminder: 30 minutes before',
            'reminder_10m' => 'Reminder: 10 minutes before (room opens)',
            'reminder_start' => 'Reminder: start time (Join Consultation)',
            'reminder_24h' => 'Reminder: 24 hours before (no longer sent)',
            'reminder_1h' => 'Reminder: 1 hour before (no longer sent)',
            'reminder_join' => 'Reminder: join window open (no longer sent)',
        ];

        foreach (AppointmentNotification::defaultTemplates() as $key => $template) {
            // firstOrCreate: never overwrite wording an administrator has edited.
            NotificationTemplate::firstOrCreate(['key' => $key], [
                'name' => $names[$key],
                'subject' => $template['subject'],
                'body' => $template['body'],
                'is_active' => true,
            ]);
        }

        foreach ([
            ['General Medicine', 'Everyday health concerns, check-ups and referrals.', 'stethoscope'],
            ['Psychiatry & Therapy', 'Mental-health consultations and talk therapy.', 'brain'],
            ['Dermatology', 'Skin, hair and nail conditions.', 'sparkles'],
            ['Paediatrics', 'Healthcare for infants, children and teenagers.', 'baby'],
            ['Physiotherapy', 'Movement, rehabilitation and pain management.', 'activity'],
        ] as [$name, $description, $icon]) {
            Specialty::firstOrCreate(['name' => $name], ['description' => $description, 'icon' => $icon, 'status' => 'active']);
        }
    }
}
