<?php

use App\Http\Controllers\Web\Account\CheckInController;
use App\Http\Controllers\Web\Account\SupportController as UserSupportController;
use App\Http\Controllers\Web\Admin;
use App\Http\Controllers\Web\Patient;
use App\Http\Controllers\Web\Doctor;
use App\Http\Controllers\Web\Auth\InvitationController;
use App\Http\Controllers\Web\Account\ProfileController;
use App\Http\Controllers\Web\Account\SecurityController;
use App\Http\Controllers\Web\Auth\LoginController;
use App\Http\Controllers\Web\Auth\MfaChallengeController;
use App\Http\Controllers\Web\Auth\PasswordController;
use App\Http\Controllers\Web\Auth\SocialLoginController;
use App\Http\Controllers\Web\DoctorController;
use App\Http\Controllers\Web\PageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web: public landing site and the admin console
|--------------------------------------------------------------------------
| Public: landing page, doctor search and profiles (read-only; booking happens in the mobile app).
| Patients and doctors have no web sign-in: they use the mobile app. Admins sign in at /admin/login.
| Every authenticated route runs through:
|   auth            -> signed in
|   active          -> account still active (deactivation is immediate)
|   password.changed-> forced password change completed
|   role:*          -> coarse role gate; each admin section adds its own permission.
*/

Route::get('/', [PageController::class, 'landing'])->name('home');
// Public app download page (APK now, Play Store later: configured by the super admin, see AppRelease).
Route::get('download', [\App\Http\Controllers\Web\DownloadController::class, 'show'])->name('download');
Route::get('download/apk', [\App\Http\Controllers\Web\DownloadController::class, 'apk'])->middleware('throttle:30,1')->name('download.apk');
// Public booking without an account (email code, then PhonePe web checkout). Every page about a booking after it is made
// is reached through a signed link.
Route::get('book', [\App\Http\Controllers\Web\BookingController::class, 'hospitals'])->name('booking.hospitals');
Route::middleware('throttle:booking-pages')->group(function () {
    Route::get('book/details', [\App\Http\Controllers\Web\BookingController::class, 'details'])->name('booking.details');
    Route::post('book/details', [\App\Http\Controllers\Web\BookingController::class, 'request'])->name('booking.request');
    Route::get('book/verify', [\App\Http\Controllers\Web\BookingController::class, 'verify'])->name('booking.verify');
    Route::post('book/verify', [\App\Http\Controllers\Web\BookingController::class, 'confirm'])->middleware('throttle:booking-code')->name('booking.confirm');
    Route::post('book/resend', [\App\Http\Controllers\Web\BookingController::class, 'resend'])->middleware('throttle:booking-resend')->name('booking.resend');
});
Route::middleware(['signed', 'throttle:booking-pages'])->prefix('booking/{appointment}')->group(function () {
    Route::get('/', [\App\Http\Controllers\Web\BookingController::class, 'status'])->name('booking.status');
    Route::post('pay', [\App\Http\Controllers\Web\BookingController::class, 'pay'])->name('booking.pay');
    Route::get('return', [\App\Http\Controllers\Web\BookingController::class, 'paymentReturn'])->name('booking.return');
});
// Profile photos when the host has no `public/storage` link (shared hosting: no shell to run `php artisan storage:link`). With the
// link in place the web server answers /storage/... itself and this never runs. Only profile photos, only image names.
Route::get('storage/{path}', function (string $path) {
    abort_unless(preg_match('#^(doctors|patients|admins)/[A-Za-z0-9._-]+\.(jpe?g|png|webp)\z#i', $path) === 1, 404);
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    abort_unless($disk->exists($path), 404);

    return $disk->response($path, null, ['Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
})->where('path', '.*')->middleware('throttle:240,1')->name('media')
    // A picture is public and cacheable: no session, no cookies (a shared cache must never store a Set-Cookie).
    ->withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ]);

Route::get('terms', [PageController::class, 'terms'])->name('terms');
Route::get('privacy', [PageController::class, 'privacy'])->name('privacy');
Route::get('delete-account', [PageController::class, 'deleteAccount'])->name('delete-account');

// Public doctor discovery (no private data; slots come from the public /api/v1 availability endpoints).
Route::get('doctors', [DoctorController::class, 'index'])->name('doctors.index');
Route::get('doctors/{doctor}', [DoctorController::class, 'show'])->whereNumber('doctor')->name('doctors.show');

// --- Guests -----------------------------------------------------------------
// Staff sign in at /admin/login. There is no patient or doctor sign-in on the web (the app is for them);
// /login only exists so old links and the auth middleware land on the admin sign-in.
Route::get('login', fn () => redirect()->route('admin.login'))->name('login');

Route::middleware('guest')->group(function () {
    // Three separate sign-ins, one per role: each signs in only accounts of its own role (LoginController).
    foreach (['admin', 'doctor', 'patient'] as $portal) {
        Route::get("{$portal}/login", [LoginController::class, 'show'])->defaults('portal', $portal)->name("{$portal}.login");
        Route::post("{$portal}/login", [LoginController::class, 'store'])->defaults('portal', $portal)->middleware('throttle:auth')->name("{$portal}.login.store");
    }
    // "Continue with Google / Microsoft" for existing staff accounts (never creates an account).
    Route::get('auth/{provider}/redirect', [SocialLoginController::class, 'redirect'])->whereIn('provider', ['google', 'microsoft'])->middleware('throttle:auth')->name('auth.social.redirect');
    Route::get('auth/{provider}/callback', [SocialLoginController::class, 'callback'])->whereIn('provider', ['google', 'microsoft'])->middleware('throttle:auth')->name('auth.social.callback');
    Route::get('admin/login/verify', [MfaChallengeController::class, 'show'])->name('admin.login.mfa');
    Route::post('admin/login/verify', [MfaChallengeController::class, 'verify'])->middleware('throttle:auth')->name('admin.login.mfa.verify');

    Route::get('forgot-password', [PasswordController::class, 'forgot'])->name('password.request');
    Route::post('forgot-password', [PasswordController::class, 'sendLink'])->middleware('throttle:auth')->name('password.email');
    Route::get('reset-password/{token}', [PasswordController::class, 'resetForm'])->name('password.reset');
    Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:auth')->name('password.update');
});

// Where a reset or an activation ends for people who use the app: "now open the app".
Route::get('done/{what}', [PageController::class, 'done'])->whereIn('what', ['activated', 'reset'])->name('done');

// Account activation (doctors and patients added by an admin): tamper-proof, expiring, single-use emailed link.
Route::middleware(['signed', 'throttle:auth'])->group(function () {
    Route::get('invitation/{user}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation/{user}', [InvitationController::class, 'accept'])->name('invitation.accept');
});

// --- Authenticated (admin console) --------------------------------------------
Route::middleware(['auth', 'active'])->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    // Allowed while a password change is pending.
    Route::get('password/change', [PasswordController::class, 'forceForm'])->name('password.force');
    Route::post('password/change', [PasswordController::class, 'update'])->name('password.change');

    // My profile (name, email, photo): every role.
    Route::middleware('password.changed')->prefix('account')->group(function () {
        Route::get('profile', [ProfileController::class, 'show'])->name('account.profile');
        Route::post('profile/photo', [ProfileController::class, 'updatePhoto'])->middleware('throttle:20,1')->name('account.profile.photo');
        Route::delete('profile/photo', [ProfileController::class, 'destroyPhoto'])->name('account.profile.photo.destroy');
    });

    // Two-step verification set-up. Open to staff even when it is mandatory and not yet on (that is where they go to turn it on).
    Route::middleware(['password.changed', 'role:admin,doctor'])->prefix('account')->group(function () {
        Route::get('security', [SecurityController::class, 'show'])->name('account.security');
        Route::post('security/begin', [SecurityController::class, 'begin'])->middleware('throttle:auth')->name('account.security.begin');
        Route::post('security/confirm', [SecurityController::class, 'confirm'])->middleware('throttle:auth')->name('account.security.confirm');
        Route::post('security/recovery', [SecurityController::class, 'recovery'])->middleware('throttle:auth')->name('account.security.recovery');
        Route::delete('security', [SecurityController::class, 'disable'])->middleware('throttle:auth')->name('account.security.disable');
    });

    // --- Doctor portal (web): the doctor's own schedule, notes and availability. Video calls stay in the app. ---
    Route::middleware(['password.changed', 'role:doctor'])->prefix('doctor')->name('doctor.')->group(function () {
        Route::get('/', [Doctor\AppointmentController::class, 'dashboard'])->name('dashboard');
        Route::get('appointments', [Doctor\AppointmentController::class, 'index'])->name('appointments.index');
        Route::get('appointments/{appointment}', [Doctor\AppointmentController::class, 'show'])->whereNumber('appointment')->name('appointments.show');
        Route::post('appointments/{appointment}/outcome', [Doctor\AppointmentController::class, 'outcome'])->whereNumber('appointment')->name('appointments.outcome');
        Route::post('appointments/{appointment}/cancel', [Doctor\AppointmentController::class, 'cancel'])->whereNumber('appointment')->name('appointments.cancel');
        Route::post('appointments/{appointment}/continue', [Doctor\AppointmentController::class, 'continue'])->whereNumber('appointment')->name('appointments.continue');

        Route::get('appointments/{appointment}/notes', [Doctor\NoteController::class, 'edit'])->whereNumber('appointment')->name('notes.edit');
        Route::post('appointments/{appointment}/notes', [Doctor\NoteController::class, 'store'])->whereNumber('appointment')->middleware('throttle:30,1')->name('notes.store');
        Route::patch('notes/{note}', [Doctor\NoteController::class, 'update'])->whereNumber('note')->middleware('throttle:30,1')->name('notes.update');
        Route::get('reports', [Doctor\NoteController::class, 'index'])->name('reports.index');
        Route::get('reports/{note}', [Doctor\NoteController::class, 'show'])->whereNumber('note')->name('reports.show');
        Route::get('reports/{note}/pdf', [Doctor\NoteController::class, 'pdf'])->whereNumber('note')->middleware('throttle:20,1')->name('reports.pdf');

        Route::get('availability', [Doctor\AvailabilityController::class, 'edit'])->name('availability.edit');
        Route::put('availability', [Doctor\AvailabilityController::class, 'update'])->name('availability.update');
        Route::post('time-off', [Doctor\AvailabilityController::class, 'storeTimeOff'])->name('availability.time-off.store');
        Route::delete('time-off/{id}', [Doctor\AvailabilityController::class, 'destroyTimeOff'])->whereNumber('id')->name('availability.time-off.destroy');

        Route::get('inbox', [Admin\InboxController::class, 'index'])->name('inbox.index');
        Route::get('inbox/{id}/open', [Admin\InboxController::class, 'open'])->name('inbox.open');
        Route::post('inbox/read-all', [Admin\InboxController::class, 'readAll'])->name('inbox.read-all');
        Route::delete('inbox', [Admin\InboxController::class, 'clear'])->name('inbox.clear');
        Route::delete('inbox/{id}', [Admin\InboxController::class, 'destroy'])->name('inbox.destroy');

        Route::post('appointments/{appointment}/check-in', [CheckInController::class, 'store'])->whereNumber('appointment')->middleware('throttle:30,1')->name('appointments.check-in');

        // Customer support: ask the platform's support team about an appointment (time change, reschedule, cancellation...).
        Route::get('support', [UserSupportController::class, 'index'])->name('support.index');
        Route::get('support/new', [UserSupportController::class, 'create'])->name('support.create');
        Route::post('support', [UserSupportController::class, 'store'])->middleware('throttle:20,1')->name('support.store');
        Route::get('support/{id}', [UserSupportController::class, 'show'])->whereNumber('id')->name('support.show');
        Route::post('support/{id}/messages', [UserSupportController::class, 'message'])->whereNumber('id')->middleware('throttle:40,1')->name('support.message');
    });

    // --- Patient portal (web): appointments, check-in, support and notifications. Patients can also use the app. ---
    Route::middleware(['password.changed', 'role:patient'])->prefix('patient')->name('patient.')->group(function () {
        Route::get('/', [Patient\AppointmentController::class, 'dashboard'])->name('dashboard');
        Route::get('appointments', [Patient\AppointmentController::class, 'index'])->name('appointments.index');
        Route::get('appointments/{appointment}', [Patient\AppointmentController::class, 'show'])->whereNumber('appointment')->name('appointments.show');
        Route::post('appointments/{appointment}/cancel', [Patient\AppointmentController::class, 'cancel'])->whereNumber('appointment')->name('appointments.cancel');
        Route::get('appointments/{appointment}/reschedule', [Patient\AppointmentController::class, 'rescheduleForm'])->whereNumber('appointment')->name('appointments.reschedule');
        Route::post('appointments/{appointment}/reschedule', [Patient\AppointmentController::class, 'reschedule'])->whereNumber('appointment')->middleware('throttle:booking')->name('appointments.reschedule.store');
        Route::post('appointments/{appointment}/check-in', [CheckInController::class, 'store'])->whereNumber('appointment')->middleware('throttle:30,1')->name('appointments.check-in');

        Route::get('support', [UserSupportController::class, 'index'])->name('support.index');
        Route::get('support/new', [UserSupportController::class, 'create'])->name('support.create');
        Route::post('support', [UserSupportController::class, 'store'])->middleware('throttle:20,1')->name('support.store');
        Route::get('support/{id}', [UserSupportController::class, 'show'])->whereNumber('id')->name('support.show');
        Route::post('support/{id}/messages', [UserSupportController::class, 'message'])->whereNumber('id')->middleware('throttle:40,1')->name('support.message');

        Route::get('inbox', [Admin\InboxController::class, 'index'])->name('inbox.index');
        Route::get('inbox/{id}/open', [Admin\InboxController::class, 'open'])->name('inbox.open');
        Route::post('inbox/read-all', [Admin\InboxController::class, 'readAll'])->name('inbox.read-all');
        Route::delete('inbox', [Admin\InboxController::class, 'clear'])->name('inbox.clear');
        Route::delete('inbox/{id}', [Admin\InboxController::class, 'destroy'])->name('inbox.destroy');
    });

    Route::middleware(['password.changed', 'mfa.enrolled', 'role:admin', 'hospital.scope'])->group(function () {

        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('/', Admin\DashboardController::class)->name('dashboard');

            // The admin's own notifications: Read all / Clear all / remove one (no permission: it is their own inbox).
            Route::get('inbox', [Admin\InboxController::class, 'index'])->name('inbox.index');
            Route::get('inbox/{id}/open', [Admin\InboxController::class, 'open'])->name('inbox.open');
            Route::post('inbox/read-all', [Admin\InboxController::class, 'readAll'])->name('inbox.read-all');
            Route::delete('inbox', [Admin\InboxController::class, 'clear'])->name('inbox.clear');
            Route::delete('inbox/{id}', [Admin\InboxController::class, 'destroy'])->name('inbox.destroy');

            // Each module has view / create / update / delete permissions (see Permission::CATALOG). The backend
            // enforces them here; hiding a menu item is only a convenience.
            Route::middleware('permission:doctors.create')->group(function () {
                Route::get('doctors/create', [Admin\DoctorController::class, 'create'])->name('doctors.create');
                Route::post('doctors', [Admin\DoctorController::class, 'store'])->name('doctors.store');
            });
            Route::middleware('permission:doctors.view')->group(function () {
                Route::get('doctors', [Admin\DoctorController::class, 'index'])->name('doctors.index');
                Route::get('doctors/{doctor}', [Admin\DoctorController::class, 'show'])->whereNumber('doctor')->name('doctors.show');
                Route::get('doctors/{doctor}/availability', [Admin\DoctorAvailabilityController::class, 'edit'])->name('doctors.availability');
            });
            Route::middleware('permission:doctors.update')->group(function () {
                Route::get('doctors/{doctor}/edit', [Admin\DoctorController::class, 'edit'])->name('doctors.edit');
                Route::match(['put', 'patch'], 'doctors/{doctor}', [Admin\DoctorController::class, 'update'])->name('doctors.update');
                Route::post('doctors/{doctor}/activate', [Admin\DoctorController::class, 'activate'])->name('doctors.activate');
                Route::post('doctors/{doctor}/deactivate', [Admin\DoctorController::class, 'deactivate'])->name('doctors.deactivate');
                Route::post('doctors/{doctor}/invite', [Admin\DoctorController::class, 'invite'])->name('doctors.invite');
                Route::put('doctors/{doctor}/availability', [Admin\DoctorAvailabilityController::class, 'update'])->name('doctors.availability.update');
                Route::post('doctors/{doctor}/time-off', [Admin\DoctorAvailabilityController::class, 'storeTimeOff'])->name('doctors.time-off.store');
                Route::delete('doctors/{doctor}/time-off/{id}', [Admin\DoctorAvailabilityController::class, 'destroyTimeOff'])->whereNumber('id')->name('doctors.time-off.destroy');
            });

            // Specialties are shared by all hospitals: only the platform administrator edits them.
            Route::middleware(['super', 'permission:specialties.create'])->group(function () {
                Route::get('specialties/create', [Admin\SpecialtyController::class, 'create'])->name('specialties.create');
                Route::post('specialties', [Admin\SpecialtyController::class, 'store'])->name('specialties.store');
            });
            Route::get('specialties', [Admin\SpecialtyController::class, 'index'])->middleware('permission:specialties.view')->name('specialties.index');
            Route::middleware(['super', 'permission:specialties.update'])->group(function () {
                Route::get('specialties/{specialty}/edit', [Admin\SpecialtyController::class, 'edit'])->name('specialties.edit');
                Route::match(['put', 'patch'], 'specialties/{specialty}', [Admin\SpecialtyController::class, 'update'])->name('specialties.update');
            });
            Route::delete('specialties/{specialty}', [Admin\SpecialtyController::class, 'destroy'])->middleware(['super', 'permission:specialties.delete'])->name('specialties.destroy');

            Route::middleware('permission:patients.create')->group(function () {
                Route::get('patients/create', [Admin\PatientController::class, 'create'])->name('patients.create');
                Route::post('patients', [Admin\PatientController::class, 'store'])->name('patients.store');
            });
            Route::middleware('permission:patients.view')->group(function () {
                Route::get('patients', [Admin\PatientController::class, 'index'])->name('patients.index');
                Route::get('patients/{patient}', [Admin\PatientController::class, 'show'])->whereNumber('patient')->name('patients.show');
            });
            Route::middleware('permission:patients.update')->group(function () {
                Route::get('patients/{patient}/edit', [Admin\PatientController::class, 'edit'])->name('patients.edit');
                Route::match(['put', 'patch'], 'patients/{patient}', [Admin\PatientController::class, 'update'])->name('patients.update');
                Route::post('patients/{patient}/activate', [Admin\PatientController::class, 'activate'])->name('patients.activate');
                Route::post('patients/{patient}/deactivate', [Admin\PatientController::class, 'deactivate'])->name('patients.deactivate');
                Route::post('patients/{patient}/invite', [Admin\PatientController::class, 'invite'])->name('patients.invite');
            });

            Route::middleware('permission:appointments.view')->group(function () {
                Route::get('appointments', [Admin\AppointmentController::class, 'index'])->name('appointments.index');
                Route::get('appointments/{appointment}', [Admin\AppointmentController::class, 'show'])->name('appointments.show');
            });
            Route::middleware('permission:appointments.update')->group(function () {
                Route::post('appointments/{appointment}/cancel', [Admin\AppointmentController::class, 'cancel'])->name('appointments.cancel');
                Route::post('appointments/{appointment}/status', [Admin\AppointmentController::class, 'status'])->name('appointments.status');
            });
            // Moving an appointment to another time (customer-support request): super admins only.
            Route::middleware(['super', 'permission:appointments.update'])->group(function () {
                Route::get('appointments/{appointment}/time', [Admin\AppointmentTimeController::class, 'edit'])->name('appointments.time.edit');
                Route::post('appointments/{appointment}/time', [Admin\AppointmentTimeController::class, 'update'])->middleware('throttle:30,1')->name('appointments.time.update');
            });

            // Support requests from patients and doctors. Hospital admins see their hospital's; super admins see all.
            Route::middleware('permission:appointments.view')->group(function () {
                Route::get('support', [Admin\SupportController::class, 'index'])->name('support.index');
                Route::get('support/{supportRequest}', [Admin\SupportController::class, 'show'])->whereNumber('supportRequest')->name('support.show');
            });
            Route::middleware('permission:appointments.update')->group(function () {
                Route::post('support/{supportRequest}/reply', [Admin\SupportController::class, 'reply'])->whereNumber('supportRequest')->middleware('throttle:60,1')->name('support.reply');
                Route::post('support/{supportRequest}/status', [Admin\SupportController::class, 'status'])->whereNumber('supportRequest')->name('support.status');
                Route::post('support/{supportRequest}/assign', [Admin\SupportController::class, 'assign'])->whereNumber('supportRequest')->name('support.assign');
            });

            Route::get('payments', [Admin\PaymentController::class, 'index'])->middleware('permission:payments.view')->name('payments.index');
            Route::middleware('permission:payments.update')->group(function () {
                Route::post('payments/{payment}/refund', [Admin\PaymentController::class, 'refund'])->middleware('throttle:20,1')->name('payments.refund');
                Route::post('payments/{payment}/refresh', [Admin\PaymentController::class, 'refresh'])->middleware('throttle:30,1')->name('payments.refresh');
                Route::post('appointments/{appointment}/mark-paid', [Admin\AppointmentController::class, 'markPaid'])->name('appointments.mark-paid');
                Route::post('appointments/{appointment}/mark-refunded', [Admin\AppointmentController::class, 'markRefunded'])->name('appointments.mark-refunded');
            });

            Route::middleware(['super', 'permission:notifications.view'])->group(function () {
                Route::get('notifications', [Admin\NotificationAdminController::class, 'index'])->name('notifications.index');
                Route::get('notifications/templates/{template}', [Admin\NotificationAdminController::class, 'edit'])->name('notifications.edit');
            });
            Route::put('notifications/templates/{template}', [Admin\NotificationAdminController::class, 'update'])->middleware(['super', 'permission:notifications.update'])->name('notifications.update');

            Route::get('reports', [Admin\ReportController::class, 'index'])->middleware('permission:reports.view')->name('reports.index');

            Route::middleware('permission:admins.create')->group(function () {
                Route::get('admins/create', [Admin\AdminUserController::class, 'create'])->name('admins.create');
                Route::post('admins', [Admin\AdminUserController::class, 'store'])->name('admins.store');
            });
            Route::get('admins', [Admin\AdminUserController::class, 'index'])->middleware('permission:admins.view')->name('admins.index');
            Route::middleware('permission:admins.update')->group(function () {
                Route::get('admins/{admin}/edit', [Admin\AdminUserController::class, 'edit'])->name('admins.edit');
                Route::match(['put', 'patch'], 'admins/{admin}', [Admin\AdminUserController::class, 'update'])->name('admins.update');
                Route::post('admins/{admin}/toggle', [Admin\AdminUserController::class, 'toggle'])->name('admins.toggle');
            });

            // Platform settings are global (payment hold time, booking rules...): super admin only.
            Route::middleware(['super', 'permission:settings.view'])->group(function () {
                Route::get('settings', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
                Route::put('settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
            });

            // Platform administration (super admin only): hospitals, subscription plans and configurable roles.
            Route::middleware('super')->group(function () {
                Route::resource('hospitals', Admin\HospitalController::class)->except(['show', 'destroy']);
                Route::post('hospitals/{hospital}/toggle', [Admin\HospitalController::class, 'toggle'])->name('hospitals.toggle');
                Route::resource('plans', Admin\PlanController::class)->except(['show', 'destroy'])->parameters(['plans' => 'plan']);
                Route::resource('roles', Admin\RoleController::class)->except('show')->parameters(['roles' => 'role']);
            });

            // Subscription billing: the platform issues invoices and records payments; a hospital admin only reads their own.
            Route::middleware('super')->group(function () {
                Route::get('invoices', [Admin\InvoiceController::class, 'index'])->name('invoices.index');
                Route::post('invoices', [Admin\InvoiceController::class, 'store'])->name('invoices.store');
                Route::post('invoices/{invoice}/paid', [Admin\InvoiceController::class, 'paid'])->whereNumber('invoice')->name('invoices.paid');
                Route::post('invoices/{invoice}/void', [Admin\InvoiceController::class, 'void'])->whereNumber('invoice')->name('invoices.void');
            });
            Route::middleware('permission:hospital.view')->group(function () {
                Route::get('billing', [Admin\BillingController::class, 'index'])->name('billing.index');
                Route::get('billing/{invoice}', [Admin\BillingController::class, 'show'])->whereNumber('invoice')->name('billing.show');
            });

            Route::middleware('super')->group(function () {
                Route::get('app-release', [Admin\AppReleaseController::class, 'edit'])->name('app-release.edit');
                Route::put('app-release', [Admin\AppReleaseController::class, 'update'])->name('app-release.update');
            });

            // Developer control panel: technical status, integration checks and logs (super admin only).
            Route::middleware('super')->prefix('developer')->name('developer.')->group(function () {
                Route::get('/', [Admin\DeveloperController::class, 'index'])->name('index');
                Route::get('logs/{tab}', [Admin\DeveloperController::class, 'logs'])->name('logs');
                Route::post('test/{integration}', [Admin\DeveloperController::class, 'test'])->middleware('throttle:10,1')->name('test');
            });

            // A hospital admin's own hospital.
            Route::get('hospital', [Admin\HospitalProfileController::class, 'edit'])->middleware('permission:hospital.view')->name('hospital.edit');
            Route::put('hospital', [Admin\HospitalProfileController::class, 'update'])->middleware('permission:hospital.update')->name('hospital.update');

            Route::get('audit', [Admin\AuditLogController::class, 'index'])->middleware('permission:audit.view')->name('audit.index');
        });
    });
});
