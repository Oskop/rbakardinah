<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $innovation->title }} — {{ $publicTitle }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 antialiased font-sans" x-data="{ lightboxUrl: null, lightboxCaption: '' }">
    <!-- Header -->
    <header class="bg-white/90 backdrop-blur border-b border-slate-200 sticky top-0 z-40">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('innovations.public.index') }}" class="flex items-center gap-2.5 text-xs font-bold text-slate-700 hover:text-indigo-600 transition">
                <span>←</span>
                <span>Kembali ke {{ $featureName }}</span>
            </a>
            <div class="flex items-center gap-3 text-xs font-bold">
                @auth
                    @if(Auth::user()->hasMenuPermission('innovations_manage'))
                        <a href="{{ route('admin.innovations.edit', $innovation) }}"
                            class="px-3 py-1.5 rounded-xl bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200 transition">
                            ✏️ Edit Inovasi
                        </a>
                    @endif
                @endauth
            </div>
        </div>
    </header>

    <main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">
        <!-- Hero Card -->
        <article class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
            @if($innovation->banner_url)
                <div class="h-64 sm:h-80 w-full bg-slate-100 overflow-hidden">
                    <img src="{{ $innovation->banner_url }}" alt="Banner {{ $innovation->title }}" class="w-full h-full object-cover">
                </div>
            @endif

            <div class="p-6 sm:p-8 space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-start gap-5">
                    @if($innovation->logo_url)
                        <img src="{{ $innovation->logo_url }}" alt="Logo {{ $innovation->short_name ?: $innovation->title }}"
                            class="w-20 h-20 rounded-2xl object-cover border border-slate-200 bg-white shadow-sm shrink-0">
                    @else
                        <div class="w-20 h-20 rounded-2xl bg-gradient-to-br from-indigo-600 to-emerald-500 text-white font-extrabold text-2xl flex items-center justify-center shadow-sm shrink-0">
                            {{ strtoupper(substr($innovation->short_name ?: $innovation->title, 0, 2)) }}
                        </div>
                    @endif

                    <div class="flex-1 space-y-3">
                        <div class="flex flex-wrap items-center gap-2">
                            @if($innovation->is_featured)
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-amber-100 text-amber-800 border border-amber-200">
                                    ⭐ Unggulan
                                </span>
                            @endif
                            @if($innovation->innovation_type)
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                    {{ $innovation->innovation_type }}
                                </span>
                            @endif
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $innovation->operational_status_badge_class }}">
                                {{ $innovation->operational_status_label }}
                            </span>
                        </div>

                        <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 leading-tight">
                            {{ $innovation->title }}
                        </h1>

                        <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-slate-600">
                            @if($innovation->launch_date)
                                <span>📅 <strong>Diluncurkan:</strong> {{ $innovation->launch_date_display }}</span>
                            @endif
                            @if($innovation->pic_name)
                                <span>👤 <strong>Penanggung Jawab (PIC):</strong> {{ $innovation->pic_name }}</span>
                            @endif
                            @if($innovation->subUnit)
                                <span>🏛️ {{ $innovation->subUnit->name }}</span>
                            @elseif($innovation->unit)
                                <span>🏢 {{ $innovation->unit->name }}</span>
                            @endif
                        </div>

                        @if($innovation->external_url)
                            <div class="pt-1">
                                <a href="{{ $innovation->external_url }}" target="_blank" rel="noopener noreferrer"
                                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition">
                                    <span>🔗 Kunjungi Aplikasi / Layanan</span>
                                </a>
                            </div>
                        @endif
                    </div>
                </div>

                @if($innovation->summary)
                    <div class="p-4 rounded-2xl bg-indigo-50/60 border border-indigo-100 text-sm text-indigo-950 font-medium leading-relaxed">
                        {{ $innovation->summary }}
                    </div>
                @endif

                <div class="space-y-2">
                    <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-500">Tentang Inovasi</h2>
                    <div class="text-sm sm:text-base text-slate-700 leading-relaxed whitespace-pre-line">
                        {{ $innovation->description ?: 'Informasi deskripsi inovasi sedang dilengkapi.' }}
                    </div>
                </div>

                @if($innovation->notes)
                    <div class="p-4 rounded-2xl bg-amber-50/70 border border-amber-200 text-xs sm:text-sm text-amber-950">
                        <div class="font-bold mb-1">ℹ️ Informasi Layanan</div>
                        <p class="whitespace-pre-line">{{ $innovation->notes }}</p>
                    </div>
                @endif

                @if($innovation->show_issues_publicly && !empty($innovation->issues))
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 text-xs sm:text-sm text-slate-700">
                        <div class="font-bold text-slate-900 mb-1">Tantangan & Evaluasi Berjalan</div>
                        <p class="whitespace-pre-line">{{ $innovation->issues }}</p>
                    </div>
                @endif
            </div>
        </article>

        <!-- Galeri Media Publik -->
        @if($innovation->publicMedia->isNotEmpty())
            <section class="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-4">
                <h2 class="text-base font-extrabold text-slate-900">🖼️ Galeri & Tangkapan Layar</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach($innovation->publicMedia as $media)
                        <button type="button"
                            @click="lightboxUrl = @js($media->url); lightboxCaption = @js($media->caption ?: $innovation->title)"
                            class="group text-left rounded-2xl border border-slate-200 overflow-hidden bg-slate-50 hover:shadow-md transition cursor-pointer">
                            <div class="h-48 overflow-hidden">
                                <img src="{{ $media->url }}" alt="{{ $media->alt_text ?: ($media->caption ?: $innovation->title) }}"
                                    class="w-full h-full object-cover group-hover:scale-105 transition duration-300">
                            </div>
                            @if($media->caption)
                                <div class="p-3 text-xs text-slate-600">{{ $media->caption }}</div>
                            @endif
                        </button>
                    @endforeach
                </div>
            </section>
        @endif

        <!-- Kerjasama / Integrasi -->
        @if($innovation->collaborations->isNotEmpty())
            <section class="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-4">
                <h2 class="text-base font-extrabold text-slate-900">🤝 Kerjasama & Integrasi Sistem</h2>
                <div class="space-y-3">
                    @foreach($innovation->collaborations as $idx => $collab)
                        <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/50 space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2.5">
                                    <span class="w-6 h-6 rounded-full bg-indigo-100 text-indigo-700 font-extrabold text-xs flex items-center justify-center">{{ $idx + 1 }}</span>
                                    <span class="font-bold text-sm text-slate-900">{{ $collab->title }}</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                        {{ $collab->collaboration_type_label }}
                                    </span>
                                    @if($collab->partner_name)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-white text-slate-600 border border-slate-200">
                                            {{ $collab->partner_name }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                            @if($collab->description)
                                <p class="text-xs text-slate-600 pl-8">{{ $collab->description }}</p>
                            @endif
                            @if($collab->publicDocuments->isNotEmpty())
                                <div class="pl-8 pt-1 flex flex-wrap gap-2">
                                    @foreach($collab->publicDocuments as $doc)
                                        <a href="{{ route('innovations.public.documents.download', [$innovation->slug, $doc]) }}"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white hover:bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-bold transition">
                                            <span>📄</span>
                                            <span>{{ $doc->title }}</span>
                                            <span class="text-[10px] text-slate-400">({{ $doc->formatted_size }})</span>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <!-- Dokumen Publik -->
        @if($innovation->publicDocuments->isNotEmpty())
            <section class="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-4">
                <h2 class="text-base font-extrabold text-slate-900">📄 Dokumen Publik Terkait</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @foreach($innovation->publicDocuments as $doc)
                        <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/50 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-bold text-xs text-slate-900 truncate">{{ $doc->title }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    {{ $doc->document_number ? $doc->document_number . ' • ' : '' }}{{ $doc->formatted_size }}
                                </div>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <a href="{{ route('innovations.public.documents.download', [$innovation->slug, $doc, 'inline' => 1]) }}" target="_blank"
                                    class="px-2.5 py-1.5 rounded-lg bg-white hover:bg-slate-100 border border-slate-300 text-[11px] font-bold text-slate-700">
                                    Lihat
                                </a>
                                <a href="{{ route('innovations.public.documents.download', [$innovation->slug, $doc]) }}"
                                    class="px-2.5 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-bold">
                                    Unduh PDF
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <!-- Inovasi Terkait -->
        @if($related->isNotEmpty())
            <section class="space-y-4">
                <h2 class="text-base font-extrabold text-slate-900">Inovasi Lainnya</h2>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    @foreach($related as $rel)
                        <a href="{{ route('innovations.public.show', $rel->slug) }}"
                            class="p-4 rounded-2xl bg-white border border-slate-200 hover:border-indigo-300 hover:shadow-md transition space-y-2">
                            <div class="text-xs font-extrabold text-slate-900 line-clamp-2">{{ $rel->title }}</div>
                            <p class="text-[11px] text-slate-500 line-clamp-2">{{ $rel->excerpt }}</p>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    </main>

    <!-- Lightbox Modal -->
    <div x-show="lightboxUrl" x-cloak @click.self="lightboxUrl = null" @keydown.escape.window="lightboxUrl = null"
        class="fixed inset-0 z-50 bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="max-w-4xl w-full bg-white rounded-2xl overflow-hidden shadow-2xl">
            <div class="flex items-center justify-between px-4 py-3 border-b border-slate-200">
                <span class="text-xs font-bold text-slate-800" x-text="lightboxCaption"></span>
                <button type="button" @click="lightboxUrl = null" class="text-slate-500 hover:text-slate-900 font-bold text-lg leading-none cursor-pointer">&times;</button>
            </div>
            <div class="bg-slate-900 flex items-center justify-center max-h-[80vh]">
                <img :src="lightboxUrl" :alt="lightboxCaption" class="max-h-[80vh] w-auto object-contain">
            </div>
        </div>
    </div>
</body>
</html>
