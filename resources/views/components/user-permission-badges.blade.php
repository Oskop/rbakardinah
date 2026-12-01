@props(['user'])

@if($user->role === 'Operator')
    <div class="mt-1 flex flex-wrap gap-1">
        @if($user->can_propose)
            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200"
                title="Berwenang menginput dan mengusulkan RBA">
                ✍️ Pengusul (PIC)
            </span>
        @else
            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-300"
                title="Hanya dapat melihat usulan dan mencetak laporan">
                👁️ Viewer
            </span>
        @endif

        @if($user->can_manage_risk)
            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                title="Berizin khusus menginput Manajemen Risiko Sub-Unit">
                🛡️ Risiko
            </span>
        @endif
    </div>
@endif

@if($user->role !== 'Administrator' && !empty($user->menu_permissions))
    <div class="mt-1.5 flex flex-wrap gap-1">
        @foreach($user->getDelegatedMenus() as $dMenu)
            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-violet-50 text-violet-700 border border-violet-200"
                title="{{ $dMenu['description'] }}">
                {{ $dMenu['icon'] }} {{ $dMenu['label'] }}
            </span>
        @endforeach
    </div>
@endif
