<div>
    <label for="filter-permission" class="block text-xs font-bold text-slate-700 mb-1.5">Hak Akses / Izin Khusus</label>
    <select id="filter-permission"
        class="w-full text-xs rounded-xl border-slate-200 bg-slate-50/50 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 py-2.5">
        <option value="">Semua Hak Akses</option>
        <optgroup label="Hak Akses Operator">
            <option value="pic">✍️ Pengusul RBA (PIC)</option>
            <option value="viewer">👁️ Viewer (Non-PIC RBA)</option>
            <option value="risk_manage">🛡️ Input Manajemen Risiko</option>
            <option value="pic_and_risk">⭐ PIC RBA + Manajemen Risiko</option>
        </optgroup>
        @if(!empty(\App\Models\User::delegatableMenus()))
            <optgroup label="Menu Delegasi Tambahan">
                @foreach(\App\Models\User::delegatableMenus() as $menuKey => $menu)
                    <option value="delegated:{{ $menuKey }}">{{ $menu['icon'] }} {{ $menu['label'] }}</option>
                @endforeach
            </optgroup>
        @endif
        <optgroup label="Ringkasan Izin">
            <option value="any_special">✅ Punya Hak Akses Khusus (PIC / Risiko / Delegasi)</option>
            <option value="no_special">⛔ Operator Tanpa Hak Khusus (Viewer Murni)</option>
        </optgroup>
    </select>
</div>
