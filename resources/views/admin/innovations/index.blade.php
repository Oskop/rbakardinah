<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
            <div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight flex items-center gap-2">
                    <span>{{ $menuIcon }}</span>
                    <span>Manajemen {{ $featureName }}</span>
                </h2>
                <p class="text-xs text-gray-500 mt-0.5">
                    Kelola katalog inovasi RSUD Kardinah, media website publik, pustaka PDF kerjasama/integrasi (M:N), serta kendali publikasi.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('innovations.public.index') }}" target="_blank"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 rounded-xl text-xs font-bold shadow-xs transition">
                    <span>🌐</span>
                    <span>Katalog Publik</span>
                </a>
                <a href="{{ route('api.documentation') }}" target="_blank"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 rounded-xl text-xs font-bold shadow-xs transition">
                    <span>🔌</span>
                    <span>REST API</span>
                </a>
                <a href="{{ route('admin.innovations.export-csv', request()->query()) }}"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-xl text-xs font-bold shadow-xs transition">
                    <span>📊</span>
                    <span>Ekspor CSV</span>
                </a>
                <a href="{{ route('admin.innovations.create') }}"
                    class="inline-flex items-center gap-1.5 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-md transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Tambah Inovasi</span>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @if(session('success'))
                <div x-data="{ show: true }" x-show="show"
                    class="bg-emerald-50 border border-emerald-300 text-emerald-800 px-4 py-3 rounded-xl text-sm font-semibold shadow-xs flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>{{ session('success') }}</span>
                    </div>
                    <button type="button" @click="show = false" class="text-emerald-500 hover:text-emerald-800 font-bold">&times;</button>
                </div>
            @endif

            <!-- KPI Cards -->
            <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
                <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total Inovasi</div>
                    <div class="mt-1 text-2xl font-extrabold text-slate-900">{{ $stats['total'] }}</div>
                </div>
                <div class="bg-emerald-50/70 rounded-2xl border border-emerald-200 p-4 shadow-xs">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-700">Dipublikasikan</div>
                    <div class="mt-1 text-2xl font-extrabold text-emerald-800">{{ $stats['published'] }}</div>
                    <div class="text-[11px] text-emerald-600 mt-0.5">Tampil di publik & API</div>
                </div>
                <div class="bg-slate-50 rounded-2xl border border-slate-200 p-4 shadow-xs">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Draft / Internal</div>
                    <div class="mt-1 text-2xl font-extrabold text-slate-700">{{ $stats['draft'] }}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Disembunyikan dari publik</div>
                </div>
                <div class="bg-amber-50/70 rounded-2xl border border-amber-200 p-4 shadow-xs">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Unggulan</div>
                    <div class="mt-1 text-2xl font-extrabold text-amber-800">{{ $stats['featured'] }}</div>
                </div>
                <div class="bg-indigo-50/70 rounded-2xl border border-indigo-200 p-4 shadow-xs">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">Pustaka PDF</div>
                    <div class="mt-1 text-2xl font-extrabold text-indigo-800">{{ $stats['documents'] }}</div>
                </div>
            </div>

            <!-- Filter Bar -->
            <form method="GET" action="{{ route('admin.innovations.index') }}"
                class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                <div class="lg:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Inovasi</label>
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Judul, nama singkat, PIC, deskripsi..."
                        class="w-full text-xs rounded-xl border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Bentuk</label>
                    <select name="type" class="w-full text-xs rounded-xl border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Semua Bentuk</option>
                        @foreach($types as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}" {{ request('type') === $typeKey ? 'selected' : '' }}>{{ $typeLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Publikasi</label>
                    <select name="published" class="w-full text-xs rounded-xl border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Semua Status</option>
                        <option value="1" {{ request('published') === '1' ? 'selected' : '' }}>🌐 Terpublikasi</option>
                        <option value="0" {{ request('published') === '0' ? 'selected' : '' }}>🔒 Draft / Internal</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Tahun Launching</label>
                    <select name="year" class="w-full text-xs rounded-xl border-gray-300 focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Semua Tahun</option>
                        @foreach($availableYears as $yr)
                            <option value="{{ $yr }}" {{ (string) request('year') === (string) $yr ? 'selected' : '' }}>{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <button type="submit"
                        class="flex-1 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition">
                        Filter
                    </button>
                    @if(request()->hasAny(['q', 'type', 'status', 'published', 'year', 'featured']))
                        <a href="{{ route('admin.innovations.index') }}"
                            class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition">
                            Reset
                        </a>
                    @endif
                </div>
            </form>

            <!-- Innovations Table -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs text-left">
                        <thead class="bg-slate-50 text-slate-700 uppercase font-bold text-[10px] tracking-wider">
                            <tr>
                                <th class="px-5 py-3.5">Inovasi</th>
                                <th class="px-4 py-3.5">Bentuk & Operasional</th>
                                <th class="px-4 py-3.5">Tgl Launching</th>
                                <th class="px-4 py-3.5">PIC / Unit</th>
                                <th class="px-4 py-3.5">Aset & Kerjasama</th>
                                <th class="px-4 py-3.5 text-center">Publikasi Website</th>
                                <th class="px-5 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            @forelse($innovations as $item)
                                <tr class="hover:bg-slate-50/70 transition-colors align-top">
                                    <td class="px-5 py-4 max-w-sm">
                                        <div class="flex items-start gap-3">
                                            @if($item->logo_url)
                                                <img src="{{ $item->logo_url }}" alt="{{ $item->title }}"
                                                    class="w-11 h-11 rounded-xl object-cover border border-slate-200 bg-white shrink-0">
                                            @else
                                                <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-indigo-500 to-sky-500 text-white font-extrabold text-sm flex items-center justify-center shrink-0">
                                                    {{ strtoupper(substr($item->short_name ?: $item->title, 0, 2)) }}
                                                </div>
                                            @endif
                                            <div class="min-w-0">
                                                <a href="{{ route('admin.innovations.show', $item) }}"
                                                    class="font-bold text-sm text-slate-900 hover:text-indigo-600 leading-snug block">
                                                    {{ $item->title }}
                                                </a>
                                                <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                                    <span class="text-[11px] font-mono text-slate-400">/{{ $item->slug }}</span>
                                                    @if($item->is_featured)
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                                            ⭐ Unggulan
                                                        </span>
                                                    @endif
                                                    @if($item->show_issues_publicly)
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                                            Permasalahan Publik
                                                        </span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap space-y-1.5">
                                        <div>
                                            @if($item->innovation_type)
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                    {{ $item->innovation_type }}
                                                </span>
                                            @else
                                                <span class="text-slate-400 italic">Belum diisi</span>
                                            @endif
                                        </div>
                                        <div>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $item->operational_status_badge_class }}">
                                                {{ $item->operational_status_label }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <div class="font-semibold text-slate-800">{{ $item->launch_date_display }}</div>
                                        @if($item->launch_date)
                                            <div class="text-[10px] text-slate-400 font-mono mt-0.5">{{ $item->launch_date }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4">
                                        <div class="font-semibold text-slate-800">{{ $item->pic_name ?: '-' }}</div>
                                        @if($item->subUnit)
                                            <div class="text-[11px] text-slate-500">{{ $item->subUnit->name }}</div>
                                        @elseif($item->unit)
                                            <div class="text-[11px] text-slate-500">{{ $item->unit->name }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <div class="flex flex-col gap-1 text-[11px] text-slate-600">
                                            <span>🖼️ {{ $item->media_count + ($item->logo_path ? 1 : 0) + ($item->banner_path ? 1 : 0) }} gambar</span>
                                            <span>🤝 {{ $item->collaborations_count }} kerjasama</span>
                                            <span>📄 {{ $item->documents_count }} PDF</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-4 text-center whitespace-nowrap">
                                        <div class="flex flex-col items-center gap-1.5">
                                            <form method="POST" action="{{ route('admin.innovations.toggle-publish', $item) }}">
                                                @csrf
                                                <button type="submit"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold border transition cursor-pointer {{ $item->is_published ? 'bg-emerald-50 text-emerald-700 border-emerald-300 hover:bg-emerald-100' : 'bg-slate-100 text-slate-600 border-slate-300 hover:bg-slate-200' }}"
                                                    title="Klik untuk beralih status publikasi ke website publik">
                                                    <span>{{ $item->is_published ? '🌐 Terpublikasi' : '🔒 Draft' }}</span>
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.innovations.toggle-featured', $item) }}">
                                                @csrf
                                                <button type="submit"
                                                    class="text-[10px] font-semibold {{ $item->is_featured ? 'text-amber-600 hover:text-amber-800' : 'text-slate-400 hover:text-amber-600' }} cursor-pointer">
                                                    {{ $item->is_featured ? '★ Lepas Unggulan' : '☆ Jadikan Unggulan' }}
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <a href="{{ route('admin.innovations.show', $item) }}"
                                                class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[11px] transition">
                                                Detail
                                            </a>
                                            <a href="{{ route('admin.innovations.edit', $item) }}"
                                                class="px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold text-[11px] transition">
                                                Edit
                                            </a>
                                            <form method="POST" action="{{ route('admin.innovations.destroy', $item) }}"
                                                onsubmit="return confirm('Hapus inovasi &quot;{{ addslashes($item->title) }}&quot; beserta seluruh gambar & berkas PDF terkait?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold text-[11px] transition cursor-pointer">
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-6 py-12 text-center text-slate-500">
                                        <div class="text-3xl mb-2">{{ $menuIcon }}</div>
                                        <div class="font-bold text-slate-700">Belum ada data {{ $featureName }} yang cocok.</div>
                                        <p class="text-xs text-slate-400 mt-1">Klik tombol "Tambah Inovasi" atau sesuaikan filter pencarian.</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($innovations->hasPages())
                    <div class="px-5 py-4 border-t border-gray-100 bg-slate-50/40">
                        {{ $innovations->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
