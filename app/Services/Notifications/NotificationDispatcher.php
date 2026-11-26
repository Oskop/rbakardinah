<?php

namespace App\Services\Notifications;

use App\Jobs\SendExternalNotificationJob;
use App\Models\NotificationEvent;
use App\Models\NotificationLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserNotificationRecipient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationDispatcher
{
    public function __construct(
        protected readonly NotificationEventRegistry $registry,
    ) {}

    /**
     * Memicu pemrosesan notifikasi eksternal untuk suatu event bisnis secara aman (tidak pernah throw).
     *
     * @return Collection<int, NotificationLog>
     */
    public function dispatch(string $eventKey, Model $subject, array $context = []): Collection
    {
        try {
            if (!SystemSetting::isExternalNotificationsEnabled()) {
                return collect();
            }

            $event = NotificationEvent::where('key', $eventKey)->where('is_active', true)->first();
            if (!$event) {
                return collect();
            }

            $handler = $this->registry->getHandler($eventKey);
            if (!$handler) {
                Log::warning("Notification handler not registered for event key [{$eventKey}].");
                return collect();
            }

            $channel = $event->default_channel ?: 'whatsapp';
            $channelConfig = SystemSetting::getNotificationChannelConfig($channel);
            if (!($channelConfig['enabled'] ?? false)) {
                return collect();
            }

            $candidateUsers = $handler->resolveCandidateUsers($subject, $context);
            if ($candidateUsers->isEmpty()) {
                return collect();
            }

            // Eager-load preferensi dan tujuan aktif milik seluruh kandidat untuk menghindari query N+1
            $users = User::whereIn('id', $candidateUsers->pluck('id'))
                ->where('is_active', true)
                ->where('notifications_enabled', true)
                ->with([
                    'notificationPreferences' => fn($q) => $q->where('notification_event_id', $event->id)
                        ->where('channel', $channel)
                        ->where('is_enabled', true),
                    'activeNotificationRecipients' => fn($q) => $q->where('channel', $channel),
                ])
                ->get();

            if ($users->isEmpty()) {
                return collect();
            }

            $variables = $handler->buildVariables($subject, $context);
            $renderedMessage = $event->renderMessage($variables);
            $triggeredBy = $context['actor_id'] ?? ($context['actor']?->id ?? null);
            $dispatchMode = SystemSetting::getNotificationDispatchMode();

            $createdLogs = collect();
            $dispatchedTargets = [];

            foreach ($users as $user) {
                if (!$event->allowsRole($user->role) || !$user->hasNotificationEventEnabled($event->id, $channel)) {
                    continue;
                }

                foreach ($user->activeNotificationRecipients as $recipient) {
                    $normalizedTarget = UserNotificationRecipient::normalizeRecipient($channel, $recipient->recipient);
                    $dedupeKey = $channel . '|' . $normalizedTarget;

                    if ($normalizedTarget === '' || isset($dispatchedTargets[$dedupeKey])) {
                        continue;
                    }

                    $dispatchedTargets[$dedupeKey] = true;

                    $log = NotificationLog::create([
                        'notification_event_id' => $event->id,
                        'event_key' => $event->key,
                        'user_id' => $user->id,
                        'recipient_id' => $recipient->id,
                        'channel' => $channel,
                        'recipient_target' => $normalizedTarget,
                        'subject_type' => $subject->getMorphClass(),
                        'subject_id' => $subject->getKey(),
                        'message' => $renderedMessage,
                        'status' => 'pending',
                        'attempts' => 0,
                        'triggered_by' => $triggeredBy,
                    ]);

                    $this->queueOrRunJob($log->id, $dispatchMode);
                    $createdLogs->push($log);
                }
            }

            return $createdLogs;
        } catch (Throwable $e) {
            Log::error("NotificationDispatcher error on event [{$eventKey}]: " . $e->getMessage());

            return collect();
        }
    }

    /**
     * Eksekusi pengiriman untuk satu baris NotificationLog melalui channel driver yang sesuai.
     */
    public function deliverLog(int $logId, array $options = []): ?NotificationLog
    {
        $log = NotificationLog::find($logId);
        if (!$log) {
            return null;
        }

        $driver = $this->registry->getChannel($log->channel);
        if (!$driver) {
            $log->update([
                'status' => 'failed',
                'attempts' => $log->attempts + 1,
                'error_message' => "Driver channel [{$log->channel}] belum terdaftar.",
            ]);

            return $log;
        }

        $response = $driver->send($log->recipient_target, $log->message, $options);

        $status = $response->isSkipped
            ? 'skipped'
            : ($response->success ? 'sent' : 'failed');

        $log->update([
            'status' => $status,
            'payload' => $response->payload,
            'http_status' => $response->httpStatus,
            'response_body' => $response->responseBody,
            'error_message' => $response->errorMessage,
            'attempts' => $log->attempts + 1,
            'sent_at' => $response->success ? now() : $log->sent_at,
        ]);

        return $log;
    }

    /**
     * Kirim ulang satu entri log notifikasi yang gagal/tertunda secara langsung.
     */
    public function retryLog(NotificationLog $log): NotificationLog
    {
        return $this->deliverLog($log->id, ['force' => true]) ?? $log;
    }

    /**
     * Mengirim pesan uji coba manual dari Admin UI (bypass global toggle, tetap hormati dry-run bila aktif).
     */
    public function sendTestMessage(
        string $recipient,
        string $message,
        ?int $triggeredBy = null,
        string $channel = 'whatsapp'
    ): NotificationLog {
        $normalizedTarget = UserNotificationRecipient::normalizeRecipient($channel, $recipient);

        $log = NotificationLog::create([
            'notification_event_id' => null,
            'event_key' => 'system.test',
            'user_id' => $triggeredBy,
            'recipient_id' => null,
            'channel' => $channel,
            'recipient_target' => $normalizedTarget !== '' ? $normalizedTarget : $recipient,
            'message' => $message,
            'status' => 'pending',
            'attempts' => 0,
            'triggered_by' => $triggeredBy,
        ]);

        return $this->deliverLog($log->id, ['force' => true]) ?? $log;
    }

    protected function queueOrRunJob(int $logId, string $dispatchMode): void
    {
        match ($dispatchMode) {
            'queue' => SendExternalNotificationJob::dispatch($logId),
            'sync' => SendExternalNotificationJob::dispatchSync($logId),
            default => SendExternalNotificationJob::dispatchAfterResponse($logId),
        };
    }
}
