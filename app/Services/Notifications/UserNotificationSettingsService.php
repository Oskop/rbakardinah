<?php

namespace App\Services\Notifications;

use App\Models\NotificationEvent;
use App\Models\User;
use App\Models\UserNotificationPreference;
use App\Models\UserNotificationRecipient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserNotificationSettingsService
{
    /**
     * Ambil seluruh event aktif yang relevan untuk role user tertentu.
     *
     * @return Collection<int, NotificationEvent>
     */
    public function getManageableEventsForUser(User $user): Collection
    {
        return NotificationEvent::orderBy('module')
            ->orderBy('id')
            ->get()
            ->filter(fn(NotificationEvent $event) => $event->allowsRole($user->role))
            ->values();
    }

    /**
     * Perbarui sakelar master user dan daftar langganan event user.
     *
     * @param  array<int, int|string>  $enabledEventIds
     */
    public function updatePreferencesForUser(
        User $user,
        bool $notificationsEnabled,
        array $enabledEventIds,
        ?int $actorId = null,
        string $channel = 'whatsapp'
    ): void {
        $manageableEvents = $this->getManageableEventsForUser($user);
        $enabledLookup = array_flip(array_map('intval', $enabledEventIds));

        DB::transaction(function () use ($user, $notificationsEnabled, $manageableEvents, $enabledLookup, $actorId, $channel) {
            $user->update([
                'notifications_enabled' => $notificationsEnabled,
            ]);

            foreach ($manageableEvents as $event) {
                UserNotificationPreference::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'notification_event_id' => $event->id,
                        'channel' => $channel,
                    ],
                    [
                        'is_enabled' => isset($enabledLookup[$event->id]),
                        'updated_by' => $actorId,
                    ]
                );
            }
        });
    }

    /**
     * Menambahkan tujuan penerima baru untuk user (mendukung > 1 tujuan per user).
     *
     * @throws ValidationException
     */
    public function addRecipient(User $user, array $data, ?int $actorId = null): UserNotificationRecipient
    {
        $channel = strtolower(trim((string) ($data['channel'] ?? 'whatsapp')));
        $normalizedRecipient = UserNotificationRecipient::normalizeRecipient($channel, (string) ($data['recipient'] ?? ''));

        if ($normalizedRecipient === '') {
            throw ValidationException::withMessages([
                'recipient' => 'Nomor atau target tujuan notifikasi tidak valid.',
            ]);
        }

        if ($channel === 'whatsapp' && !str_contains($normalizedRecipient, '@')) {
            if (strlen($normalizedRecipient) < 9 || strlen($normalizedRecipient) > 16) {
                throw ValidationException::withMessages([
                    'recipient' => 'Nomor WhatsApp harus terdiri dari 9 hingga 16 digit (contoh: 081234567890 atau 6281234567890).',
                ]);
            }
        }

        $exists = UserNotificationRecipient::where('user_id', $user->id)
            ->where('channel', $channel)
            ->where('recipient', $normalizedRecipient)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'recipient' => "Tujuan [{$normalizedRecipient}] sudah terdaftar pada akun ini.",
            ]);
        }

        return DB::transaction(function () use ($user, $channel, $normalizedRecipient, $data, $actorId) {
            $isFirstForUser = !$user->notificationRecipients()->where('channel', $channel)->exists();
            $isPrimary = $isFirstForUser || (bool) ($data['is_primary'] ?? false);

            if ($isPrimary) {
                UserNotificationRecipient::where('user_id', $user->id)
                    ->where('channel', $channel)
                    ->update(['is_primary' => false]);
            }

            return UserNotificationRecipient::create([
                'user_id' => $user->id,
                'channel' => $channel,
                'label' => isset($data['label']) && trim((string) $data['label']) !== '' ? trim((string) $data['label']) : null,
                'recipient' => $normalizedRecipient,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'is_primary' => $isPrimary,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);
        });
    }

    public function toggleRecipient(User $user, UserNotificationRecipient $recipient, ?int $actorId = null): UserNotificationRecipient
    {
        $this->assertOwnership($user, $recipient);

        $recipient->update([
            'is_active' => !$recipient->is_active,
            'updated_by' => $actorId,
        ]);

        return $recipient;
    }

    public function setPrimaryRecipient(User $user, UserNotificationRecipient $recipient, ?int $actorId = null): UserNotificationRecipient
    {
        $this->assertOwnership($user, $recipient);

        DB::transaction(function () use ($user, $recipient, $actorId) {
            UserNotificationRecipient::where('user_id', $user->id)
                ->where('channel', $recipient->channel)
                ->update(['is_primary' => false]);

            $recipient->update([
                'is_primary' => true,
                'is_active' => true,
                'updated_by' => $actorId,
            ]);
        });

        return $recipient->fresh();
    }

    public function deleteRecipient(User $user, UserNotificationRecipient $recipient): void
    {
        $this->assertOwnership($user, $recipient);
        $wasPrimary = $recipient->is_primary;
        $channel = $recipient->channel;

        $recipient->delete();

        if ($wasPrimary) {
            $next = $user->notificationRecipients()->where('channel', $channel)->first();
            if ($next) {
                $next->update(['is_primary' => true]);
            }
        }
    }

    protected function assertOwnership(User $user, UserNotificationRecipient $recipient): void
    {
        if ($recipient->user_id !== $user->id) {
            abort(404);
        }
    }
}
