@props([
    'user',
    'events',
    'recipients',
    'enabledEventIds' => [],
    'preferencesAction',
    'recipientsStoreAction',
    'recipientToggleRouteName',
    'recipientPrimaryRouteName',
    'recipientDestroyRouteName',
    'routeUserParam' => null,
    'canEdit' => true,
    'globalNotificationsEnabled' => true,
])

@php
    $recipientRouteParams = static function ($recipient) use ($routeUserParam) {
        return $routeUserParam ? [$routeUserParam, $recipient] : [$recipient];
    };
    $groupedEvents = collect($events)->groupBy('module');
    $selectedEvents = array_map('intval', old('event_ids', $enabledEventIds ?? []));
    $masterEnabled = (bool) old('notifications_enabled', $user->notifications_enabled ?? false);
@endphp

<div class="space-y-6">
    @if (!$globalNotificationsEnabled)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <span class="font-semibold">Informasi Sistem:</span>
            Sakelar global notifikasi eksternal saat ini dalam kondisi <strong>Nonaktif</strong> oleh Administrator.
            Anda tetap dapat mengatur preferensi dan nomor tujuan Anda; pesan hanya akan dikirim setelah Administrator mengaktifkan layanan gateway.
        </div>
    @endif

    @if (!$canEdit)
        <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
            <span class="font-semibold">Mode Baca Saja:</span>
            Pengelolaan mandiri notifikasi oleh pengguna saat ini dibatasi oleh Administrator. Hubungi Administrator apabila ingin mengubah nomor tujuan atau langganan event.
        </div>
    @endif

    {{-- Bagian 1: Daftar Tujuan Penerima (Multi-Recipient per User) --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-4 border-b border-gray-100">
            <div>
                <h3 class="text-base font-bold text-gray-900">Tujuan Penerima Notifikasi</h3>
                <p class="text-xs text-gray-500 mt-0.5">
                    Anda dapat mendaftarkan lebih dari 1 nomor WhatsApp aktif untuk menerima salinan notifikasi secara bersamaan.
                </p>
            </div>
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                {{ $recipients->where('is_active', true)->count() }} aktif / {{ $recipients->count() }} terdaftar
            </span>
        </div>

        @if ($recipients->isEmpty())
            <div class="mt-4 rounded-lg border border-dashed border-gray-300 bg-gray-50 px-4 py-6 text-center text-sm text-gray-500">
                Belum ada tujuan penerima WhatsApp yang terdaftar untuk akun ini.
            </div>
        @else
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-3 py-2 text-left font-semibold">Channel</th>
                            <th class="px-3 py-2 text-left font-semibold">Label</th>
                            <th class="px-3 py-2 text-left font-semibold">Target</th>
                            <th class="px-3 py-2 text-left font-semibold">Status</th>
                            @if ($canEdit)
                                <th class="px-3 py-2 text-right font-semibold">Aksi</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white">
                        @foreach ($recipients as $recipient)
                            <tr>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        {{ strtoupper($recipient->channel) }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="font-medium text-gray-900">
                                        {{ $recipient->label ?: 'Tanpa Label' }}
                                    </div>
                                    @if ($recipient->is_primary)
                                        <span class="inline-flex items-center mt-0.5 px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                            Utama
                                        </span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 font-mono text-xs text-gray-800 whitespace-nowrap">
                                    {{ $recipient->recipient }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    @if ($recipient->is_active)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                                            Aktif
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">
                                            Nonaktif
                                        </span>
                                    @endif
                                </td>
                                @if ($canEdit)
                                    <td class="px-3 py-2.5 whitespace-nowrap text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            @if (!$recipient->is_primary)
                                                <form method="POST" action="{{ route($recipientPrimaryRouteName, $recipientRouteParams($recipient)) }}">
                                                    @csrf
                                                    <button type="submit"
                                                        class="px-2.5 py-1 text-xs font-medium rounded-lg border border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100 transition">
                                                        Jadikan Utama
                                                    </button>
                                                </form>
                                            @endif

                                            <form method="POST" action="{{ route($recipientToggleRouteName, $recipientRouteParams($recipient)) }}">
                                                @csrf
                                                <button type="submit"
                                                    class="px-2.5 py-1 text-xs font-medium rounded-lg border {{ $recipient->is_active ? 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' : 'border-emerald-300 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }} transition">
                                                    {{ $recipient->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                </button>
                                            </form>

                                            <form method="POST" action="{{ route($recipientDestroyRouteName, $recipientRouteParams($recipient)) }}"
                                                onsubmit="return confirm('Hapus tujuan notifikasi {{ $recipient->recipient }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="px-2.5 py-1 text-xs font-medium rounded-lg border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 transition">
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($canEdit)
            <form method="POST" action="{{ $recipientsStoreAction }}" class="mt-5 pt-4 border-t border-gray-100">
                @csrf
                <h4 class="text-sm font-semibold text-gray-800 mb-3">Tambah Tujuan Notifikasi Baru</h4>
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-start">
                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Channel</label>
                        <select name="channel"
                            class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="whatsapp" selected>WhatsApp</option>
                        </select>
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Label (Opsional)</label>
                        <input type="text" name="label" value="{{ old('label') }}"
                            placeholder="Contoh: HP Dinas"
                            class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </div>
                    <div class="sm:col-span-4">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Nomor WA / ID Grup</label>
                        <input type="text" name="recipient" value="{{ old('recipient') }}" required
                            placeholder="081234567890 atau 6281234567890"
                            class="w-full rounded-lg border-gray-300 text-sm font-mono shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <p class="text-[11px] text-gray-500 mt-1">Otomatis dinormalisasi ke format <code>628...</code> (atau biarkan JID berakhiran <code>@g.us</code>).</p>
                        @error('recipient')
                            <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="sm:col-span-2 pt-0 sm:pt-6">
                        <button type="submit"
                            class="w-full inline-flex justify-center items-center px-3 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold uppercase tracking-wider rounded-lg shadow-sm transition">
                            + Tambah
                        </button>
                    </div>
                </div>
                <div class="mt-2">
                    <label class="inline-flex items-center gap-2 text-xs text-gray-700 cursor-pointer">
                        <input type="checkbox" name="is_primary" value="1" {{ old('is_primary') ? 'checked' : '' }}
                            class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Tetapkan sebagai tujuan utama</span>
                    </label>
                </div>
            </form>
        @endif
    </div>

    {{-- Bagian 2: Sakelar Master & Langganan Event Notifikasi --}}
    <form method="POST" action="{{ $preferencesAction }}" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm space-y-5">
        @csrf
        @method('PUT')

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-gray-100">
            <div>
                <h3 class="text-base font-bold text-gray-900">Aktivasi &amp; Langganan Event</h3>
                <p class="text-xs text-gray-500 mt-0.5">
                    Secara bawaan notifikasi bersifat <strong>nonaktif (opt-in)</strong>. Aktifkan sakelar utama dan centang event yang ingin diterima.
                </p>
            </div>
            <label class="inline-flex items-center gap-3 px-3.5 py-2 rounded-xl border {{ $masterEnabled ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-gray-200 bg-gray-50 text-gray-700' }} {{ $canEdit ? 'cursor-pointer' : 'opacity-75' }}">
                @if ($canEdit)
                    <input type="hidden" name="notifications_enabled" value="0">
                @endif
                <input type="checkbox" name="notifications_enabled" value="1"
                    {{ $masterEnabled ? 'checked' : '' }}
                    {{ $canEdit ? '' : 'disabled' }}
                    class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500 h-4 w-4">
                <span class="text-sm font-semibold">Aktifkan Notifikasi Akun Ini</span>
            </label>
        </div>

        @forelse ($groupedEvents as $module => $moduleEvents)
            <div class="space-y-2.5">
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded text-xs font-bold uppercase tracking-wider bg-slate-100 text-slate-700">
                        Modul: {{ strtoupper($module) }}
                    </span>
                </div>
                <div class="grid grid-cols-1 gap-2.5">
                    @foreach ($moduleEvents as $event)
                        @php
                            $isSubscribed = in_array((int) $event->id, $selectedEvents, true);
                        @endphp
                        <label class="flex items-start gap-3 p-3.5 rounded-xl border {{ $isSubscribed ? 'border-indigo-200 bg-indigo-50/40' : 'border-gray-200 bg-white' }} {{ $canEdit ? 'hover:border-indigo-300 cursor-pointer' : 'opacity-80' }} transition">
                            <input type="checkbox" name="event_ids[]" value="{{ $event->id }}"
                                {{ $isSubscribed ? 'checked' : '' }}
                                {{ $canEdit ? '' : 'disabled' }}
                                class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 h-4 w-4">
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-gray-900">{{ $event->name }}</span>
                                    <code class="text-[11px] px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ $event->key }}</code>
                                    @if (!$event->is_active)
                                        <span class="text-[11px] px-2 py-0.5 rounded-full font-medium bg-amber-100 text-amber-800">
                                            Event Nonaktif di Sistem
                                        </span>
                                    @endif
                                </div>
                                @if ($event->description)
                                    <p class="text-xs text-gray-600 mt-1">{{ $event->description }}</p>
                                @endif
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>
        @empty
            <div class="rounded-lg border border-dashed border-gray-300 bg-gray-50 px-4 py-5 text-sm text-gray-500 text-center">
                Belum ada event notifikasi yang tersedia untuk role Anda ({{ $user->role }}).
            </div>
        @endforelse

        @error('event_ids.*')
            <p class="text-xs text-rose-600">{{ $message }}</p>
        @enderror

        @if ($canEdit)
            <div class="pt-2 flex items-center justify-end">
                <button type="submit"
                    class="inline-flex items-center px-5 py-2.5 bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold uppercase tracking-widest rounded-xl shadow-sm transition">
                    Simpan Preferensi Notifikasi
                </button>
            </div>
        @endif
    </form>
</div>
