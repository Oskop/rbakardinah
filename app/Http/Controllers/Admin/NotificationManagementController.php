<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\NotificationEvent;
use App\Models\NotificationLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserNotificationRecipient;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Notifications\UserNotificationSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationManagementController extends Controller
{
    public function index(Request $request): View
    {
        $events = NotificationEvent::orderBy('module')->orderBy('id')->get();

        // Daftar user untuk matriks manajemen notifikasi
        $userQuery = User::with(['unit', 'subUnit'])
            ->withCount([
                'notificationRecipients as active_recipients_count' => fn($q) => $q->where('is_active', true),
                'notificationRecipients as total_recipients_count',
                'notificationPreferences as active_events_count' => fn($q) => $q->where('is_enabled', true),
            ])
            ->orderBy('name');

        if ($request->filled('user_search')) {
            $kw = trim((string) $request->user_search);
            $userQuery->where(function ($q) use ($kw) {
                $q->where('name', 'like', "%{$kw}%")
                    ->orWhere('email', 'like', "%{$kw}%");
            });
        }

        if ($request->filled('user_role')) {
            $userQuery->where('role', $request->user_role);
        }

        $users = $userQuery->paginate(15, ['*'], 'users_page')->withQueryString();

        // Riwayat & filter log pengiriman
        $logQuery = NotificationLog::with(['user', 'event', 'triggeredBy'])->latest();

        if ($request->filled('log_status')) {
            $logQuery->where('status', $request->log_status);
        }
        if ($request->filled('log_event')) {
            $logQuery->where('event_key', $request->log_event);
        }
        if ($request->filled('log_search')) {
            $kw = trim((string) $request->log_search);
            $logQuery->where(function ($q) use ($kw) {
                $q->where('recipient_target', 'like', "%{$kw}%")
                    ->orWhere('message', 'like', "%{$kw}%")
                    ->orWhere('error_message', 'like', "%{$kw}%");
            });
        }

        $logs = $logQuery->paginate(20, ['*'], 'logs_page')->withQueryString();

        $metrics = [
            'total_logs' => NotificationLog::count(),
            'total_sent' => NotificationLog::where('status', 'sent')->count(),
            'total_failed' => NotificationLog::where('status', 'failed')->count(),
            'total_skipped' => NotificationLog::where('status', 'skipped')->count(),
            'active_users' => User::where('is_active', true)->where('notifications_enabled', true)->count(),
        ];

        $gatewaySettings = [
            'external_notifications_enabled' => SystemSetting::isExternalNotificationsEnabled(),
            'external_notifications_dry_run' => SystemSetting::isNotificationDryRun(),
            'notification_dispatch_mode' => SystemSetting::getNotificationDispatchMode(),
            'notification_allow_user_self_service' => SystemSetting::isUserNotificationSelfServiceAllowed(),
            'whatsapp' => SystemSetting::getNotificationChannelConfig('whatsapp'),
            'masked_api_key' => SystemSetting::getMaskedWhatsappApiKey(),
        ];

        $activeTab = $request->input('tab', 'gateway');

        return view('admin.notifications.index', compact(
            'events',
            'users',
            'logs',
            'metrics',
            'gatewaySettings',
            'activeTab'
        ));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $request->validate([
            'external_notifications_enabled' => 'nullable|boolean',
            'external_notifications_dry_run' => 'nullable|boolean',
            'notification_dispatch_mode' => 'required|in:after_response,queue,sync',
            'notification_allow_user_self_service' => 'nullable|boolean',
            'wa_gateway_enabled' => 'nullable|boolean',
            'wa_gateway_base_url' => 'required|url|max:255',
            'wa_gateway_send_path' => 'required|string|max:255',
            'wa_gateway_timeout' => 'required|integer|min:1|max:30',
            'wa_gateway_api_key' => 'nullable|string|max:255',
            'clear_wa_api_key' => 'nullable|boolean',
        ]);

        $adminId = auth()->id();

        SystemSetting::set('external_notifications_enabled', $request->boolean('external_notifications_enabled'), $adminId);
        SystemSetting::set('external_notifications_dry_run', $request->boolean('external_notifications_dry_run'), $adminId);
        SystemSetting::set('notification_dispatch_mode', $request->notification_dispatch_mode, $adminId);
        SystemSetting::set('notification_allow_user_self_service', $request->boolean('notification_allow_user_self_service'), $adminId);
        SystemSetting::set('wa_gateway_enabled', $request->boolean('wa_gateway_enabled'), $adminId);
        SystemSetting::set('wa_gateway_base_url', rtrim($request->wa_gateway_base_url, '/'), $adminId);
        SystemSetting::set('wa_gateway_send_path', '/' . ltrim($request->wa_gateway_send_path, '/'), $adminId);
        SystemSetting::set('wa_gateway_timeout', (int) $request->wa_gateway_timeout, $adminId);

        if ($request->boolean('clear_wa_api_key')) {
            SystemSetting::setWhatsappApiKey(null, $adminId);
        } elseif ($request->filled('wa_gateway_api_key')) {
            SystemSetting::setWhatsappApiKey($request->wa_gateway_api_key, $adminId);
        }

        $this->recordActivity(
            $request,
            'updated',
            SystemSetting::class,
            null,
            'Memperbarui pengaturan gateway & kebijakan notifikasi eksternal.',
            null,
            [
                'external_notifications_enabled' => $request->boolean('external_notifications_enabled'),
                'external_notifications_dry_run' => $request->boolean('external_notifications_dry_run'),
                'notification_dispatch_mode' => $request->notification_dispatch_mode,
                'notification_allow_user_self_service' => $request->boolean('notification_allow_user_self_service'),
                'wa_gateway_enabled' => $request->boolean('wa_gateway_enabled'),
                'wa_gateway_base_url' => rtrim($request->wa_gateway_base_url, '/'),
                'api_key_updated' => $request->filled('wa_gateway_api_key') || $request->boolean('clear_wa_api_key'),
            ]
        );

        return redirect()
            ->route('admin.notifications.index', ['tab' => 'gateway'])
            ->with('success', 'Pengaturan gateway dan kebijakan notifikasi eksternal berhasil diperbarui.');
    }

    public function sendTest(Request $request, NotificationDispatcher $dispatcher): RedirectResponse
    {
        $request->validate([
            'test_recipient' => 'required|string|max:100',
            'test_message' => 'required|string|max:1000',
        ]);

        $log = $dispatcher->sendTestMessage(
            $request->test_recipient,
            $request->test_message,
            auth()->id()
        );

        if ($log->status === 'sent') {
            return redirect()
                ->route('admin.notifications.index', ['tab' => 'gateway'])
                ->with('success', "Uji kirim ke [{$log->recipient_target}] berhasil (HTTP {$log->http_status}).");
        }

        return redirect()
            ->route('admin.notifications.index', ['tab' => 'gateway'])
            ->with('error', "Uji kirim ke [{$log->recipient_target}] berstatus [{$log->status}]: " . ($log->error_message ?? 'Periksa log pengiriman.'));
    }

    public function toggleEvent(Request $request, NotificationEvent $event): RedirectResponse
    {
        $old = $event->is_active;
        $event->update(['is_active' => !$old]);

        $this->recordActivity(
            $request,
            'updated',
            NotificationEvent::class,
            $event->id,
            "Mengubah status aktif event notifikasi [{$event->key}] menjadi " . ($event->is_active ? 'Aktif' : 'Nonaktif') . '.',
            ['is_active' => $old],
            ['is_active' => $event->is_active]
        );

        return redirect()
            ->route('admin.notifications.index', ['tab' => 'events'])
            ->with('success', "Status event [{$event->name}] berhasil diperbarui.");
    }

    public function updateEventTemplate(Request $request, NotificationEvent $event): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
            'message_template' => 'required|string|max:3000',
            'is_active' => 'nullable|boolean',
        ]);

        $old = $event->only(['name', 'description', 'message_template', 'is_active']);

        $event->update([
            'name' => $request->name,
            'description' => $request->description,
            'message_template' => $request->message_template,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $event->is_active,
        ]);

        $this->recordActivity(
            $request,
            'updated',
            NotificationEvent::class,
            $event->id,
            "Memperbarui template pesan event notifikasi [{$event->key}].",
            $old,
            $event->only(['name', 'description', 'message_template', 'is_active'])
        );

        return redirect()
            ->route('admin.notifications.index', ['tab' => 'events'])
            ->with('success', "Template pesan event [{$event->name}] berhasil disimpan.");
    }

    public function editUser(User $user, UserNotificationSettingsService $settingsService): View
    {
        $user->load(['unit', 'subUnit', 'notificationRecipients', 'notificationPreferences']);
        $events = $settingsService->getManageableEventsForUser($user);
        $enabledEventIds = $user->notificationPreferences
            ->where('is_enabled', true)
            ->pluck('notification_event_id')
            ->all();

        return view('admin.notifications.user-edit', compact('user', 'events', 'enabledEventIds'));
    }

    public function updateUserPreferences(
        Request $request,
        User $user,
        UserNotificationSettingsService $settingsService
    ): RedirectResponse {
        $request->validate([
            'notifications_enabled' => 'nullable|boolean',
            'event_ids' => 'nullable|array',
            'event_ids.*' => 'integer|exists:notification_events,id',
        ]);

        $notificationsEnabled = $request->boolean('notifications_enabled');
        $eventIds = $request->input('event_ids', []);

        $settingsService->updatePreferencesForUser($user, $notificationsEnabled, $eventIds, auth()->id());

        $this->recordActivity(
            $request,
            'updated',
            User::class,
            $user->id,
            "Memperbarui preferensi notifikasi eksternal untuk user [{$user->name}].",
            null,
            [
                'notifications_enabled' => $notificationsEnabled,
                'enabled_event_ids' => array_map('intval', $eventIds),
            ]
        );

        return redirect()
            ->route('admin.notifications.users.edit', $user)
            ->with('success', "Preferensi notifikasi untuk [{$user->name}] berhasil disimpan.");
    }

    public function storeUserRecipient(
        Request $request,
        User $user,
        UserNotificationSettingsService $settingsService
    ): RedirectResponse {
        $request->validate([
            'channel' => 'nullable|in:whatsapp',
            'label' => 'nullable|string|max:100',
            'recipient' => 'required|string|max:100',
            'is_primary' => 'nullable|boolean',
        ]);

        $recipient = $settingsService->addRecipient($user, [
            'channel' => $request->input('channel', 'whatsapp'),
            'label' => $request->label,
            'recipient' => $request->recipient,
            'is_primary' => $request->boolean('is_primary'),
        ], auth()->id());

        $this->recordActivity(
            $request,
            'created',
            UserNotificationRecipient::class,
            $recipient->id,
            "Menambahkan tujuan notifikasi [{$recipient->recipient}] untuk user [{$user->name}].",
            null,
            $recipient->only(['channel', 'label', 'recipient', 'is_primary'])
        );

        return redirect()
            ->route('admin.notifications.users.edit', $user)
            ->with('success', "Tujuan notifikasi [{$recipient->recipient}] berhasil ditambahkan.");
    }

    public function toggleUserRecipient(
        User $user,
        UserNotificationRecipient $recipient,
        UserNotificationSettingsService $settingsService
    ): RedirectResponse {
        $updated = $settingsService->toggleRecipient($user, $recipient, auth()->id());

        return redirect()
            ->route('admin.notifications.users.edit', $user)
            ->with('success', "Status tujuan [{$updated->recipient}] diubah menjadi " . ($updated->is_active ? 'Aktif' : 'Nonaktif') . '.');
    }

    public function setPrimaryUserRecipient(
        User $user,
        UserNotificationRecipient $recipient,
        UserNotificationSettingsService $settingsService
    ): RedirectResponse {
        $updated = $settingsService->setPrimaryRecipient($user, $recipient, auth()->id());

        return redirect()
            ->route('admin.notifications.users.edit', $user)
            ->with('success', "Tujuan [{$updated->recipient}] ditetapkan sebagai tujuan utama.");
    }

    public function destroyUserRecipient(
        Request $request,
        User $user,
        UserNotificationRecipient $recipient,
        UserNotificationSettingsService $settingsService
    ): RedirectResponse {
        $target = $recipient->recipient;
        $recipientId = $recipient->id;
        $settingsService->deleteRecipient($user, $recipient);

        $this->recordActivity(
            $request,
            'deleted',
            UserNotificationRecipient::class,
            $recipientId,
            "Menghapus tujuan notifikasi [{$target}] milik user [{$user->name}]."
        );

        return redirect()
            ->route('admin.notifications.users.edit', $user)
            ->with('success', "Tujuan [{$target}] berhasil dihapus.");
    }

    public function showLog(NotificationLog $notificationLog): JsonResponse
    {
        $notificationLog->load(['user', 'event', 'triggeredBy']);

        return response()->json([
            'id' => $notificationLog->id,
            'event_key' => $notificationLog->event_key,
            'event_name' => $notificationLog->event?->name ?? $notificationLog->event_key,
            'user_name' => $notificationLog->user?->name ?? '-',
            'triggered_by_name' => $notificationLog->triggeredBy?->name ?? '-',
            'channel' => strtoupper($notificationLog->channel),
            'recipient_target' => $notificationLog->recipient_target,
            'status' => $notificationLog->status,
            'http_status' => $notificationLog->http_status,
            'attempts' => $notificationLog->attempts,
            'message' => $notificationLog->message,
            'payload' => $notificationLog->payload,
            'response_body' => $notificationLog->response_body,
            'error_message' => $notificationLog->error_message,
            'sent_at' => $notificationLog->sent_at?->format('d/m/Y H:i:s') . ($notificationLog->sent_at ? ' WIB' : ''),
            'created_at' => $notificationLog->created_at?->format('d/m/Y H:i:s') . ' WIB',
        ]);
    }

    public function retryLog(NotificationLog $notificationLog, NotificationDispatcher $dispatcher): RedirectResponse
    {
        $updated = $dispatcher->retryLog($notificationLog);

        if ($updated->status === 'sent') {
            return redirect()
                ->route('admin.notifications.index', ['tab' => 'logs'])
                ->with('success', "Pengiriman ulang ke [{$updated->recipient_target}] berhasil.");
        }

        return redirect()
            ->route('admin.notifications.index', ['tab' => 'logs'])
            ->with('error', "Pengiriman ulang ke [{$updated->recipient_target}] gagal: " . ($updated->error_message ?? 'Lihat detail log.'));
    }

    protected function recordActivity(
        Request $request,
        string $action,
        string $modelType,
        ?int $modelId,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        ActivityLog::create([
            'user_id' => auth()->id(),
            'user_name' => auth()->user()?->name ?? 'System',
            'user_role' => auth()->user()?->role ?? 'Administrator',
            'action' => $action,
            'model_type' => $modelType,
            'model_id' => $modelId,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
