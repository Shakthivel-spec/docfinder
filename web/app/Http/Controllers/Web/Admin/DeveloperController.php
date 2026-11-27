<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Models\PaymentEvent;
use App\Models\SystemError;
use App\Services\Fcm\FcmClient;
use App\Services\Payments\PhonePeClient;
use App\Services\SettingsService;
use App\Services\SystemHealth;
use App\Services\Video\VideoService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

/**
 * Developer control panel (platform super admin only: routes sit behind the `super` middleware). Technical status,
 * integration checks and logs live HERE and nowhere else: patients, doctors and hospital admins never see any of it.
 * Credentials are masked everywhere; the "test" buttons make one real, harmless call and report only pass/fail.
 */
class DeveloperController extends Controller
{
    public const TABS = ['errors' => 'Server errors', 'payments' => 'Payment transactions', 'webhooks' => 'Webhook logs', 'notifications' => 'Notification delivery', 'jobs' => 'Failed jobs'];

    public function index(SystemHealth $health, \App\Services\MonitoringService $monitoring): View
    {
        $report = $health->report();

        return view('admin.developer.index', [
            'report' => $report,
            'overall' => $health->overall($report),
            'problems' => $monitoring->problems(),
            'errorsHourly' => $monitoring->hourly('errors'),
            'paymentsHourly' => $monitoring->hourly('payments'),
            'errors24h' => Schema::hasTable('system_errors') ? SystemError::where('created_at', '>=', now()->subDay())->count() : 0,
            'failedPayments24h' => Schema::hasTable('payment_events') ? PaymentEvent::where('ok', false)->where('created_at', '>=', now()->subDay())->count() : 0,
        ]);
    }

    public function logs(Request $request, string $tab, SettingsService $settings): View
    {
        abort_unless(isset(self::TABS[$tab]), 404);
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'string', 'max:24'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $tz = $settings->timezone();
        $range = fn (Builder $q, string $column = 'created_at') => $q
            ->when($request->query('from'), fn ($b, $v) => $b->where($column, '>=', CarbonImmutable::createFromFormat('Y-m-d', $v, $tz)->startOfDay()->utc()))
            ->when($request->query('to'), fn ($b, $v) => $b->where($column, '<=', CarbonImmutable::createFromFormat('Y-m-d', $v, $tz)->endOfDay()->utc()));
        $like = fn (string $v) => '%'.addcslashes($v, '%_\\').'%';
        $q = trim((string) $request->query('q'));

        $rows = match ($tab) {
            'errors' => $range(SystemError::query()
                ->when($request->query('status'), fn ($b, $v) => $b->where('channel', $v))
                ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('reference', $q)->orWhere('message', 'like', $like($q))->orWhere('path', 'like', $like($q))->orWhere('exception_class', 'like', $like($q)))))
                ->latest('id')->paginate(25),
            'payments' => $range(PaymentEvent::query()->with('payment:id,merchant_order_id,appointment_id')
                ->whereNotIn('type', ['webhook'])
                ->when($request->query('status') === 'failed', fn ($b) => $b->where('ok', false))
                ->when($request->query('status') === 'ok', fn ($b) => $b->where('ok', true))
                ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('summary', 'like', $like($q))->orWhereHas('payment', fn ($p) => $p->where('merchant_order_id', 'like', $like($q))))))
                ->latest('id')->paginate(25),
            'webhooks' => $range(PaymentEvent::query()->where('type', 'webhook')->when($q !== '', fn ($b) => $b->where('summary', 'like', $like($q))))->latest('id')->paginate(25),
            'notifications' => $range(NotificationLog::query()->with('user:id,name')
                ->when($request->query('status'), fn ($b, $v) => $b->where('status', $v))
                ->when($q !== '', fn ($b) => $b->where('notification', 'like', $like($q))))
                ->latest('id')->paginate(25),
            'jobs' => Schema::hasTable('failed_jobs')
                ? DB::table('failed_jobs')->when($q !== '', fn ($b) => $b->where('queue', 'like', $like($q)))->orderByDesc('id')->paginate(25)
                : new \Illuminate\Pagination\LengthAwarePaginator([], 0, 25),
        };

        return view('admin.developer.logs', [
            'tab' => $tab, 'tabs' => self::TABS, 'rows' => $rows->withQueryString(),
            'filters' => $request->only('q', 'status', 'from', 'to'), 'timezone' => $tz,
        ]);
    }

    /** One real, harmless call per integration. Never prints a credential or a raw exception. */
    public function test(Request $request, string $integration, PhonePeClient $phonePe, FcmClient $fcm, VideoService $video): RedirectResponse
    {
        try {
            $message = match ($integration) {
                'mail' => $this->sendTestMail($request->user()),
                'phonepe' => $phonePe->checkCredentials(),
                'fcm' => $fcm->checkCredentials(),
                'agora' => $video->checkCredentials(),
                default => abort(404),
            };
        } catch (Throwable $e) {
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $e;
            }

            return back()->with('error', ucfirst($integration).' check failed: '.\App\Support\ErrorReporter::scrub($e->getMessage()));
        }

        return back()->with('success', $message);
    }

    /**
     * Sends one real e-mail to the signed-in super admin through the configured mail server, so "mails do not arrive" can be told
     * apart: a failure here is the mail server (credentials, port, blocked), a success means the server accepted it, and if it is
     * still missing from the inbox the next place to look is the Spam / Junk folder.
     */
    private function sendTestMail(\App\Models\User $to): string
    {
        abort_if(blank($to->email), 422, 'Your account has no email address.');
        $mailer = config('mail.default');
        if (in_array($mailer, ['log', 'array'], true)) {
            return "MAIL_MAILER is '{$mailer}': e-mails are only written to the log and are never delivered. Set MAIL_MAILER=smtp in the server .env.";
        }

        \Illuminate\Support\Facades\Mail::raw("This is a test e-mail from ".config('app.name')." sent at ".now()->toDateTimeString()." UTC.

If you can read this, the mail server accepts our messages. Reminders, sign-up and password e-mails use the same server.", function ($m) use ($to) {
            $m->to($to->email)->subject('Test e-mail from '.config('app.name'));
        });

        return 'Test e-mail accepted by '.config('mail.mailers.'.$mailer.'.host', $mailer).' for '.$to->email.' (from '.config('mail.from.address').'). Check the inbox, and the Spam / Junk folder if it is not there.';
    }
}
