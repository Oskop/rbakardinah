<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Models\UserNotificationRecipient;
use App\Services\Notifications\UserNotificationSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationPreferenceController extends Controller
{
    public function updatePreferences(Request $request, UserNotificationSettingsService $settingsService): RedirectResponse
    {
        $this->ensureSelfServiceAllowed();

        $request->validate([
            'notifications_enabled' => 'nullable|boolean',
            'event_ids' => 'nullable|array',
            'event_ids.*' => 'integer|exists:notification_events,id',
        ]);

        $user = $request->user();
        $settingsService->updatePreferencesForUser(
            $user,
            $request->boolean('notifications_enabled'),
            $request->input('event_ids', []),
            $user->id
        );

        return redirect()
            ->route('profile.edit')
            ->with('status', 'notifications-updated');
    }

    public function storeRecipient(Request $request, UserNotificationSettingsService $settingsService): RedirectResponse
    {
        $this->ensureSelfServiceAllowed();

        $request->validate([
            'channel' => 'nullable|in:whatsapp',
            'label' => 'nullable|string|max:100',
            'recipient' => 'required|string|max:100',
            'is_primary' => 'nullable|boolean',
        ]);

        $user = $request->user();
        $settingsService->addRecipient($user, [
            'channel' => $request->input('channel', 'whatsapp'),
            'label' => $request->label,
            'recipient' => $request->recipient,
            'is_primary' => $request->boolean('is_primary'),
        ], $user->id);

        return redirect()
            ->route('profile.edit')
            ->with('status', 'recipient-added');
    }

    public function toggleRecipient(
        Request $request,
        UserNotificationRecipient $recipient,
        UserNotificationSettingsService $settingsService
    ): RedirectResponse {
        $this->ensureSelfServiceAllowed();
        $settingsService->toggleRecipient($request->user(), $recipient, $request->user()->id);

        return redirect()
            ->route('profile.edit')
            ->with('status', 'recipient-updated');
    }

    public function setPrimaryRecipient(
        Request $request,
        UserNotificationRecipient $recipient,
        UserNotificationSettingsService $settingsService
    ): RedirectResponse {
        $this->ensureSelfServiceAllowed();
        $settingsService->setPrimaryRecipient($request->user(), $recipient, $request->user()->id);

        return redirect()
            ->route('profile.edit')
            ->with('status', 'recipient-updated');
    }

    public function destroyRecipient(
        Request $request,
        UserNotificationRecipient $recipient,
        UserNotificationSettingsService $settingsService
    ): RedirectResponse {
        $this->ensureSelfServiceAllowed();
        $settingsService->deleteRecipient($request->user(), $recipient);

        return redirect()
            ->route('profile.edit')
            ->with('status', 'recipient-deleted');
    }

    protected function ensureSelfServiceAllowed(): void
    {
        if (!SystemSetting::isUserNotificationSelfServiceAllowed()) {
            abort(403, 'Pengaturan notifikasi saat ini hanya dapat diubah oleh Administrator.');
        }
    }
}
