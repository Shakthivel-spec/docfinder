<?php

namespace App\Support;

use App\Models\User;

/** Sidebar of the three web portals (admin console, doctor portal, patient portal). */
class Navigation
{
    /** @return list<array{label: string, route: string, icon: string, match: string, group: string|null, tone: string}> */
    public static function for(User $user): array
    {
        if ($user->isDoctor()) {
            return self::doctorItems($user);
        }
        if ($user->isPatient()) {
            return self::patientItems($user);
        }

        return collect([
            ['Dashboard', 'admin.dashboard', 'home', 'admin.dashboard', null, 'Overview', 'teal'],
            ['Notifications', 'admin.inbox.index', 'bell', 'admin.inbox.*', null, 'Overview', 'amber'],
            ['Hospitals', 'admin.hospitals.index', 'hospital', 'admin.hospitals.*', 'super', 'Platform', 'teal'],
            ['Plans', 'admin.plans.index', 'tag', 'admin.plans.*', 'super', 'Platform', 'amber'],
            ['Invoices', 'admin.invoices.index', 'credit-card', 'admin.invoices.*', 'super', 'Platform', 'orange'],
            ['Roles', 'admin.roles.index', 'shield', 'admin.roles.*', 'super', 'Platform', 'violet'],
            ['App download', 'admin.app-release.edit', 'smartphone', 'admin.app-release.*', 'super', 'Platform', 'sky'],
            ['Developer', 'admin.developer.index', 'cog', 'admin.developer.*', 'super', 'Platform', 'slate'],
            ['My hospital', 'admin.hospital.edit', 'hospital', 'admin.hospital.*', 'hospital.view', 'Overview', 'teal'],
            ['Billing', 'admin.billing.index', 'credit-card', 'admin.billing.*', 'hospital.view', 'Overview', 'orange'],
            ['Appointments', 'admin.appointments.index', 'calendar', 'admin.appointments.*', 'appointments.view', 'Directory', 'sky'],
            ['Doctors', 'admin.doctors.index', 'stethoscope', 'admin.doctors.*', 'doctors.view', 'Directory', 'emerald'],
            ['Patients', 'admin.patients.index', 'users', 'admin.patients.*', 'patients.view', 'Directory', 'violet'],
            ['Support requests', 'admin.support.index', 'message-square', 'admin.support.*', 'appointments.view', 'Directory', 'rose'],
            ['Specialties', 'admin.specialties.index', 'tag', 'admin.specialties.*', 'specialties.view', 'Directory', 'amber'],
            ['Payments', 'admin.payments.index', 'credit-card', 'admin.payments.*', 'payments.view', 'Insights', 'orange'],
            ['Reports', 'admin.reports.index', 'chart', 'admin.reports.*', 'reports.view', 'Insights', 'rose'],
            ['Email templates', 'admin.notifications.index', 'mail', 'admin.notifications.*', 'super', 'System', 'sky'],
            ['Admin users', 'admin.admins.index', 'shield', 'admin.admins.*', 'admins.view', 'System', 'violet'],
            ['Settings', 'admin.settings.edit', 'cog', 'admin.settings.*', 'super', 'System', 'slate'],
            ['Activity log', 'admin.audit.index', 'document', 'admin.audit.*', 'audit.view', 'System', 'emerald'],
        ])->filter(fn ($i) => match (true) {
            ! $i[4] => true,
            $i[4] === 'super' => $user->isSuperAdmin(),
            $i[4] === 'hospital.view' => ! $user->isSuperAdmin() && $user->hasPermission('hospital.view'),
            default => $user->hasPermission($i[4]),
        })
            ->map(fn ($i) => ['label' => $i[0], 'route' => $i[1], 'icon' => $i[2], 'match' => $i[3], 'group' => $i[5], 'tone' => $i[6],
                'badge' => match ($i[1]) {
                    'admin.inbox.index' => $user->unreadNotifications()->count(),
                    'admin.support.index' => app(\App\Services\SupportService::class)->unreadForStaff($user),
                    default => 0,
                }])
            ->values()->all();
    }

    /** @return list<array{label: string, route: string, icon: string, match: string, group: string|null, tone: string, badge: int}> */
    private static function doctorItems(User $user): array
    {
        $items = [
            ['Dashboard', 'doctor.dashboard', 'home', 'doctor.dashboard', 'Overview', 'teal', 0],
            ['Notifications', 'doctor.inbox.index', 'bell', 'doctor.inbox.*', 'Overview', 'amber', $user->unreadNotifications()->count()],
            ['Appointments', 'doctor.appointments.index', 'calendar', 'doctor.appointments.*', 'Consultations', 'sky', 0],
            ['Reports', 'doctor.reports.index', 'chart', 'doctor.reports.*', 'Consultations', 'rose', 0],
            ['Support', 'doctor.support.index', 'message-square', 'doctor.support.*', 'Help', 'violet', app(\App\Services\SupportService::class)->unreadForUser($user)],
        ];
        if ($user->doctorProfile?->can_manage_availability) {
            $items[] = ['My availability', 'doctor.availability.edit', 'clock', 'doctor.availability.*', 'Consultations', 'emerald', 0];
        }

        return array_map(fn ($i) => ['label' => $i[0], 'route' => $i[1], 'icon' => $i[2], 'match' => $i[3], 'group' => $i[4], 'tone' => $i[5], 'badge' => $i[6]], $items);
    }

    /** @return list<array{label: string, route: string, icon: string, match: string, group: string|null, tone: string, badge: int}> */
    private static function patientItems(User $user): array
    {
        $items = [
            ['Dashboard', 'patient.dashboard', 'home', 'patient.dashboard', 'Overview', 'teal', 0],
            ['Notifications', 'patient.inbox.index', 'bell', 'patient.inbox.*', 'Overview', 'amber', $user->unreadNotifications()->count()],
            ['Appointments', 'patient.appointments.index', 'calendar', 'patient.appointments.*', 'Care', 'sky', 0],
            ['Support', 'patient.support.index', 'message-square', 'patient.support.*', 'Help', 'violet', app(\App\Services\SupportService::class)->unreadForUser($user)],
        ];

        return array_map(fn ($i) => ['label' => $i[0], 'route' => $i[1], 'icon' => $i[2], 'match' => $i[3], 'group' => $i[4], 'tone' => $i[5], 'badge' => $i[6]], $items);
    }

    /**
     * Items grouped under their section heading, in order.
     *
     * @return list<array{title: string|null, items: list<array<string, mixed>>}>
     */
    public static function grouped(User $user): array
    {
        $groups = [];
        foreach (self::for($user) as $item) {
            $key = $item['group'] ?? '';
            $groups[$key] ??= ['title' => $item['group'], 'items' => []];
            $groups[$key]['items'][] = $item;
        }

        return array_values($groups);
    }

    /**
     * Breadcrumbs for the current page, built from the menu: Dashboard > Section > Page. The dashboard gets none.
     * The last crumb is the page title unless it just repeats the section name.
     *
     * @return list<array{label: string, url: string|null}>
     */
    public static function breadcrumbs(User $user, ?string $title): array
    {
        $current = request()->route()?->getName();
        $homeRoute = $user->role->homeRoute();
        if (! $current || $current === $homeRoute) {
            return [];
        }

        $crumbs = [['label' => 'Dashboard', 'url' => route($homeRoute)]];

        $section = null;
        foreach (self::for($user) as $item) {
            if ($item['route'] !== $homeRoute && request()->routeIs($item['match'])) {
                $section = $item;
                $crumbs[] = ['label' => $item['label'], 'url' => route($item['route'])];
                break;
            }
        }

        $title = $title ? trim($title) : null;
        if ($title && (! $section || $title !== $section['label'])) {
            $crumbs[] = ['label' => $title, 'url' => null];
        } else {
            $crumbs[array_key_last($crumbs)]['url'] = null; // the current page is not a link
        }

        return count($crumbs) > 1 ? $crumbs : [];
    }
}
