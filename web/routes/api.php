<?php

use App\Http\Controllers\Api\V1\Admin\AdminDashboardController;
use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\ChatController;
use App\Http\Controllers\Api\V1\ConsultationNoteController;
use App\Http\Controllers\Api\V1\DoctorAppointmentController;
use App\Http\Controllers\Api\V1\DoctorAvailabilityController;
use App\Http\Controllers\Api\V1\DoctorOverrunController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\SocialAuthController;
use App\Http\Controllers\Api\V1\SupportController;
use App\Http\Controllers\Api\V1\ProfilePhotoController;
use App\Http\Controllers\Api\V1\VideoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| REST API v1 (mobile app and any other API client)
|--------------------------------------------------------------------------
| Authorisation is enforced here and in policies/services, not only in the UI:
|   auth:sanctum   -> valid, unexpired token
|   active         -> account is still active (deactivation is immediate)
|   password.changed -> forced password change completed
|   role:*         -> coarse role gate; resource ownership is checked per request
*/

Route::prefix('v1')->name('api.')->middleware('throttle:api')->group(function () {

    Route::get('ping', fn () => response()->json(['status' => 'ok']));
    Route::get('config', [CatalogController::class, 'config']);

    // --- unauthenticated ---------------------------------------------------
    Route::middleware('throttle:auth')->prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('reset-password', [AuthController::class, 'resetPassword']);
        // Google / Microsoft: an ID token verified on the server, or the one-time code of the browser flow (see SocialAuthController).
        Route::post('social/token', [SocialAuthController::class, 'token']);
        Route::post('social/exchange', [SocialAuthController::class, 'exchange']);
    });

    // PhonePe server-to-server callback (authenticated by the shared webhook credentials, not by a user token).
    Route::post('webhooks/phonepe', [PaymentController::class, 'webhook'])->middleware('throttle:120,1');

    // Public discovery.
    Route::get('hospitals', [CatalogController::class, 'hospitals']);
    Route::get('specialties', [CatalogController::class, 'specialties']);
    Route::get('doctors', [CatalogController::class, 'doctors']);
    Route::get('doctors/{doctor}', [CatalogController::class, 'doctor'])->whereNumber('doctor');
    Route::get('doctors/{doctor}/dates', [CatalogController::class, 'dates'])->whereNumber('doctor');
    Route::get('doctors/{doctor}/slots', [CatalogController::class, 'slots'])->whereNumber('doctor');
    Route::get('doctors/{doctor}/availability', [CatalogController::class, 'dates'])->whereNumber('doctor');

    // --- authenticated -----------------------------------------------------
    Route::middleware(['auth:sanctum', 'active'])->group(function () {

        Route::get('me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/refresh', [AuthController::class, 'refresh']);
        // Allowed even while a password change is pending.
        Route::post('auth/change-password', [AuthController::class, 'changePassword']);
        Route::post('auth/verify-email', [AuthController::class, 'verifyEmail'])->middleware('throttle:10,1');
        Route::post('auth/resend-verification', [AuthController::class, 'resendVerification'])->middleware('throttle:5,1');

        Route::middleware('password.changed')->group(function () {

            Route::patch('me', [AuthController::class, 'updateMe']);
            Route::post('me/photo', [ProfilePhotoController::class, 'store'])->middleware('throttle:20,1');
            Route::delete('me/photo', [ProfilePhotoController::class, 'destroy']);
            Route::post('devices', [AuthController::class, 'registerDevice']);
            Route::delete('devices', [AuthController::class, 'removeDevice']);

            Route::get('notifications', [NotificationController::class, 'index']);
            Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
            Route::patch('notifications/{id}/read', [NotificationController::class, 'read']);
            Route::delete('notifications', [NotificationController::class, 'clear']);
            Route::delete('notifications/{id}', [NotificationController::class, 'destroy']);

            // Video room: any participant (policy: join), shared with the web portals.
            Route::get('appointments/{appointment}/join-status', [VideoController::class, 'status']);
            Route::post('appointments/{appointment}/check-in', [VideoController::class, 'checkIn'])->middleware('throttle:30,1');
            Route::post('appointments/{appointment}/join-token', [VideoController::class, 'joinToken'])->middleware('throttle:20,1');
            Route::post('appointments/{appointment}/session-start', [VideoController::class, 'start']);
            Route::post('appointments/{appointment}/session-end', [VideoController::class, 'end']);

            // --- chat: patients and doctors (admins never read message content) ---
            Route::middleware('role:patient,doctor')->prefix('chat')->group(function () {
                Route::get('conversations', [ChatController::class, 'conversations']);
                Route::post('conversations', [ChatController::class, 'open'])->middleware('throttle:30,1');
                Route::get('unread', [ChatController::class, 'unread']);
                Route::get('conversations/{conversation}/messages', [ChatController::class, 'messages'])->whereNumber('conversation')->middleware('throttle:120,1');
                Route::post('conversations/{conversation}/messages', [ChatController::class, 'send'])->whereNumber('conversation')->middleware('throttle:40,1');
                Route::post('conversations/{conversation}/read', [ChatController::class, 'read'])->whereNumber('conversation');
                Route::put('conversations/{conversation}/mute', [ChatController::class, 'mute'])->whereNumber('conversation');
                Route::get('settings', [ChatController::class, 'settings']);
                Route::put('settings', [ChatController::class, 'updateSettings'])->middleware('role:doctor');
            });

            // --- support: patients and doctors talk to the platform's support staff, about an appointment ---
            Route::middleware('role:patient,doctor')->prefix('support')->group(function () {
                Route::get('categories', [SupportController::class, 'categories']);
                Route::get('unread', [SupportController::class, 'unread']);
                Route::get('requests', [SupportController::class, 'index']);
                Route::post('requests', [SupportController::class, 'store'])->middleware('throttle:20,1');
                Route::get('requests/{supportRequest}', [SupportController::class, 'show'])->whereNumber('supportRequest');
                Route::post('requests/{supportRequest}/messages', [SupportController::class, 'message'])->whereNumber('supportRequest')->middleware('throttle:40,1');
            });

            // --- patient ---
            Route::middleware('role:patient')->group(function () {
                Route::get('appointments', [AppointmentController::class, 'index']);
                Route::get('appointments/history', [AppointmentController::class, 'history']);
                Route::post('appointments', [AppointmentController::class, 'store'])->middleware('throttle:booking');
                Route::get('appointments/{appointment}', [AppointmentController::class, 'show']);
                Route::post('appointments/{appointment}/cancel', [AppointmentController::class, 'cancel']);

                // Payments (PhonePe). Success is only ever decided by the server asking PhonePe.
                Route::post('appointments/{appointment}/payment', [PaymentController::class, 'initiate'])->middleware('throttle:15,1');
                Route::get('payments', [PaymentController::class, 'index']);
                Route::get('payments/{payment}', [PaymentController::class, 'show'])->whereNumber('payment');
                Route::post('payments/{payment}/verify', [PaymentController::class, 'verify'])->whereNumber('payment')->middleware('throttle:60,1');

                Route::get('appointments/{appointment}/reschedule-dates', [AppointmentController::class, 'rescheduleDates']);
                Route::get('appointments/{appointment}/reschedule-slots', [AppointmentController::class, 'rescheduleSlots']);
                Route::post('appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])->middleware('throttle:booking');

                // Consultation notes the patient may read (finalised only) and export.
                Route::get('notes', [ConsultationNoteController::class, 'index']);
                Route::get('notes/{note}', [ConsultationNoteController::class, 'show'])->whereNumber('note');
                Route::get('notes/{note}/pdf', [ConsultationNoteController::class, 'pdf'])->whereNumber('note')->middleware('throttle:20,1');
            });

            // --- admin (read-only mobile view; the full console is the web) ---
            Route::middleware('role:admin')->prefix('admin')->group(function () {
                Route::get('dashboard', [AdminDashboardController::class, 'dashboard']);
                Route::get('appointments', [AdminDashboardController::class, 'appointments'])->middleware('permission:manage_appointments');
            });

            // --- doctor ---
            Route::middleware('role:doctor')->prefix('doctor')->group(function () {
                Route::get('dashboard', [DoctorAppointmentController::class, 'dashboard']);
                Route::get('appointments', [DoctorAppointmentController::class, 'index']);
                Route::get('appointments/{appointment}', [DoctorAppointmentController::class, 'show'])->whereNumber('appointment');
                Route::patch('appointments/{appointment}/status', [DoctorAppointmentController::class, 'updateStatus'])->whereNumber('appointment');
                Route::post('appointments/{appointment}/cancel', [DoctorAppointmentController::class, 'cancel'])->whereNumber('appointment');

                // Overdue consultation: who is next, continue / complete / move the next patient (never automatic).
                Route::get('appointments/{appointment}/overrun', [DoctorOverrunController::class, 'show'])->whereNumber('appointment');
                Route::post('appointments/{appointment}/overrun/continue', [DoctorOverrunController::class, 'continue'])->whereNumber('appointment');
                Route::get('appointments/{appointment}/overrun/dates', [DoctorOverrunController::class, 'dates'])->whereNumber('appointment');
                Route::get('appointments/{appointment}/overrun/slots', [DoctorOverrunController::class, 'slots'])->whereNumber('appointment');
                Route::post('appointments/{appointment}/overrun/reschedule-next', [DoctorOverrunController::class, 'rescheduleNext'])->whereNumber('appointment')->middleware('throttle:20,1');

                // Consultation notes: written during/after the video call, listed in Reports.
                Route::get('appointments/{appointment}/notes', [ConsultationNoteController::class, 'forAppointment'])->whereNumber('appointment');
                Route::post('appointments/{appointment}/notes', [ConsultationNoteController::class, 'store'])->whereNumber('appointment')->middleware('throttle:30,1');
                Route::get('notes', [ConsultationNoteController::class, 'index']);
                Route::get('notes/{note}', [ConsultationNoteController::class, 'show'])->whereNumber('note');
                Route::patch('notes/{note}', [ConsultationNoteController::class, 'update'])->whereNumber('note')->middleware('throttle:30,1');
                Route::get('notes/{note}/pdf', [ConsultationNoteController::class, 'pdf'])->whereNumber('note')->middleware('throttle:20,1');

                Route::get('availability', [DoctorAvailabilityController::class, 'show']);
                Route::put('availability', [DoctorAvailabilityController::class, 'update']);
                Route::post('unavailable-dates', [DoctorAvailabilityController::class, 'storeTimeOff']);
                Route::delete('unavailable-dates/{id}', [DoctorAvailabilityController::class, 'destroyTimeOff'])->whereNumber('id');
            });
        });
    });
});
