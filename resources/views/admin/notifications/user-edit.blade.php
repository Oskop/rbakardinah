<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight">
                    🔔 Kelola Notifikasi User: {{ $user->name }}
                </h2>
                <div class="flex flex-wrap items-center gap-2 mt-1 text-xs text-gray-500">
                    <span>{{ $user->email }}</span>
                    <span>•</span>
                    <span class="px-2 py-0.5 rounded-full font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                        {{ $user->role }}
                    </span>
                    @if ($user->unit || $user->subUnit)
                        <span>•</span>
                        <span>{{ $user->unit?->name ?? '-' }} / {{ $user->subUnit?->name ?? '-' }}</span>
                    @endif
                </div>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.users.edit', $user) }}"
                    class="inline-flex items-center px-3.5 py-2 bg-white border border-gray-300 rounded-xl font-semibold text-xs text-gray-700 uppercase tracking-wider hover:bg-gray-50 transition shadow-sm">
                    👤 Edit Data User
                </a>
                <a href="{{ route('admin.notifications.index', ['tab' => 'users']) }}"
                    class="inline-flex items-center px-3.5 py-2 bg-slate-800 text-white rounded-xl font-semibold text-xs uppercase tracking-wider hover:bg-slate-700 transition shadow-sm">
                    ← Kembali ke Daftar User
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 shadow-sm">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('error'))
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800 shadow-sm">
                    {{ session('error') }}
                </div>
            @endif

            <x-user-notification-manager
                :user="$user"
                :events="$events"
                :recipients="$user->notificationRecipients"
                :enabledEventIds="$enabledEventIds"
                :preferencesAction="route('admin.notifications.users.preferences.update', $user)"
                :recipientsStoreAction="route('admin.notifications.users.recipients.store', $user)"
                recipientToggleRouteName="admin.notifications.users.recipients.toggle"
                recipientPrimaryRouteName="admin.notifications.users.recipients.primary"
                recipientDestroyRouteName="admin.notifications.users.recipients.destroy"
                :routeUserParam="$user"
                :canEdit="true"
                :globalNotificationsEnabled="\App\Models\SystemSetting::isExternalNotificationsEnabled()"
            />
        </div>
    </div>
</x-app-layout>
