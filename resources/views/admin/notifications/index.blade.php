<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight">
                    🔔 Manajemen Notifikasi Eksternal &amp; WhatsApp Gateway
                </h2>
                <p class="text-xs text-gray-500 mt-1">
                    Kelola koneksi TemanErat WhatsApp Gateway, template event modular, preferensi per user, dan riwayat pengiriman.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.settings.index') }}"
                    class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-xl font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-50 transition shadow-sm">
                    ⚙️ Pengaturan Sistem
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-8"
        x-data="{
            activeTab: @js($activeTab ?: 'gateway'),
            editEventModalOpen: false,
            editEvent: {
                id: null,
                key: '',
                name: '',
                description: '',
                message_template: '',
                is_active: true,
                available_variables: {},
                update_url: ''
            },
            logModalOpen: false,
            logLoading: false,
            logError: '',
            selectedLog: null,
            openEditModal(payload) {
                this.editEvent = payload;
                this.editEventModalOpen = true;
            },
            async openLogDetail(url) {
                this.logModalOpen = true;
                this.logLoading = true;
                this.logError = '';
                this.selectedLog = null;
                try {
                    const response = await fetch(url, {
                        headers: { 'Accept': 'application/json' }
                    });
                    if (!response.ok) {
                        throw new Error('Gagal memuat detail log (HTTP ' + response.status + ')');
                    }
                    this.selectedLog = await response.json();
                } catch (err) {
                    this.logError = err.message || 'Terjadi kesalahan saat mengambil detail log.';
                } finally {
                    this.logLoading = false;
                }
            }
        }">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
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

            @if ($errors->any())
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 shadow-sm">
                    <p class="font-semibold mb-1">Terdapat kesalahan input:</p>
                    <ul class="list-disc list-inside space-y-0.5 text-xs">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Ringkasan Metrik --}}
            <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
                    <p class="text-xs font-medium text-gray-500">Total Log</p>
                    <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($metrics['total_logs']) }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-emerald-200 p-4 shadow-sm">
                    <p class="text-xs font-medium text-emerald-700">Terkirim</p>
                    <p class="text-2xl font-bold text-emerald-700 mt-1">{{ number_format($metrics['total_sent']) }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-rose-200 p-4 shadow-sm">
                    <p class="text-xs font-medium text-rose-700">Gagal</p>
                    <p class="text-2xl font-bold text-rose-700 mt-1">{{ number_format($metrics['total_failed']) }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-amber-200 p-4 shadow-sm">
                    <p class="text-xs font-medium text-amber-700">Dilewati / Dry-Run</p>
                    <p class="text-2xl font-bold text-amber-700 mt-1">{{ number_format($metrics['total_skipped']) }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-indigo-200 p-4 shadow-sm col-span-2 md:col-span-1">
                    <p class="text-xs font-medium text-indigo-700">User Aktif Notifikasi</p>
                    <p class="text-2xl font-bold text-indigo-700 mt-1">{{ number_format($metrics['active_users']) }}</p>
                </div>
            </div>

            {{-- Navigasi Tab --}}
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="border-b border-gray-200 bg-gray-50/70 px-4 pt-3 flex flex-wrap gap-2">
                    <button type="button" @click="activeTab = 'gateway'"
                        :class="activeTab === 'gateway' ? 'bg-white text-indigo-700 border-gray-200 border-b-white -mb-px shadow-sm' : 'text-gray-600 hover:text-gray-900 border-transparent'"
                        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider rounded-t-xl border transition">
                        ⚙️ Gateway &amp; Uji Kirim
                    </button>
                    <button type="button" @click="activeTab = 'events'"
                        :class="activeTab === 'events' ? 'bg-white text-indigo-700 border-gray-200 border-b-white -mb-px shadow-sm' : 'text-gray-600 hover:text-gray-900 border-transparent'"
                        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider rounded-t-xl border transition">
                        🔔 Event &amp; Template ({{ $events->count() }})
                    </button>
                    <button type="button" @click="activeTab = 'users'"
                        :class="activeTab === 'users' ? 'bg-white text-indigo-700 border-gray-200 border-b-white -mb-px shadow-sm' : 'text-gray-600 hover:text-gray-900 border-transparent'"
                        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider rounded-t-xl border transition">
                        👥 Matriks User
                    </button>
                    <button type="button" @click="activeTab = 'logs'"
                        :class="activeTab === 'logs' ? 'bg-white text-indigo-700 border-gray-200 border-b-white -mb-px shadow-sm' : 'text-gray-600 hover:text-gray-900 border-transparent'"
                        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider rounded-t-xl border transition">
                        📜 Riwayat Pengiriman
                    </button>
                </div>

                {{-- TAB 1: GATEWAY & TEST SEND --}}
                <div x-show="activeTab === 'gateway'" style="display: none;" class="p-6">
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                        <div class="lg:col-span-7 space-y-5">
                            <form method="POST" action="{{ route('admin.notifications.settings.update') }}" class="space-y-5">
                                @csrf

                                <div class="rounded-xl border border-gray-200 p-4 space-y-4">
                                    <h3 class="text-sm font-bold text-gray-900">Kebijakan Umum Notifikasi Eksternal</h3>

                                    <label class="flex items-start gap-3 cursor-pointer">
                                        <input type="hidden" name="external_notifications_enabled" value="0">
                                        <input type="checkbox" name="external_notifications_enabled" value="1"
                                            {{ old('external_notifications_enabled', $gatewaySettings['external_notifications_enabled']) ? 'checked' : '' }}
                                            class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                        <div>
                                            <span class="text-sm font-semibold text-gray-800">Aktifkan Pengiriman Notifikasi Eksternal Global</span>
                                            <p class="text-xs text-gray-500">Sakelar utama sistem. Dalam kondisi nonaktif, tidak ada pesan yang dikirim ke gateway eksternal.</p>
                                        </div>
                                    </label>

                                    <label class="flex items-start gap-3 cursor-pointer">
                                        <input type="hidden" name="external_notifications_dry_run" value="0">
                                        <input type="checkbox" name="external_notifications_dry_run" value="1"
                                            {{ old('external_notifications_dry_run', $gatewaySettings['external_notifications_dry_run']) ? 'checked' : '' }}
                                            class="mt-0.5 rounded border-gray-300 text-amber-600 focus:ring-amber-500">
                                        <div>
                                            <span class="text-sm font-semibold text-gray-800">Mode Dry-Run (Simulasi Tanpa Request HTTP)</span>
                                            <p class="text-xs text-gray-500">Cocok untuk pengembangan/pengujian di host tanpa akses jaringan gateway. Payload pesan tetap dicatat pada log berstatus <code>sent</code> dengan penanda <code>dry_run: true</code> pada respons.</p>
                                        </div>
                                    </label>

                                    <label class="flex items-start gap-3 cursor-pointer">
                                        <input type="hidden" name="notification_allow_user_self_service" value="0">
                                        <input type="checkbox" name="notification_allow_user_self_service" value="1"
                                            {{ old('notification_allow_user_self_service', $gatewaySettings['notification_allow_user_self_service']) ? 'checked' : '' }}
                                            class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                        <div>
                                            <span class="text-sm font-semibold text-gray-800">Izinkan Self-Service Pengguna di Halaman Profil</span>
                                            <p class="text-xs text-gray-500">Pengguna dapat mengaktifkan/menonaktifkan notifikasi akun, mendaftarkan banyak nomor WA, dan memilih event secara mandiri.</p>
                                        </div>
                                    </label>

                                    <div>
                                        <label for="notification_dispatch_mode" class="block text-xs font-semibold text-gray-700 mb-1">Mode Pengiriman (Dispatch Mode)</label>
                                        <select id="notification_dispatch_mode" name="notification_dispatch_mode"
                                            class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                            @php $mode = old('notification_dispatch_mode', $gatewaySettings['notification_dispatch_mode']); @endphp
                                            <option value="after_response" {{ $mode === 'after_response' ? 'selected' : '' }}>
                                                after_response — Kirim setelah HTTP response selesai (Default, tanpa queue worker)
                                            </option>
                                            <option value="queue" {{ $mode === 'queue' ? 'selected' : '' }}>
                                                queue — Antrean latar belakang (Memerlukan php artisan queue:work)
                                            </option>
                                            <option value="sync" {{ $mode === 'sync' ? 'selected' : '' }}>
                                                sync — Kirim langsung seketika dalam request (Untuk debugging cepat)
                                            </option>
                                        </select>
                                    </div>
                                </div>

                                <div class="rounded-xl border border-gray-200 p-4 space-y-4">
                                    <div class="flex items-center justify-between">
                                        <h3 class="text-sm font-bold text-gray-900">Konfigurasi TemanErat WhatsApp Gateway</h3>
                                        <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-gray-700">
                                            <input type="hidden" name="wa_gateway_enabled" value="0">
                                            <input type="checkbox" name="wa_gateway_enabled" value="1"
                                                {{ old('wa_gateway_enabled', $gatewaySettings['whatsapp']['enabled'] ?? true) ? 'checked' : '' }}
                                                class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500">
                                            <span>Channel WhatsApp Aktif</span>
                                        </label>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div class="sm:col-span-2">
                                            <label class="block text-xs font-semibold text-gray-700 mb-1">Base URL Gateway</label>
                                            <input type="url" name="wa_gateway_base_url"
                                                value="{{ old('wa_gateway_base_url', $gatewaySettings['whatsapp']['base_url'] ?? 'http://172.16.61.112') }}"
                                                required
                                                class="w-full rounded-xl border-gray-300 text-sm font-mono shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-semibold text-gray-700 mb-1">Send Path</label>
                                            <input type="text" name="wa_gateway_send_path"
                                                value="{{ old('wa_gateway_send_path', $gatewaySettings['whatsapp']['send_path'] ?? '/api/v1/send') }}"
                                                required
                                                class="w-full rounded-xl border-gray-300 text-sm font-mono shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        </div>
                                        <div>
                                            <label class="block text-xs font-semibold text-gray-700 mb-1">Timeout (Detik, 1–30)</label>
                                            <input type="number" min="1" max="30" name="wa_gateway_timeout"
                                                value="{{ old('wa_gateway_timeout', $gatewaySettings['whatsapp']['timeout'] ?? 5) }}"
                                                required
                                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        </div>
                                        <div class="sm:col-span-2">
                                            <div class="flex items-center justify-between mb-1">
                                                <label class="block text-xs font-semibold text-gray-700">Header <code>X-API-Key</code></label>
                                                @if ($gatewaySettings['masked_api_key'])
                                                    <span class="text-[11px] font-mono px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                                                        Tersimpan: {{ $gatewaySettings['masked_api_key'] }}
                                                    </span>
                                                @else
                                                    <span class="text-[11px] px-2 py-0.5 rounded bg-amber-50 text-amber-700">
                                                        Belum ada API Key tersimpan di DB
                                                    </span>
                                                @endif
                                            </div>
                                            <input type="password" name="wa_gateway_api_key" autocomplete="new-password"
                                                placeholder="Kosongkan bila tidak ingin mengubah API Key yang sudah tersimpan"
                                                class="w-full rounded-xl border-gray-300 text-sm font-mono shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                            @if ($gatewaySettings['masked_api_key'])
                                                <label class="inline-flex items-center gap-2 mt-2 text-xs text-rose-700 cursor-pointer">
                                                    <input type="checkbox" name="clear_wa_api_key" value="1"
                                                        class="rounded border-gray-300 text-rose-600 focus:ring-rose-500">
                                                    <span>Hapus API Key tersimpan dari database</span>
                                                </label>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <div class="flex justify-end">
                                    <button type="submit"
                                        class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider rounded-xl shadow-sm transition">
                                        Simpan Pengaturan Gateway
                                    </button>
                                </div>
                            </form>
                        </div>

                        <div class="lg:col-span-5">
                            <div class="rounded-xl border border-gray-200 bg-slate-50/70 p-5 space-y-4">
                                <div>
                                    <h3 class="text-sm font-bold text-gray-900">📤 Uji Kirim Manual</h3>
                                    <p class="text-xs text-gray-600 mt-1">
                                        Kirim pesan uji langsung ke endpoint WhatsApp Gateway dan catat hasilnya di tab Riwayat Pengiriman.
                                    </p>
                                </div>

                                <form method="POST" action="{{ route('admin.notifications.test-send') }}" class="space-y-4">
                                    @csrf
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Nomor Tujuan Uji</label>
                                        <input type="text" name="test_recipient" value="{{ old('test_recipient') }}" required
                                            placeholder="081234567890 atau 6281234567890"
                                            class="w-full rounded-xl border-gray-300 text-sm font-mono shadow-sm focus:border-indigo-500 focus:ring-indigo-500 bg-white">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Isi Pesan Uji</label>
                                        <textarea name="test_message" rows="4" required
                                            class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 bg-white">{{ old('test_message', 'Halo dari TemanErat Gateway! Uji coba notifikasi aplikasi RBA & RKBMD.') }}</textarea>
                                    </div>
                                    <button type="submit"
                                        class="w-full py-2.5 px-4 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold uppercase tracking-wider rounded-xl shadow-sm transition">
                                        Kirim Pesan Uji Sekarang
                                    </button>
                                </form>

                                <div class="rounded-lg border border-slate-200 bg-white p-3 text-xs text-slate-600 space-y-1">
                                    <p class="font-semibold text-slate-800">Format Payload JSON:</p>
                                    <pre class="text-[11px] font-mono overflow-x-auto text-slate-700">POST {{ rtrim($gatewaySettings['whatsapp']['base_url'] ?? 'http://172.16.61.112', '/') . '/' . ltrim($gatewaySettings['whatsapp']['send_path'] ?? '/api/v1/send', '/') }}
Header: X-API-Key: ***
{
  "channel": "whatsapp",
  "recipient": "6281234567890",
  "type": "text",
  "text": "..."
}</pre>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- TAB 2: EVENTS & TEMPLATE --}}
                <div x-show="activeTab === 'events'" style="display: none;" class="p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold text-gray-900">Daftar Event Notifikasi Modular</h3>
                            <p class="text-xs text-gray-500">Aktifkan/nonaktifkan event pemicu atau sesuaikan template pesan dengan placeholder dinamis.</p>
                        </div>
                    </div>

                    <div class="overflow-x-auto border border-gray-200 rounded-xl">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                                <tr>
                                    <th class="px-4 py-3 text-left font-semibold">Modul &amp; Event Key</th>
                                    <th class="px-4 py-3 text-left font-semibold">Nama &amp; Deskripsi</th>
                                    <th class="px-4 py-3 text-left font-semibold">Role Diizinkan</th>
                                    <th class="px-4 py-3 text-left font-semibold">Status</th>
                                    <th class="px-4 py-3 text-right font-semibold">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 bg-white">
                                @forelse ($events as $event)
                                    @php
                                        $editPayload = [
                                            'id' => $event->id,
                                            'key' => $event->key,
                                            'name' => $event->name,
                                            'description' => $event->description ?? '',
                                            'message_template' => $event->message_template,
                                            'is_active' => (bool) $event->is_active,
                                            'available_variables' => $event->available_variables ?? [],
                                            'update_url' => route('admin.notifications.events.update', $event),
                                        ];
                                    @endphp
                                    <tr>
                                        <td class="px-4 py-3 align-top whitespace-nowrap">
                                            <span class="inline-flex px-2 py-0.5 rounded text-[11px] font-bold uppercase bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                {{ $event->module }}
                                            </span>
                                            <div class="font-mono text-xs text-gray-800 mt-1">{{ $event->key }}</div>
                                        </td>
                                        <td class="px-4 py-3 align-top max-w-md">
                                            <div class="font-semibold text-gray-900">{{ $event->name }}</div>
                                            @if ($event->description)
                                                <p class="text-xs text-gray-600 mt-0.5">{{ $event->description }}</p>
                                            @endif
                                            <p class="text-[11px] font-mono text-gray-500 mt-1.5 line-clamp-2 whitespace-pre-line">{{ \Illuminate\Support\Str::limit($event->message_template, 140) }}</p>
                                        </td>
                                        <td class="px-4 py-3 align-top">
                                            <div class="flex flex-wrap gap-1">
                                                @forelse ($event->allowed_roles ?? [] as $allowedRole)
                                                    <span class="px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-700">
                                                        {{ $allowedRole }}
                                                    </span>
                                                @empty
                                                    <span class="text-xs text-gray-500">Semua Role</span>
                                                @endforelse
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 align-top whitespace-nowrap">
                                            @if ($event->is_active)
                                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">Aktif</span>
                                            @else
                                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">Nonaktif</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 align-top whitespace-nowrap text-right">
                                            <div class="inline-flex items-center gap-2">
                                                <button type="button"
                                                    @click="openEditModal(@js($editPayload))"
                                                    class="px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 text-xs font-semibold transition">
                                                    ✏️ Edit Template
                                                </button>
                                                <form method="POST" action="{{ route('admin.notifications.events.toggle', $event) }}">
                                                    @csrf
                                                    <button type="submit"
                                                        class="px-3 py-1.5 rounded-lg border {{ $event->is_active ? 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' : 'border-emerald-300 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }} text-xs font-semibold transition">
                                                        {{ $event->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-4 py-6 text-center text-gray-500">Belum ada event terdaftar.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- TAB 3: MATRIKS PREFERENSI & TUJUAN USER --}}
                <div x-show="activeTab === 'users'" style="display: none;" class="p-6 space-y-4">
                    <form method="GET" action="{{ route('admin.notifications.index') }}" class="flex flex-wrap items-end gap-3 bg-gray-50 p-4 rounded-xl border border-gray-200">
                        <input type="hidden" name="tab" value="users">
                        <div class="flex-1 min-w-[200px]">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Cari Nama / Email User</label>
                            <input type="text" name="user_search" value="{{ request('user_search') }}"
                                placeholder="Ketik nama atau email..."
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                        <div class="w-48">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Role</label>
                            <select name="user_role" class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="">Semua Role</option>
                                @foreach (['Administrator', 'Supervisor', 'Operator'] as $roleOpt)
                                    <option value="{{ $roleOpt }}" {{ request('user_role') === $roleOpt ? 'selected' : '' }}>{{ $roleOpt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="submit"
                                class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider rounded-xl shadow-sm transition">
                                Filter
                            </button>
                            <a href="{{ route('admin.notifications.index', ['tab' => 'users']) }}"
                                class="px-4 py-2 bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 text-xs font-semibold uppercase tracking-wider rounded-xl transition">
                                Reset
                            </a>
                        </div>
                    </form>

                    <div class="overflow-x-auto border border-gray-200 rounded-xl">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                                <tr>
                                    <th class="px-4 py-3 text-left font-semibold">Pengguna</th>
                                    <th class="px-4 py-3 text-left font-semibold">Role &amp; Unit Kerja</th>
                                    <th class="px-4 py-3 text-left font-semibold">Status Notifikasi</th>
                                    <th class="px-4 py-3 text-left font-semibold">Tujuan Penerima</th>
                                    <th class="px-4 py-3 text-left font-semibold">Langganan Event</th>
                                    <th class="px-4 py-3 text-right font-semibold">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 bg-white">
                                @forelse ($users as $listedUser)
                                    <tr>
                                        <td class="px-4 py-3">
                                            <div class="font-semibold text-gray-900">{{ $listedUser->name }}</div>
                                            <div class="text-xs text-gray-500">{{ $listedUser->email }}</div>
                                        </td>
                                        <td class="px-4 py-3 text-xs">
                                            <span class="inline-flex px-2 py-0.5 rounded font-semibold bg-slate-100 text-slate-700">
                                                {{ $listedUser->role }}
                                            </span>
                                            <div class="text-gray-500 mt-1">
                                                {{ $listedUser->unit?->name ?? '-' }} / {{ $listedUser->subUnit?->name ?? '-' }}
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            @if ($listedUser->notifications_enabled)
                                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                                                    Aktif
                                                </span>
                                            @else
                                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">
                                                    Nonaktif
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-xs whitespace-nowrap">
                                            <span class="font-semibold text-gray-800">{{ $listedUser->active_recipients_count }}</span> aktif
                                            <span class="text-gray-500">/ {{ $listedUser->total_recipients_count }} terdaftar</span>
                                        </td>
                                        <td class="px-4 py-3 text-xs whitespace-nowrap text-gray-700">
                                            {{ $listedUser->active_events_count }} event aktif
                                        </td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">
                                            <a href="{{ route('admin.notifications.users.edit', $listedUser) }}"
                                                class="inline-flex items-center px-3 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 text-xs font-semibold transition">
                                                ⚙️ Kelola Notifikasi
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-4 py-6 text-center text-gray-500">Tidak ada data user yang sesuai.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div>
                        {{ $users->links() }}
                    </div>
                </div>

                {{-- TAB 4: RIWAYAT PENGIRIMAN (LOGS) --}}
                <div x-show="activeTab === 'logs'" style="display: none;" class="p-6 space-y-4">
                    <form method="GET" action="{{ route('admin.notifications.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end bg-gray-50 p-4 rounded-xl border border-gray-200">
                        <input type="hidden" name="tab" value="logs">
                        <div class="sm:col-span-4">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Cari Target / Isi Pesan / Error</label>
                            <input type="text" name="log_search" value="{{ request('log_search') }}"
                                placeholder="Contoh: 62812 atau RKBMD..."
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Status</label>
                            <select name="log_status" class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="">Semua Status</option>
                                @foreach (['sent', 'failed', 'skipped', 'pending'] as $statusOpt)
                                    <option value="{{ $statusOpt }}" {{ request('log_status') === $statusOpt ? 'selected' : '' }}>{{ strtoupper($statusOpt) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Event Key</label>
                            <select name="log_event" class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="">Semua Event</option>
                                @foreach ($events as $eventOpt)
                                    <option value="{{ $eventOpt->key }}" {{ request('log_event') === $eventOpt->key ? 'selected' : '' }}>{{ $eventOpt->key }}</option>
                                @endforeach
                                <option value="system.test" {{ request('log_event') === 'system.test' ? 'selected' : '' }}>system.test</option>
                            </select>
                        </div>
                        <div class="sm:col-span-2 flex items-center gap-2">
                            <button type="submit"
                                class="flex-1 py-2 px-3 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider rounded-xl shadow-sm transition">
                                Filter
                            </button>
                            <a href="{{ route('admin.notifications.index', ['tab' => 'logs']) }}"
                                class="py-2 px-3 bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 text-xs font-semibold rounded-xl transition">
                                Reset
                            </a>
                        </div>
                    </form>

                    <div class="overflow-x-auto border border-gray-200 rounded-xl">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                                <tr>
                                    <th class="px-4 py-3 text-left font-semibold">Waktu</th>
                                    <th class="px-4 py-3 text-left font-semibold">Event</th>
                                    <th class="px-4 py-3 text-left font-semibold">Penerima</th>
                                    <th class="px-4 py-3 text-left font-semibold">Status</th>
                                    <th class="px-4 py-3 text-left font-semibold">Ringkasan / Error</th>
                                    <th class="px-4 py-3 text-right font-semibold">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 bg-white">
                                @forelse ($logs as $log)
                                    <tr>
                                        <td class="px-4 py-3 text-xs text-gray-600 whitespace-nowrap">
                                            <div>{{ $log->created_at?->format('d/m/Y H:i:s') }}</div>
                                            <div class="text-[11px] text-gray-400">Percobaan: {{ $log->attempts }}x</div>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <div class="font-mono text-xs font-semibold text-gray-800">{{ $log->event_key }}</div>
                                            <div class="text-[11px] text-gray-500">{{ $log->event?->name ?? 'Uji Kirim Manual' }}</div>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <div class="text-xs font-semibold text-gray-900">{{ $log->user?->name ?? 'System Test' }}</div>
                                            <div class="text-xs font-mono text-gray-600">
                                                {{ strtoupper($log->channel) }}: {{ $log->recipient_target }}
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <span class="inline-flex px-2.5 py-0.5 rounded-full border text-xs font-bold uppercase {{ $log->statusBadgeClass }}">
                                                {{ $log->status }}
                                            </span>
                                            @if ($log->http_status)
                                                <div class="text-[11px] font-mono text-gray-500 mt-0.5">HTTP {{ $log->http_status }}</div>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-xs max-w-xs">
                                            <div class="text-gray-700 line-clamp-2">{{ \Illuminate\Support\Str::limit($log->message, 100) }}</div>
                                            @if ($log->error_message)
                                                <div class="text-rose-600 mt-1 line-clamp-2 font-medium">{{ \Illuminate\Support\Str::limit($log->error_message, 100) }}</div>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button type="button"
                                                    @click="openLogDetail('{{ route('admin.notifications.logs.show', $log) }}')"
                                                    class="px-2.5 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition">
                                                    Detail
                                                </button>
                                                @if ($log->status === 'failed')
                                                    <form method="POST" action="{{ route('admin.notifications.logs.retry', $log) }}">
                                                        @csrf
                                                        <button type="submit"
                                                            class="px-2.5 py-1 rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-xs font-semibold text-amber-800 transition">
                                                            Kirim Ulang
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-4 py-6 text-center text-gray-500">Belum ada riwayat log pengiriman.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div>
                        {{ $logs->links() }}
                    </div>
                </div>
            </div>
        </div>

        {{-- MODAL EDIT TEMPLATE EVENT --}}
        <div x-show="editEventModalOpen" style="display: none;"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div @click.away="editEventModalOpen = false"
                class="bg-white rounded-2xl shadow-xl max-w-2xl w-full overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-bold text-gray-900">Edit Template Event Notifikasi</h3>
                        <p class="text-xs font-mono text-indigo-600 mt-0.5" x-text="editEvent.key"></p>
                    </div>
                    <button type="button" @click="editEventModalOpen = false"
                        class="text-gray-400 hover:text-gray-600 text-lg font-bold px-2">&times;</button>
                </div>

                <form method="POST" :action="editEvent.update_url" class="p-6 space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Event</label>
                        <input type="text" name="name" x-model="editEvent.name" required
                            class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Deskripsi</label>
                        <textarea name="description" rows="2" x-model="editEvent.description"
                            class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Template Pesan</label>
                        <textarea name="message_template" rows="6" x-model="editEvent.message_template" required
                            class="w-full rounded-xl border-gray-300 text-sm font-mono shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>

                        <div class="mt-2 rounded-lg bg-slate-50 border border-slate-200 p-3">
                            <p class="text-[11px] font-semibold text-slate-700 mb-1.5">Placeholder Tersedia:</p>
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="(label, varKey) in editEvent.available_variables" :key="varKey">
                                    <button type="button"
                                        @click="editEvent.message_template += '{' + varKey + '}'"
                                        class="px-2 py-0.5 rounded bg-white border border-slate-300 hover:border-indigo-400 text-[11px] font-mono text-slate-700"
                                        :title="label"
                                        x-text="'{' + varKey + '} — ' + label"></button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" x-model="editEvent.is_active"
                            class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Event ini aktif di sistem</span>
                    </label>

                    <div class="pt-3 border-t border-gray-100 flex justify-end gap-2">
                        <button type="button" @click="editEventModalOpen = false"
                            class="px-4 py-2 rounded-xl border border-gray-300 bg-white text-xs font-semibold text-gray-700 hover:bg-gray-50">
                            Batal
                        </button>
                        <button type="submit"
                            class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider">
                            Simpan Template
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- MODAL DETAIL LOG PENGIRIMAN --}}
        <div x-show="logModalOpen" style="display: none;"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div @click.away="logModalOpen = false"
                class="bg-white rounded-2xl shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
                <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between sticky top-0 bg-white">
                    <h3 class="text-base font-bold text-gray-900">Detail Log Pengiriman Notifikasi</h3>
                    <button type="button" @click="logModalOpen = false"
                        class="text-gray-400 hover:text-gray-600 text-lg font-bold px-2">&times;</button>
                </div>

                <div class="p-6 text-sm space-y-4">
                    <div x-show="logLoading" class="py-8 text-center text-gray-500">
                        Memuat detail log...
                    </div>

                    <div x-show="!logLoading && logError" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-rose-700" x-text="logError"></div>

                    <template x-if="!logLoading && selectedLog">
                        <div class="space-y-4">
                            <div class="grid grid-cols-2 gap-3 bg-gray-50 p-4 rounded-xl border border-gray-200 text-xs">
                                <div><span class="text-gray-500">Event:</span> <span class="font-mono font-semibold text-gray-900" x-text="selectedLog.event_key"></span></div>
                                <div><span class="text-gray-500">Status:</span> <span class="font-bold uppercase" x-text="selectedLog.status"></span> <span x-show="selectedLog.http_status" x-text="'(HTTP ' + selectedLog.http_status + ')'"></span></div>
                                <div><span class="text-gray-500">Penerima:</span> <span class="font-semibold text-gray-900" x-text="selectedLog.user_name"></span></div>
                                <div><span class="text-gray-500">Target:</span> <span class="font-mono text-gray-900" x-text="selectedLog.channel + ': ' + selectedLog.recipient_target"></span></div>
                                <div><span class="text-gray-500">Dipicu Oleh:</span> <span class="text-gray-900" x-text="selectedLog.triggered_by_name"></span></div>
                                <div><span class="text-gray-500">Waktu Kirim:</span> <span class="text-gray-900" x-text="selectedLog.sent_at || selectedLog.created_at"></span></div>
                            </div>

                            <div>
                                <p class="text-xs font-semibold text-gray-700 mb-1">Pesan Terkirim:</p>
                                <pre class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs whitespace-pre-wrap font-sans text-gray-800" x-text="selectedLog.message"></pre>
                            </div>

                            <div x-show="selectedLog.error_message">
                                <p class="text-xs font-semibold text-rose-700 mb-1">Pesan Error:</p>
                                <pre class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs whitespace-pre-wrap font-mono text-rose-800" x-text="selectedLog.error_message"></pre>
                            </div>

                            <div x-show="selectedLog.payload">
                                <p class="text-xs font-semibold text-gray-700 mb-1">Payload Request:</p>
                                <pre class="p-3 rounded-xl bg-slate-900 text-slate-100 text-xs overflow-x-auto font-mono" x-text="JSON.stringify(selectedLog.payload, null, 2)"></pre>
                            </div>

                            <div x-show="selectedLog.response_body">
                                <p class="text-xs font-semibold text-gray-700 mb-1">Response Body Gateway:</p>
                                <pre class="p-3 rounded-xl bg-slate-100 border border-slate-200 text-xs overflow-x-auto font-mono text-gray-800" x-text="selectedLog.response_body"></pre>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
