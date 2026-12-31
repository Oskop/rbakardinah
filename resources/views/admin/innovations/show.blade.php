<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-bold text-xl text-gray-800 leading-tight">{{ $innovation->title }}</h2>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $innovation->is_published ? 'bg-emerald-50 text-emerald-700 border-emerald-300' : 'bg-slate-100 text-slate-600 border-slate-300' }}">
                        {{ $innovation->is_published ? '🌐 Terpublikasi' : '🔒 Draft (Internal)' }}
                    </span>
                    @if($innovation->is_featured)
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                            ⭐ Unggulan
                        </span>
                    @endif
                </div>
                <p class="text-xs text-gray-500 mt-1 font-mono">Slug: /inovasi/{{ $innovation->slug }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($innovation->is_published)
                    <a href="{{ route('innovations.public.show', $innovation->slug) }}" target="_blank"
                        class="inline-flex items-center gap-1.5 px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-xs transition">
                        <span>🌐 Buka Halaman Publik</span>
                    </a>
                @endif
                <form method="POST" action="{{ route('admin.innovations.toggle-publish', $innovation) }}">
                    @csrf
                    <button type="submit"
                        class="px-3 py-2 rounded-xl text-xs font-bold border transition cursor-pointer {{ $innovation->is_published ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-300' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border-emerald-300' }}">
                        {{ $innovation->is_published ? '🔒 Tarik ke Draft' : '🌐 Publikasikan Sekarang' }}
                    </button>
                </form>
                <a href="{{ route('admin.innovations.edit', $innovation) }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-xs transition">
                    <span>✏️ Edit Inovasi</span>
                </a>
                <a href="{{ route('admin.innovations.index') }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 rounded-xl text-xs font-bold transition">
                    <span>← Kembali</span>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @if(session('success'))
                <div x-data="{ show: true }" x-show="show"
                    class="bg-emerald-50 border border-emerald-300 text-emerald-800 px-4 py-3 rounded-xl text-sm font-semibold shadow-xs flex items-center justify-between">
                    <span>✅ {{ session('success') }}</span>
                    <button type="button" @click="show = false" class="text-emerald-500 hover:text-emerald-800 font-bold">&times;</button>
                </div>
            @endif

            <!-- Banner & Ringkasan -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                @if($innovation->banner_url)
                    <div class="h-56 w-full bg-slate-100 overflow-hidden">
                        <img src="{{ $innovation->banner_url }}" alt="Banner {{ $innovation->title }}" class="w-full h-full object-cover">
                    </div>
                @endif
                <div class="p-6 space-y-5">
                    <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                        @if($innovation->logo_url)
                            <img src="{{ $innovation->logo_url }}" alt="Logo {{ $innovation->title }}"
                                class="w-16 h-16 rounded-2xl object-cover border border-slate-200 bg-white shrink-0">
                        @else
                            <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-indigo-500 to-sky-500 text-white font-extrabold text-xl flex items-center justify-center shrink-0">
                                {{ strtoupper(substr($innovation->short_name ?: $innovation->title, 0, 2)) }}
                            </div>
                        @endif
                        <div class="space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                @if($innovation->innovation_type)
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                        {{ $innovation->innovation_type }}
                                    </span>
                                @endif
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $innovation->operational_status_badge_class }}">
                                    {{ $innovation->operational_status_label }}
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                    📅 Launching: {{ $innovation->launch_date_display }}
                                    @if($innovation->launch_date)
                                        <span class="font-mono text-[10px] text-slate-400">({{ $innovation->launch_date }})</span>
                                    @endif
                                </span>
                            </div>
                            <div class="text-xs text-slate-600 flex flex-wrap gap-x-4 gap-y-1">
                                <span><strong>PIC:</strong> {{ $innovation->pic_name ?: '-' }}</span>
                                @if($innovation->unit)
                                    <span><strong>Unit:</strong> {{ $innovation->unit->name }}</span>
                                @endif
                                @if($innovation->subUnit)
                                    <span><strong>Sub-Unit:</strong> {{ $innovation->subUnit->name }}</span>
                                @endif
                                @if($innovation->external_url)
                                    <a href="{{ $innovation->external_url }}" target="_blank" class="text-indigo-600 hover:underline font-semibold">
                                        🔗 {{ $innovation->external_url }}
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>

                    @if($innovation->summary)
                        <div class="p-4 rounded-xl bg-indigo-50/50 border border-indigo-100 text-xs text-indigo-950">
                            <div class="font-bold uppercase text-[10px] tracking-wider text-indigo-700 mb-1">Ringkasan Publik</div>
                            {{ $innovation->summary }}
                        </div>
                    @endif

                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5">Penjelasan Inovasi</h3>
                        <div class="text-sm text-slate-700 leading-relaxed whitespace-pre-line">
                            {{ $innovation->description ?: 'Belum ada penjelasan inovasi.' }}
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2">
                        <div class="p-4 rounded-xl border border-rose-200 bg-rose-50/40">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="text-xs font-bold text-rose-900">Permasalahan / Kendala</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $innovation->show_issues_publicly ? 'bg-rose-200 text-rose-900' : 'bg-slate-200 text-slate-700' }}">
                                    {{ $innovation->show_issues_publicly ? 'Tampil di Publik' : 'Privat (Internal Saja)' }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-700 whitespace-pre-line">{{ $innovation->issues ?: 'Tidak ada catatan permasalahan.' }}</p>
                        </div>
                        <div class="p-4 rounded-xl border border-slate-200 bg-slate-50">
                            <div class="text-xs font-bold text-slate-800 mb-1.5">Catatan Tambahan</div>
                            <p class="text-xs text-slate-700 whitespace-pre-line">{{ $innovation->notes ?: 'Tidak ada catatan tambahan.' }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Galeri Media -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
                <h3 class="text-sm font-bold text-slate-800">🖼️ Galeri Media Gambar ({{ $innovation->media->count() }})</h3>
                @if($innovation->media->isEmpty())
                    <p class="text-xs text-slate-400 italic">Belum ada gambar galeri tambahan.</p>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                        @foreach($innovation->media as $media)
                            <div class="rounded-2xl border border-slate-200 overflow-hidden bg-slate-50">
                                <a href="{{ $media->url }}" target="_blank">
                                    <img src="{{ $media->url }}" alt="{{ $media->alt_text ?: $media->caption }}"
                                        class="w-full h-44 object-cover hover:opacity-95 transition">
                                </a>
                                <div class="p-3 space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[10px] font-bold uppercase text-indigo-700">{{ $media->media_role_label }}</span>
                                        <span class="text-[10px] px-1.5 py-0.5 rounded-full font-bold {{ $media->is_public ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                            {{ $media->is_public ? 'Publik' : 'Privat' }}
                                        </span>
                                    </div>
                                    <div class="text-xs text-slate-700">{{ $media->caption ?: $media->original_filename }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Kerjasama / Integrasi -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
                <h3 class="text-sm font-bold text-slate-800">🤝 Kerjasama / Integrasi ({{ $innovation->collaborations->count() }})</h3>
                @if($innovation->collaborations->isEmpty())
                    <p class="text-xs text-slate-400 italic">Tidak ada kerjasama / integrasi sistem eksternal tercatat.</p>
                @else
                    <div class="space-y-3">
                        @foreach($innovation->collaborations as $idx => $collab)
                            <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/50 space-y-2">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span class="w-6 h-6 rounded-full bg-indigo-100 text-indigo-700 font-bold text-xs flex items-center justify-center">{{ $idx + 1 }}</span>
                                        <span class="font-bold text-sm text-slate-900">{{ $collab->title }}</span>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                            {{ $collab->collaboration_type_label }}
                                        </span>
                                        @if($collab->partner_name)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-white text-slate-700 border border-slate-200">
                                                Mitra: {{ $collab->partner_name }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                                @if($collab->description)
                                    <p class="text-xs text-slate-600 pl-8">{{ $collab->description }}</p>
                                @endif
                                @if($collab->documents->isNotEmpty())
                                    <div class="pl-8 pt-1 flex flex-wrap gap-2">
                                        @foreach($collab->documents as $doc)
                                            <a href="{{ route('admin.innovations.documents.download', [$innovation, $doc, 'inline' => 1]) }}" target="_blank"
                                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white hover:bg-indigo-50 border border-slate-200 text-xs font-semibold text-indigo-700 transition">
                                                <span>📄</span>
                                                <span>{{ $doc->title }}</span>
                                                <span class="text-[10px] px-1.5 rounded-full {{ $doc->is_public ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                                                    {{ $doc->is_public ? 'Publik' : 'Privat' }}
                                                </span>
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Pustaka Dokumen PDF -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
                <h3 class="text-sm font-bold text-slate-800">📄 Pustaka Dokumen PDF ({{ $innovation->documents->count() }})</h3>
                @if($innovation->documents->isEmpty())
                    <p class="text-xs text-slate-400 italic">Belum ada dokumen PDF yang diunggah untuk inovasi ini.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-xs text-left">
                            <thead class="bg-slate-50 text-slate-600 uppercase text-[10px] font-bold">
                                <tr>
                                    <th class="px-4 py-3">Judul & Nama File</th>
                                    <th class="px-4 py-3">No. / Tanggal</th>
                                    <th class="px-4 py-3">Digunakan oleh Kerjasama</th>
                                    <th class="px-4 py-3 text-center">Visibilitas</th>
                                    <th class="px-4 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($innovation->documents as $doc)
                                    <tr>
                                        <td class="px-4 py-3">
                                            <div class="font-bold text-slate-900">{{ $doc->title }}</div>
                                            <div class="text-[11px] text-slate-400">{{ $doc->original_filename }} ({{ $doc->formatted_size }})</div>
                                        </td>
                                        <td class="px-4 py-3 text-slate-600">
                                            <div>{{ $doc->document_number ?: '-' }}</div>
                                            <div class="text-[11px] text-slate-400">{{ $doc->document_date?->format('d/m/Y') ?: '' }}</div>
                                        </td>
                                        <td class="px-4 py-3">
                                            @if($doc->collaborations->isEmpty())
                                                <span class="text-slate-400 italic">Dokumen umum inovasi</span>
                                            @else
                                                <div class="flex flex-wrap gap-1">
                                                    @foreach($doc->collaborations as $c)
                                                        <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 text-[10px] font-semibold border border-indigo-100">
                                                            {{ $c->title }}
                                                        </span>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $doc->is_public ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                                {{ $doc->is_public ? '🌐 Publik' : '🔒 Privat' }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">
                                            <a href="{{ route('admin.innovations.documents.download', [$innovation, $doc, 'inline' => 1]) }}" target="_blank"
                                                class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[11px]">
                                                Pratinjau
                                            </a>
                                            <a href="{{ route('admin.innovations.documents.download', [$innovation, $doc]) }}"
                                                class="px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold text-[11px] ml-1">
                                                Unduh
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
