<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $publicTitle }} — RSUD Kardinah Kota Tegal</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 antialiased font-sans">
    <!-- Top Navigation -->
    <header class="bg-white/90 backdrop-blur border-b border-slate-200 sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('innovations.public.index') }}" class="flex items-center gap-3">
                <img src="{{ asset('images/LogoSipakar.png') }}" alt="RSUD Kardinah" class="h-9 w-auto object-contain">
                <div>
                    <div class="text-sm font-extrabold text-slate-900 leading-tight">{{ $menuIcon }} {{ $featureName }}</div>
                    <div class="text-[11px] text-slate-500">RSUD Kardinah Kota Tegal</div>
                </div>
            </a>

            <div class="flex items-center gap-3 sm:gap-5 text-xs font-bold">
                <a href="{{ url('/') }}" class="text-slate-600 hover:text-indigo-600 transition">Beranda</a>
                <a href="{{ route('documentation.index') }}" class="hidden sm:inline text-slate-600 hover:text-indigo-600 transition">Dokumentasi</a>
                @auth
                    @if(Auth::user()->hasMenuPermission('innovations_manage'))
                        <a href="{{ route('admin.innovations.index') }}"
                            class="px-3.5 py-2 rounded-xl bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200 transition">
                            Kelola {{ $featureName }}
                        </a>
                    @else
                        <a href="{{ route('dashboard') }}"
                            class="px-3.5 py-2 rounded-xl bg-slate-900 text-white hover:bg-slate-800 transition">
                            Dashboard
                        </a>
                    @endif
                @else
                    <a href="{{ route('login') }}"
                        class="px-3.5 py-2 rounded-xl bg-indigo-600 text-white hover:bg-indigo-700 shadow-sm transition">
                        Masuk Internal
                    </a>
                @endauth
            </div>
        </div>
    </header>

    <!-- Hero -->
    <section class="bg-gradient-to-br from-indigo-900 via-indigo-800 to-emerald-800 text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 sm:py-16">
            <div class="max-w-3xl space-y-4">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/15 text-xs font-bold backdrop-blur">
                    <span>{{ $menuIcon }}</span>
                    <span>Inovasi Pelayanan Publik & Transformasi Digital</span>
                </span>
                <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight leading-tight">
                    {{ $publicTitle }}
                </h1>
                @if($publicSubtitle)
                    <p class="text-sm sm:text-base text-indigo-100 leading-relaxed">
                        {{ $publicSubtitle }}
                    </p>
                @endif
            </div>

            <div class="mt-8 grid grid-cols-2 sm:grid-cols-4 gap-3 max-w-3xl">
                <div class="rounded-2xl bg-white/10 backdrop-blur border border-white/15 px-4 py-3">
                    <div class="text-2xl font-extrabold">{{ $stats['total_published'] }}</div>
                    <div class="text-[11px] text-indigo-100">Inovasi Dipublikasikan</div>
                </div>
                <div class="rounded-2xl bg-white/10 backdrop-blur border border-white/15 px-4 py-3">
                    <div class="text-2xl font-extrabold">{{ $stats['aplikasi'] }}</div>
                    <div class="text-[11px] text-indigo-100">Aplikasi Digital</div>
                </div>
                <div class="rounded-2xl bg-white/10 backdrop-blur border border-white/15 px-4 py-3">
                    <div class="text-2xl font-extrabold">{{ $stats['tata_kelola'] }}</div>
                    <div class="text-[11px] text-indigo-100">Tata Kelola</div>
                </div>
                <div class="rounded-2xl bg-white/10 backdrop-blur border border-white/15 px-4 py-3">
                    <div class="text-2xl font-extrabold">{{ $stats['featured'] }}</div>
                    <div class="text-[11px] text-indigo-100">Inovasi Unggulan</div>
                </div>
            </div>
        </div>
    </section>

    <!-- Filter & Catalog -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-8">
        <form method="GET" action="{{ route('innovations.public.index') }}"
            class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Inovasi</label>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama inovasi, layanan, atau PIC..."
                    class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Bentuk Inovasi</label>
                <select name="type" class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Semua Bentuk</option>
                    @foreach($types as $typeKey => $typeLabel)
                        <option value="{{ $typeKey }}" {{ request('type') === $typeKey ? 'selected' : '' }}>{{ $typeLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Tahun Launching</label>
                <select name="year" class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Semua Tahun</option>
                    @foreach($availableYears as $yr)
                        <option value="{{ $yr }}" {{ (string) request('year') === (string) $yr ? 'selected' : '' }}>{{ $yr }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-center gap-2">
                <button type="submit"
                    class="flex-1 px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition cursor-pointer">
                    Terapkan
                </button>
                @if(request()->hasAny(['q', 'type', 'year', 'featured']))
                    <a href="{{ route('innovations.public.index') }}"
                        class="px-3 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition">
                        Reset
                    </a>
                @endif
            </div>
        </form>

        @if($innovations->isEmpty())
            <div class="bg-white rounded-3xl border border-slate-200 p-14 text-center space-y-3">
                <div class="text-4xl">{{ $menuIcon }}</div>
                <h2 class="text-lg font-bold text-slate-800">Belum ada inovasi yang ditampilkan</h2>
                <p class="text-xs text-slate-500 max-w-md mx-auto">
                    Belum ada data inovasi terpublikasi yang sesuai dengan kriteria pencarian Anda saat ini.
                </p>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                @foreach($innovations as $item)
                    <article class="bg-white rounded-3xl border border-slate-200 shadow-sm hover:shadow-lg transition-all overflow-hidden flex flex-col">
                        <!-- Card Media Top -->
                        <div class="relative h-44 bg-gradient-to-br from-indigo-600/90 via-indigo-500 to-emerald-500 overflow-hidden">
                            @if($item->banner_url)
                                <img src="{{ $item->banner_url }}" alt="{{ $item->title }}"
                                    class="w-full h-full object-cover">
                                <div class="absolute inset-0 bg-gradient-to-t from-slate-900/60 via-transparent to-transparent"></div>
                            @endif

                            @if($item->is_featured)
                                <span class="absolute top-3 right-3 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-amber-400 text-amber-950 shadow">
                                    ⭐ Unggulan
                                </span>
                            @endif

                            <div class="absolute bottom-3 left-4 flex items-center gap-3">
                                @if($item->logo_url)
                                    <img src="{{ $item->logo_url }}" alt="Logo {{ $item->short_name ?: $item->title }}"
                                        class="w-12 h-12 rounded-2xl object-cover bg-white border-2 border-white shadow-md">
                                @else
                                    <div class="w-12 h-12 rounded-2xl bg-white/95 text-indigo-700 font-extrabold text-sm flex items-center justify-center shadow-md">
                                        {{ strtoupper(substr($item->short_name ?: $item->title, 0, 2)) }}
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Card Content -->
                        <div class="p-5 flex-1 flex flex-col justify-between space-y-4">
                            <div class="space-y-2.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if($item->innovation_type)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                            {{ $item->innovation_type }}
                                        </span>
                                    @endif
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $item->operational_status_badge_class }}">
                                        {{ $item->operational_status_label }}
                                    </span>
                                    @if($item->launch_date)
                                        <span class="text-[11px] font-semibold text-slate-500 ml-auto">
                                            📅 {{ $item->launch_date_display }}
                                        </span>
                                    @endif
                                </div>

                                <h2 class="text-base font-extrabold text-slate-900 leading-snug line-clamp-2">
                                    <a href="{{ route('innovations.public.show', $item->slug) }}" class="hover:text-indigo-600 transition">
                                        {{ $item->title }}
                                    </a>
                                </h2>

                                <p class="text-xs text-slate-600 leading-relaxed line-clamp-3">
                                    {{ $item->excerpt }}
                                </p>
                            </div>

                            <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-500">
                                <div class="flex items-center gap-3">
                                    @if($item->pic_name)
                                        <span>👤 {{ $item->pic_name }}</span>
                                    @endif
                                    @if($item->collaborations_count > 0)
                                        <span>🤝 {{ $item->collaborations_count }}</span>
                                    @endif
                                    @if($item->public_documents_count > 0)
                                        <span>📄 {{ $item->public_documents_count }} PDF</span>
                                    @endif
                                </div>
                                <a href="{{ route('innovations.public.show', $item->slug) }}"
                                    class="font-extrabold text-indigo-600 hover:text-indigo-800 inline-flex items-center gap-1">
                                    <span>Detail</span>
                                    <span>→</span>
                                </a>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>

            @if($innovations->hasPages())
                <div class="pt-4">
                    {{ $innovations->links() }}
                </div>
            @endif
        @endif
    </main>

    <footer class="border-t border-slate-200 bg-white mt-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-slate-500">
            <div>&copy; {{ date('Y') }} RSUD Kardinah Kota Tegal — {{ $featureName }}.</div>
            <div class="flex items-center gap-4">
                <a href="{{ route('api.documentation') }}" class="hover:text-indigo-600">REST API</a>
                <a href="{{ route('documentation.index') }}" class="hover:text-indigo-600">Dokumentasi</a>
            </div>
        </div>
    </footer>
</body>
</html>
