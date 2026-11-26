<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\SystemSetting;
use App\Services\Notifications\UserNotificationSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request, UserNotificationSettingsService $notificationSettingsService): View
    {
        $user = $request->user()->load(['notificationRecipients', 'notificationPreferences']);

        return view('profile.edit', [
            'user' => $user,
            'notificationEvents' => $notificationSettingsService->getManageableEventsForUser($user),
            'userRecipients' => $user->notificationRecipients,
            'enabledEventIds' => $user->notificationPreferences
                ->where('is_enabled', true)
                ->pluck('notification_event_id')
                ->all(),
            'allowNotificationSelfService' => SystemSetting::isUserNotificationSelfServiceAllowed(),
            'globalNotificationsEnabled' => SystemSetting::isExternalNotificationsEnabled(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }
}
