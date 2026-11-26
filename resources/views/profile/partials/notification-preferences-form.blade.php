<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ __('Preferensi Notifikasi Eksternal (WhatsApp)') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            {{ __('Kelola nomor WhatsApp tujuan dan jenis notifikasi RKBMD yang ingin Anda terima secara mandiri.') }}
        </p>
    </header>

    @if (session('status') === 'notifications-updated')
        <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            Preferensi aktivasi dan langganan event notifikasi Anda berhasil disimpan.
        </div>
    @elseif (session('status') === 'recipient-added')
        <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            Tujuan penerima notifikasi baru berhasil ditambahkan.
        </div>
    @elseif (session('status') === 'recipient-updated')
        <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            Status tujuan penerima notifikasi berhasil diperbarui.
        </div>
    @elseif (session('status') === 'recipient-deleted')
        <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            Tujuan penerima notifikasi berhasil dihapus.
        </div>
    @endif

    <div class="mt-6">
        <x-user-notification-manager
            :user="$user"
            :events="$notificationEvents"
            :recipients="$userRecipients"
            :enabledEventIds="$enabledEventIds"
            :preferencesAction="route('profile.notifications.preferences.update')"
            :recipientsStoreAction="route('profile.notifications.recipients.store')"
            recipientToggleRouteName="profile.notifications.recipients.toggle"
            recipientPrimaryRouteName="profile.notifications.recipients.primary"
            recipientDestroyRouteName="profile.notifications.recipients.destroy"
            :canEdit="$allowNotificationSelfService"
            :globalNotificationsEnabled="$globalNotificationsEnabled"
        />
    </div>
</section>
