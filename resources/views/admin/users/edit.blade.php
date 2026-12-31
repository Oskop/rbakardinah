<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Edit User: ') }} {{ $user->name }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="space-y-6">
                        @csrf
                        @method('PATCH')

                        <!-- Name -->
                        <div>
                            <x-input-label for="name" :value="__('Name')" />
                            <x-text-input id="name" class="block mt-1 w-full" type="text" name="name"
                                :value="old('name', $user->name)" required autofocus />
                            <x-input-error :messages="$errors->get('name')" class="mt-2" />
                        </div>

                        <!-- Email Address -->
                        <div>
                            <x-input-label for="email" :value="__('Email')" />
                            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email"
                                :value="old('email', $user->email)" required />
                            <x-input-error :messages="$errors->get('email')" class="mt-2" />
                        </div>

                        <!-- Role -->
                        <div>
                            <x-input-label for="role" :value="__('Role')" />
                            <select id="role" name="role"
                                class="block mt-1 w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                                required>
                                @foreach($roles as $role)
                                    <option value="{{ $role }}" {{ old('role', $user->role) == $role ? 'selected' : '' }}>
                                        {{ $role }}
                                    </option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('role')" class="mt-2" />
                        </div>

                        <!-- Unit -->
                        <div>
                            <x-input-label for="unit_id" :value="__('Unit Kerja Induk (Eselon III)')" />
                            <select id="unit_id" name="unit_id"
                                class="block mt-1 w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                                <option value="">None / General (Direksi & Sysadmin)</option>
                                @foreach($units as $unit)
                                    <option value="{{ $unit->id }}" {{ old('unit_id', $user->unit_id) == $unit->id ? 'selected' : '' }}>🏢 {{ $unit->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('unit_id')" class="mt-2" />
                        </div>

                        <!-- Sub-Unit -->
                        <div>
                            <x-input-label for="sub_unit_id" :value="__('Sub-Unit Kerja (Eselon IV / Non-Eselon)')" />
                            <select id="sub_unit_id" name="sub_unit_id"
                                class="block mt-1 w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                                <option value="">None / Langsung di bawah Unit Induk</option>
                                @foreach($subUnits as $sub)
                                    <option value="{{ $sub->id }}" data-unit="{{ $sub->unit_id }}" {{ old('sub_unit_id', $user->sub_unit_id) == $sub->id ? 'selected' : '' }}>
                                        📌 {{ $sub->name }} ({{ $sub->type }})
                                    </option>
                                @endforeach
                            </select>
                            <p class="text-xs text-slate-500 mt-1">Pilih satuan kerja operasional spesifik tempat pegawai bertugas.</p>
                            <x-input-error :messages="$errors->get('sub_unit_id')" class="mt-2" />
                        </div>

                        <!-- Jabatan -->
                        <div>
                            <x-input-label for="jabatan" :value="__('Jabatan Organisasi / Kedinasan')" />
                            <x-text-input id="jabatan" class="block mt-1 w-full" type="text" name="jabatan"
                                :value="old('jabatan', $user->jabatan)" placeholder="Contoh: Pranata Komputer Ahli Pertama, Staf Perencanaan, Apoteker" />
                            <x-input-error :messages="$errors->get('jabatan')" class="mt-2" />
                        </div>

                        <!-- Hak Pengusulan RBA (Khusus Operator) -->
                        <div id="can_propose_wrapper" class="p-4 bg-slate-50 border border-slate-200 rounded-xl">
                            <input type="hidden" name="can_propose" value="0">
                            <label class="inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="can_propose" id="can_propose" value="1"
                                    {{ old('can_propose', $user->can_propose ? '1' : '0') == '1' ? 'checked' : '' }}
                                    class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500 w-4 h-4">
                                <span class="ml-2.5 text-sm font-bold text-gray-800">
                                    ✍️ Hak Pengusulan RBA (Operator Pengusul / PIC)
                                </span>
                            </label>
                            <p class="text-xs text-slate-500 mt-1.5 ml-6.5 leading-relaxed">
                                Centang opsi ini jika pengguna berwenang menginput rincian belanja usulan, mengisi latar belakang, dan mengajukan berkas ke Supervisor. Jika <strong>tidak dicentang</strong>, akun ini berstatus sebagai <strong>Viewer / Peninjau</strong> (hanya dapat melihat data usulan & mencetak laporan sub-unitnya).
                            </p>

                            <div class="mt-4 pt-4 border-t border-slate-200">
                                <input type="hidden" name="can_manage_risk" value="0">
                                <label class="inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="can_manage_risk" id="can_manage_risk" value="1"
                                        {{ old('can_manage_risk', $user->can_manage_risk ? '1' : '0') == '1' ? 'checked' : '' }}
                                        class="rounded border-gray-300 text-emerald-600 shadow-sm focus:ring-emerald-500 w-4 h-4">
                                    <span class="ml-2.5 text-sm font-bold text-gray-800">
                                        🛡️ Hak Input Kertas Kerja Manajemen Risiko Sub-Unit
                                    </span>
                                </label>
                                <p class="text-xs text-slate-500 mt-1.5 ml-6.5 leading-relaxed">
                                    Centang opsi ini bila Operator diberi izin khusus untuk mengisi dan mengubah Pekerjaan, Tahap, Risiko, RTP, dan Log Kejadian pada Sub-Unit miliknya. Jika tidak dicentang, Operator hanya dapat memantau secara <em>Read-Only</em>.
                                </p>
                            </div>
                        </div>

                        <!-- Delegasi Hak Akses Menu Tambahan -->
                        <div id="menu_permissions_wrapper" class="p-5 bg-indigo-50/40 border border-indigo-200/80 rounded-2xl space-y-3">
                            <div class="flex items-center gap-2">
                                <span class="text-base">🛡️</span>
                                <h4 class="text-xs font-bold uppercase tracking-wider text-indigo-950">
                                    Delegasi Hak Akses Menu Tambahan
                                </h4>
                            </div>
                            <p class="text-xs text-slate-500 leading-relaxed">
                                Berikan wewenang kepada pengguna ini untuk mengelola menu tertentu di luar hak akses default rolenya (misalnya: mendelegasikan pengisian katalog Master Barang BMD kepada Operator).
                            </p>

                            <div class="grid grid-cols-1 gap-3 pt-1">
                                @foreach(\App\Models\User::delegatableMenus() as $key => $menu)
                                    <label class="flex items-start p-3 bg-white border border-slate-200 rounded-xl hover:border-indigo-300 transition-colors cursor-pointer shadow-2xs">
                                        <input type="checkbox" name="menu_permissions[]" value="{{ $key }}"
                                            {{ in_array($key, old('menu_permissions', $user->menu_permissions ?? [])) ? 'checked' : '' }}
                                            class="rounded border-slate-300 text-indigo-600 shadow-sm focus:ring-indigo-500 mt-0.5 w-4 h-4">
                                        <div class="ml-3 text-xs">
                                            <span class="font-bold text-slate-800 flex items-center gap-1.5">
                                                <span>{{ $menu['icon'] }}</span>
                                                <span>{{ $menu['label'] }}</span>
                                            </span>
                                            <p class="text-[11px] text-slate-500 mt-0.5 leading-normal">
                                                {{ $menu['description'] }}
                                            </p>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('menu_permissions')" class="mt-2" />
                            <x-input-error :messages="$errors->get('menu_permissions.*')" class="mt-2" />
                        </div>

                        <!-- Status -->
                        <div>
                            <x-input-label for="is_active" :value="__('Status')" />
                            <select id="is_active" name="is_active"
                                class="block mt-1 w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                                required>
                                <option value="1" {{ old('is_active', $user->is_active) ? 'selected' : '' }}>Active
                                </option>
                                <option value="0" {{ old('is_active', $user->is_active) ? '' : 'selected' }}>Inactive
                                </option>
                            </select>
                            <x-input-error :messages="$errors->get('is_active')" class="mt-2" />
                        </div>

                        <div class="pt-4 border-t border-gray-200">
                            <p class="text-sm text-gray-600 mb-4 italic">Leave password blank to keep the current
                                password.</p>

                            <!-- Password -->
                            <div>
                                <x-input-label for="password" :value="__('New Password')" />
                                <x-text-input id="password" class="block mt-1 w-full" type="password" name="password"
                                    autocomplete="new-password" />
                                <x-input-error :messages="$errors->get('password')" class="mt-2" />
                            </div>

                            <!-- Confirm Password -->
                            <div class="mt-4">
                                <x-input-label for="password_confirmation" :value="__('Confirm New Password')" />
                                <x-text-input id="password_confirmation" class="block mt-1 w-full" type="password"
                                    name="password_confirmation" />
                                <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
                            </div>
                        </div>

                        <div class="flex items-center justify-end mt-4">
                            <a href="{{ route('admin.users.index') }}"
                                class="text-sm text-gray-600 hover:text-gray-900 underline mr-4">
                                {{ __('Cancel') }}
                            </a>
                            <x-primary-button>
                                {{ __('Update User') }}
                            </x-primary-button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="mt-6 bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h3 class="text-base font-bold text-gray-900">🔔 Konfigurasi Notifikasi Eksternal (WhatsApp)</h3>
                        <p class="text-xs text-gray-500 mt-1">
                            Status akun:
                            @if ($user->notifications_enabled)
                                <span class="font-semibold text-emerald-700">Aktif</span>
                            @else
                                <span class="font-semibold text-gray-600">Nonaktif (Default)</span>
                            @endif
                            • Tujuan aktif: <span class="font-semibold text-gray-800">{{ $user->active_recipients_count ?? 0 }}</span>
                            • Langganan event aktif: <span class="font-semibold text-gray-800">{{ $user->active_notification_events_count ?? 0 }}</span>
                        </p>
                    </div>
                    <a href="{{ route('admin.notifications.users.edit', $user) }}"
                        class="inline-flex items-center px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold uppercase tracking-wider shadow-sm transition">
                        Kelola Nomor &amp; Event Notifikasi →
                    </a>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const roleSelect = document.getElementById('role');
            const canProposeWrapper = document.getElementById('can_propose_wrapper');
            const unitSelect = document.getElementById('unit_id');
            const subUnitSelect = document.getElementById('sub_unit_id');

            function toggleCanPropose() {
                if (!roleSelect || !canProposeWrapper) return;
                if (roleSelect.value === 'Operator') {
                    canProposeWrapper.style.display = 'block';
                } else {
                    canProposeWrapper.style.display = 'none';
                }
            }

            if (roleSelect) {
                roleSelect.addEventListener('change', toggleCanPropose);
                toggleCanPropose();
            }

            if (!unitSelect || !subUnitSelect) return;

            const originalSubOptions = Array.from(subUnitSelect.options);

            function filterSubUnits() {
                const selectedUnit = unitSelect.value;
                const currentSelectedSub = subUnitSelect.value;
                
                subUnitSelect.innerHTML = '';

                originalSubOptions.forEach(option => {
                    const unitAttr = option.getAttribute('data-unit');
                    if (!option.value || !selectedUnit || unitAttr === selectedUnit) {
                        subUnitSelect.appendChild(option.cloneNode(true));
                    }
                });

                const exists = Array.from(subUnitSelect.options).some(opt => opt.value === currentSelectedSub);
                if (exists) {
                    subUnitSelect.value = currentSelectedSub;
                }
            }

            unitSelect.addEventListener('change', filterSubUnits);
            filterSubUnits();
        });
    </script>
    @endpush
</x-app-layout>