@php
    $initialLaunchDate = (string) old('launch_date', $innovation->launch_date ?? '');
    $initialExistingDocs = $innovation->exists
        ? $innovation->documents->map(fn($d) => [
            'id' => $d->id,
            'title' => old("existing_documents.{$d->id}.title", $d->title),
            'document_number' => old("existing_documents.{$d->id}.document_number", $d->document_number ?? ''),
            'document_date' => old("existing_documents.{$d->id}.document_date", $d->document_date?->format('Y-m-d') ?? ''),
            'original_filename' => $d->original_filename,
            'formatted_size' => $d->formatted_size,
            'is_public' => (bool) old("existing_documents.{$d->id}.is_public", $d->is_public),
            'download_url' => route('admin.innovations.documents.download', [$innovation, $d]),
            'preview_url' => route('admin.innovations.documents.download', [$innovation, $d, 'inline' => 1]),
            '_delete' => false,
        ])->values()->all()
        : [];

    $oldCollabs = old('collaborations');
    if (is_array($oldCollabs)) {
        $initialCollaborations = collect($oldCollabs)->values()->map(fn($c, $i) => [
            '_uid' => 'c_' . $i . '_' . ($c['id'] ?? 'new'),
            'id' => $c['id'] ?? null,
            'collaboration_type' => $c['collaboration_type'] ?? 'integrasi',
            'title' => $c['title'] ?? '',
            'partner_name' => $c['partner_name'] ?? '',
            'description' => $c['description'] ?? '',
            'document_ids' => array_map('intval', (array) ($c['document_ids'] ?? [])),
            'new_document_indices' => [],
        ])->all();
    } elseif ($innovation->exists) {
        $initialCollaborations = $innovation->collaborations->values()->map(fn($c, $i) => [
            '_uid' => 'c_' . $i . '_' . $c->id,
            'id' => $c->id,
            'collaboration_type' => $c->collaboration_type ?: 'integrasi',
            'title' => $c->title,
            'partner_name' => $c->partner_name ?? '',
            'description' => $c->description ?? '',
            'document_ids' => $c->documents->pluck('id')->map(fn($id) => (int) $id)->values()->all(),
            'new_document_indices' => [],
        ])->all();
    } else {
        $initialCollaborations = [];
    }
@endphp

@if($errors->any())
    <div class="bg-rose-50 border border-rose-300 text-rose-800 px-5 py-4 rounded-2xl text-xs space-y-1.5 shadow-xs">
        <div class="font-bold text-sm flex items-center gap-2">
            <span>⚠️</span>
            <span>Terdapat kesalahan pada isian formulir:</span>
        </div>
        <ul class="list-disc list-inside space-y-0.5">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div x-data="innovationFormManager({
    initialLaunchDate: @js($initialLaunchDate),
    existingDocs: @js($initialExistingDocs),
    collaborations: @js($initialCollaborations),
})" class="space-y-6">

    <!-- 1. IDENTITAS & DESKRIPSI INOVASI -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-200">
            <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                <span>1️⃣</span>
                <span>Identitas & Deskripsi Inovasi</span>
            </h3>
        </div>
        <div class="p-6 space-y-5">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <div class="lg:col-span-2">
                    <label for="title" class="block text-xs font-bold text-slate-700 mb-1.5">
                        Judul Inovasi <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" id="title" name="title" value="{{ old('title', $innovation->title) }}" required
                        placeholder="Contoh: SIGITA SEHATI (Sistem Digitalisasi Pelayanan Kesehatan Terintegrasi)"
                        class="w-full text-sm rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label for="short_name" class="block text-xs font-bold text-slate-700 mb-1.5">Nama Singkat / Akronim</label>
                    <input type="text" id="short_name" name="short_name" value="{{ old('short_name', $innovation->short_name) }}"
                        placeholder="Contoh: SIGITA SEHATI"
                        class="w-full text-sm rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-5">
                <div>
                    <label for="slug" class="block text-xs font-bold text-slate-700 mb-1.5">Slug URL (Opsional)</label>
                    <input type="text" id="slug" name="slug" value="{{ old('slug', $innovation->slug) }}"
                        placeholder="otomatis-dari-judul"
                        class="w-full text-xs font-mono rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                    <p class="text-[11px] text-slate-400 mt-1">URL: /inovasi/<strong>slug</strong></p>
                </div>
                <div>
                    <label for="innovation_type" class="block text-xs font-bold text-slate-700 mb-1.5">Bentuk Inovasi</label>
                    <select id="innovation_type" name="innovation_type"
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">-- Belum Ditentukan --</option>
                        @foreach($types as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}" {{ old('innovation_type', $innovation->innovation_type) === $typeKey ? 'selected' : '' }}>
                                {{ $typeLabel }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="operational_status" class="block text-xs font-bold text-slate-700 mb-1.5">
                        Status Operasional <span class="text-rose-500">*</span>
                    </label>
                    <select id="operational_status" name="operational_status" required
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                        @foreach($operationalStatuses as $stKey => $stLabel)
                            <option value="{{ $stKey }}" {{ old('operational_status', $innovation->operational_status ?: 'aktif') === $stKey ? 'selected' : '' }}>
                                {{ $stLabel }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="display_order" class="block text-xs font-bold text-slate-700 mb-1.5">Urutan Tampil</label>
                    <input type="number" id="display_order" name="display_order" min="0"
                        value="{{ old('display_order', $innovation->display_order ?? 0) }}"
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                </div>
            </div>

            <!-- Input Tanggal Launching Fleksibel (1 Kolom Tunggal ISO-8601 Parsial) -->
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <label class="block text-xs font-bold text-slate-800">Tanggal Launching (Presisi Fleksibel)</label>
                        <p class="text-[11px] text-slate-500">
                            Pilih presisi sesuai data yang tersedia — disimpan efisien dalam 1 kolom ISO-8601 parsial (<code>YYYY</code> / <code>YYYY-MM</code> / <code>YYYY-MM-DD</code>).
                        </p>
                    </div>
                    <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-[11px] font-mono text-slate-700">
                        <span class="text-slate-400">Nilai tersimpan:</span>
                        <span class="font-bold text-indigo-700" x-text="computedLaunchDate || 'NULL (Belum diketahui)'"></span>
                    </div>
                </div>

                <input type="hidden" name="launch_date" :value="computedLaunchDate">

                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="launchMode = 'none'"
                        :class="launchMode === 'none' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-100'"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer">
                        Belum Diketahui
                    </button>
                    <button type="button" @click="launchMode = 'day'"
                        :class="launchMode === 'day' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-100'"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer">
                        📅 Tanggal Lengkap
                    </button>
                    <button type="button" @click="launchMode = 'month'"
                        :class="launchMode === 'month' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-100'"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer">
                        🗓️ Bulan & Tahun
                    </button>
                    <button type="button" @click="launchMode = 'year'"
                        :class="launchMode === 'year' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-100'"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer">
                        📆 Tahun Saja
                    </button>
                </div>

                <div x-show="launchMode === 'day'" x-cloak class="max-w-xs">
                    <input type="date" x-model="launchDay"
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div x-show="launchMode === 'month'" x-cloak class="max-w-xs">
                    <input type="month" x-model="launchMonth"
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div x-show="launchMode === 'year'" x-cloak class="max-w-xs">
                    <input type="number" min="1900" max="2100" step="1" x-model="launchYear" placeholder="Contoh: 2022"
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                </div>
            </div>

            <div>
                <label for="summary" class="block text-xs font-bold text-slate-700 mb-1.5">
                    Ringkasan Singkat untuk Kartu Website (Opsional)
                </label>
                <textarea id="summary" name="summary" rows="2"
                    placeholder="Ringkasan 1–2 kalimat yang tampil pada kartu katalog publik (jika kosong, otomatis diambil dari penjelasan)."
                    class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">{{ old('summary', $innovation->summary) }}</textarea>
            </div>

            <div>
                <label for="description" class="block text-xs font-bold text-slate-700 mb-1.5">Penjelasan Lengkap Inovasi</label>
                <textarea id="description" name="description" rows="4"
                    placeholder="Jelaskan manfaat, alur layanan, dan dampak inovasi bagi pasien maupun rumah sakit..."
                    class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">{{ old('description', $innovation->description) }}</textarea>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-5">
                <div>
                    <label for="pic_name" class="block text-xs font-bold text-slate-700 mb-1.5">PIC (Teks Bebas / Tim)</label>
                    <input type="text" id="pic_name" name="pic_name" value="{{ old('pic_name', $innovation->pic_name) }}"
                        placeholder="Mis: PDE, Keuangan, Tim MTPTRO"
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label for="unit_id" class="block text-xs font-bold text-slate-700 mb-1.5">Unit Induk (Opsional)</label>
                    <select id="unit_id" name="unit_id"
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">-- Tidak Ditautkan --</option>
                        @foreach($units as $unit)
                            <option value="{{ $unit->id }}" {{ (string) old('unit_id', $innovation->unit_id) === (string) $unit->id ? 'selected' : '' }}>
                                {{ $unit->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="sub_unit_id" class="block text-xs font-bold text-slate-700 mb-1.5">Sub-Unit (Opsional)</label>
                    <select id="sub_unit_id" name="sub_unit_id"
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">-- Tidak Ditautkan --</option>
                        @foreach($subUnits as $subUnit)
                            <option value="{{ $subUnit->id }}" {{ (string) old('sub_unit_id', $innovation->sub_unit_id) === (string) $subUnit->id ? 'selected' : '' }}>
                                {{ $subUnit->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="external_url" class="block text-xs font-bold text-slate-700 mb-1.5">Tautan Aplikasi / Layanan</label>
                    <input type="url" id="external_url" name="external_url" value="{{ old('external_url', $innovation->external_url) }}"
                        placeholder="https://..."
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                </div>
            </div>
        </div>
    </div>

    <!-- 2. PUBLIKASI WEBSITE & PRIVASI DATA INTERNAL -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-200">
            <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                <span>2️⃣</span>
                <span>Publikasi Website Publik & Kendali Data Internal</span>
            </h3>
        </div>
        <div class="p-6 space-y-5">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <label class="flex items-start gap-3 p-4 rounded-2xl border border-emerald-200 bg-emerald-50/40 cursor-pointer">
                    <input type="checkbox" name="is_published" value="1"
                        {{ old('is_published', $innovation->is_published) ? 'checked' : '' }}
                        class="mt-0.5 rounded border-emerald-400 text-emerald-600 focus:ring-emerald-500 w-4 h-4">
                    <div class="text-xs">
                        <div class="font-bold text-emerald-950">🌐 Publikasikan ke Website Publik & REST API</div>
                        <p class="text-[11px] text-emerald-800/80 mt-0.5 leading-relaxed">
                            Hanya inovasi yang dicentang di sini yang akan tampil di katalog <code>/inovasi</code> dan API <code>/api/v1/innovations</code>. Jika tidak dicentang, inovasi berstatus <strong>Draft</strong> (hanya internal).
                        </p>
                    </div>
                </label>

                <label class="flex items-start gap-3 p-4 rounded-2xl border border-amber-200 bg-amber-50/40 cursor-pointer">
                    <input type="checkbox" name="is_featured" value="1"
                        {{ old('is_featured', $innovation->is_featured) ? 'checked' : '' }}
                        class="mt-0.5 rounded border-amber-400 text-amber-600 focus:ring-amber-500 w-4 h-4">
                    <div class="text-xs">
                        <div class="font-bold text-amber-950">⭐ Tandai sebagai Inovasi Unggulan</div>
                        <p class="text-[11px] text-amber-800/80 mt-0.5 leading-relaxed">
                            Ditampilkan lebih dahulu dengan lencana Unggulan di halaman katalog publik maupun filter <code>?featured=1</code> pada REST API.
                        </p>
                    </div>
                </label>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div class="space-y-2">
                    <label for="issues" class="block text-xs font-bold text-slate-700">Permasalahan / Kendala</label>
                    <textarea id="issues" name="issues" rows="3"
                        placeholder="Catat kendala implementasi saat ini (default hanya tampil di internal)..."
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">{{ old('issues', $innovation->issues) }}</textarea>
                    <label class="inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer">
                        <input type="checkbox" name="show_issues_publicly" value="1"
                            {{ old('show_issues_publicly', $innovation->show_issues_publicly) ? 'checked' : '' }}
                            class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Tampilkan bagian <strong>Permasalahan</strong> di halaman publik & REST API (default: disembunyikan)</span>
                    </label>
                </div>

                <div>
                    <label for="notes" class="block text-xs font-bold text-slate-700 mb-2">Catatan Tambahan / Info Akses</label>
                    <textarea id="notes" name="notes" rows="4"
                        placeholder="Contoh: Saat ini layanan masih aktif secara manual melalui telepon Duty Manager..."
                        class="w-full text-xs rounded-xl border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">{{ old('notes', $innovation->notes) }}</textarea>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. MEDIA GAMBAR UNTUK WEBSITE PUBLIK -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                    <span>3️⃣</span>
                    <span>Media Gambar untuk Website Publik (Logo, Banner & Galeri)</span>
                </h3>
                <p class="text-[11px] text-slate-500 mt-0.5">Format JPG, PNG, WebP, atau SVG (maks {{ number_format((int) config('innovations.max_image_size_kb', 4096) / 1024, 1) }} MB per berkas).</p>
            </div>
        </div>
        <div class="p-6 space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Logo -->
                <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/50 space-y-3">
                    <label for="logo" class="block text-xs font-bold text-slate-800">Logo / Ikon Inovasi</label>
                    @if($innovation->logo_url)
                        <div class="flex items-center gap-4">
                            <img src="{{ $innovation->logo_url }}" alt="Logo saat ini"
                                class="w-16 h-16 rounded-2xl object-cover border border-slate-200 bg-white">
                            <label class="inline-flex items-center gap-1.5 text-xs text-rose-700 font-semibold cursor-pointer">
                                <input type="checkbox" name="remove_logo" value="1" class="rounded border-rose-300 text-rose-600">
                                <span>Hapus logo saat ini</span>
                            </label>
                        </div>
                    @endif
                    <input type="file" id="logo" name="logo" accept=".jpg,.jpeg,.png,.webp,.svg"
                        class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                </div>

                <!-- Banner -->
                <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/50 space-y-3">
                    <label for="banner" class="block text-xs font-bold text-slate-800">Banner / Gambar Sampul Utama</label>
                    @if($innovation->banner_url)
                        <div class="space-y-2">
                            <img src="{{ $innovation->banner_url }}" alt="Banner saat ini"
                                class="w-full h-28 rounded-xl object-cover border border-slate-200 bg-white">
                            <label class="inline-flex items-center gap-1.5 text-xs text-rose-700 font-semibold cursor-pointer">
                                <input type="checkbox" name="remove_banner" value="1" class="rounded border-rose-300 text-rose-600">
                                <span>Hapus banner saat ini</span>
                            </label>
                        </div>
                    @endif
                    <input type="file" id="banner" name="banner" accept=".jpg,.jpeg,.png,.webp,.svg"
                        class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                </div>
            </div>

            <!-- Galeri Eksisting -->
            @if($innovation->exists && $innovation->media->isNotEmpty())
                <div class="space-y-3">
                    <div class="text-xs font-bold text-slate-700">Galeri Gambar Tersimpan ({{ $innovation->media->count() }})</div>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        @foreach($innovation->media as $m)
                            <div class="p-3 rounded-2xl border border-slate-200 bg-white space-y-2.5">
                                <img src="{{ $m->url }}" alt="{{ $m->alt_text ?: $m->caption }}"
                                    class="w-full h-32 object-cover rounded-xl border border-slate-100">
                                <div class="space-y-2">
                                    <select name="existing_media[{{ $m->id }}][media_role]"
                                        class="w-full text-[11px] rounded-lg border-slate-300">
                                        @foreach($mediaRoles as $rKey => $rLabel)
                                            <option value="{{ $rKey }}" {{ $m->media_role === $rKey ? 'selected' : '' }}>{{ $rLabel }}</option>
                                        @endforeach
                                    </select>
                                    <input type="text" name="existing_media[{{ $m->id }}][caption]" value="{{ $m->caption }}"
                                        placeholder="Keterangan / Caption"
                                        class="w-full text-[11px] rounded-lg border-slate-300">
                                    <input type="text" name="existing_media[{{ $m->id }}][alt_text]" value="{{ $m->alt_text }}"
                                        placeholder="Alt text (aksesibilitas SEO)"
                                        class="w-full text-[11px] rounded-lg border-slate-300">
                                    <div class="flex items-center justify-between pt-1">
                                        <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-700 cursor-pointer">
                                            <input type="checkbox" name="existing_media[{{ $m->id }}][is_public]" value="1"
                                                {{ $m->is_public ? 'checked' : '' }}
                                                class="rounded border-slate-300 text-indigo-600">
                                            <span>Publik</span>
                                        </label>
                                        <label class="inline-flex items-center gap-1 text-[11px] text-rose-700 font-bold cursor-pointer">
                                            <input type="checkbox" name="existing_media[{{ $m->id }}][_delete]" value="1"
                                                class="rounded border-rose-300 text-rose-600">
                                            <span>Hapus</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Tambah Galeri Gambar Baru -->
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <div class="text-xs font-bold text-slate-700">Unggah Gambar Galeri Baru (Screenshot / Dokumentasi / Poster)</div>
                    <button type="button" @click="addNewGallery()"
                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold border border-indigo-200 transition cursor-pointer">
                        <span>+ Tambah Gambar Galeri</span>
                    </button>
                </div>

                <template x-if="newGallery.length === 0">
                    <div class="text-xs text-slate-400 italic p-3 rounded-xl bg-slate-50 border border-dashed border-slate-200">
                        Belum ada gambar galeri baru yang ditambahkan. Klik tombol "+ Tambah Gambar Galeri" bila ingin menambah screenshot atau foto kegiatan.
                    </div>
                </template>

                <div class="space-y-3">
                    <template x-for="(gItem, gIdx) in newGallery" :key="gItem.uid">
                        <div class="p-4 rounded-2xl border border-indigo-100 bg-indigo-50/30 grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                            <div class="md:col-span-4">
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">File Gambar</label>
                                <input type="file" :name="`new_gallery[${gIdx}][file]`" accept=".jpg,.jpeg,.png,.webp,.svg"
                                    class="block w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-white file:text-indigo-700">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">Peran Gambar</label>
                                <select :name="`new_gallery[${gIdx}][media_role]`" x-model="gItem.media_role"
                                    class="w-full text-xs rounded-lg border-slate-300">
                                    @foreach($mediaRoles as $rKey => $rLabel)
                                        <option value="{{ $rKey }}">{{ $rLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="md:col-span-3">
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">Caption</label>
                                <input type="text" :name="`new_gallery[${gIdx}][caption]`" x-model="gItem.caption"
                                    placeholder="Keterangan gambar"
                                    class="w-full text-xs rounded-lg border-slate-300">
                            </div>
                            <div class="md:col-span-2 flex items-center gap-2 pb-1.5">
                                <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 cursor-pointer">
                                    <input type="checkbox" :name="`new_gallery[${gIdx}][is_public]`" value="1" x-model="gItem.is_public"
                                        class="rounded border-slate-300 text-indigo-600">
                                    <span>Publik</span>
                                </label>
                            </div>
                            <div class="md:col-span-1 text-right">
                                <button type="button" @click="removeNewGallery(gIdx)"
                                    class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold cursor-pointer">
                                    ✕
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. PUSTAKA DOKUMEN PDF KERJASAMA / INTEGRASI & PEMETAAN M:N -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-200">
            <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                <span>4️⃣</span>
                <span>Dokumen PDF Kerjasama / Integrasi (Multi-PDF & Berbagi Antar Item M:N)</span>
            </h3>
            <p class="text-[11px] text-slate-500 mt-0.5">
                Unggah berkas PDF satu kali di <strong>Pustaka PDF</strong>, lalu centang PDF mana saja pada setiap baris <strong>Kerjasama / Integrasi</strong> di bawahnya. Satu PDF (mis. PKS BPJS atau Bank Jateng) dapat dipakai untuk beberapa item kerjasama sekaligus tanpa duplikasi berkas. Seluruh PDF disimpan secara <strong>Privat</strong> secara default.
            </p>
        </div>

        <div class="p-6 space-y-8">
            <!-- 4A: PUSTAKA PDF -->
            <div class="space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-indigo-900">A. Pustaka Dokumen PDF Inovasi</h4>
                        <p class="text-[11px] text-slate-500">Format PDF, maks {{ number_format((int) config('innovations.max_pdf_size_kb', 10240) / 1024, 1) }} MB per berkas.</p>
                    </div>
                    <button type="button" @click="addNewDoc()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition cursor-pointer">
                        <span>📄 + Tambah Berkas PDF</span>
                    </button>
                </div>

                <!-- PDF Eksisting -->
                <template x-if="existingDocs.length > 0">
                    <div class="space-y-2.5">
                        <template x-for="(ed, eIdx) in existingDocs" :key="ed.id">
                            <div :class="ed._delete ? 'bg-rose-50/70 border-rose-300 opacity-75' : 'bg-slate-50/70 border-slate-200'"
                                class="p-4 rounded-2xl border space-y-3 transition">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 text-xs">
                                        <span class="px-2 py-0.5 rounded-md bg-rose-100 text-rose-700 font-bold text-[10px]">PDF</span>
                                        <a :href="ed.preview_url" target="_blank" class="font-bold text-indigo-700 hover:underline" x-text="ed.original_filename || ('Dokumen #' + ed.id)"></a>
                                        <span class="text-slate-400" x-text="'(' + ed.formatted_size + ')'"></span>
                                    </div>
                                    <label class="inline-flex items-center gap-1.5 text-xs text-rose-700 font-bold cursor-pointer">
                                        <input type="checkbox" :name="`existing_documents[${ed.id}][_delete]`" value="1" x-model="ed._delete"
                                            class="rounded border-rose-300 text-rose-600">
                                        <span>Hapus PDF ini</span>
                                    </label>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center" x-show="!ed._delete">
                                    <div class="md:col-span-4">
                                        <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Judul Dokumen</label>
                                        <input type="text" :name="`existing_documents[${ed.id}][title]`" x-model="ed.title"
                                            class="w-full text-xs rounded-lg border-slate-300">
                                    </div>
                                    <div class="md:col-span-3">
                                        <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Nomor Surat / PKS</label>
                                        <input type="text" :name="`existing_documents[${ed.id}][document_number]`" x-model="ed.document_number"
                                            placeholder="Opsional"
                                            class="w-full text-xs rounded-lg border-slate-300">
                                    </div>
                                    <div class="md:col-span-2">
                                        <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Tgl Dokumen</label>
                                        <input type="date" :name="`existing_documents[${ed.id}][document_date]`" x-model="ed.document_date"
                                            class="w-full text-xs rounded-lg border-slate-300">
                                    </div>
                                    <div class="md:col-span-3 pt-3">
                                        <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                                            <input type="checkbox" :name="`existing_documents[${ed.id}][is_public]`" value="1" x-model="ed.is_public"
                                                class="rounded border-slate-300 text-emerald-600">
                                            <span class="font-semibold">Tampilkan di Publik</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                <!-- PDF Baru -->
                <div class="space-y-3">
                    <template x-for="(nd, nIdx) in newDocs" :key="nd.temp_key">
                        <div class="p-4 rounded-2xl border border-indigo-200 bg-indigo-50/30 space-y-3">
                            <input type="hidden" :name="`new_documents[${nIdx}][temp_key]`" :value="nd.temp_key">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-indigo-800" x-text="'PDF Baru #' + (nIdx + 1) + (nd.title ? ' — ' + nd.title : '')"></span>
                                <button type="button" @click="removeNewDoc(nIdx)"
                                    class="text-xs font-bold text-rose-600 hover:text-rose-800 cursor-pointer">
                                    Hapus Baris
                                </button>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                                <div class="md:col-span-4">
                                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Berkas PDF <span class="text-rose-500">*</span></label>
                                    <input type="file" :name="`new_documents[${nIdx}][file]`" accept="application/pdf,.pdf"
                                        @change="onNewDocFileChosen(nd, $event)"
                                        class="block w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-white file:text-indigo-700">
                                </div>
                                <div class="md:col-span-3">
                                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Judul Dokumen</label>
                                    <input type="text" :name="`new_documents[${nIdx}][title]`" x-model="nd.title"
                                        placeholder="Mis: PKS BPJS Kesehatan 2026"
                                        class="w-full text-xs rounded-lg border-slate-300">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Nomor Dokumen</label>
                                    <input type="text" :name="`new_documents[${nIdx}][document_number]`" x-model="nd.document_number"
                                        placeholder="Opsional"
                                        class="w-full text-xs rounded-lg border-slate-300">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Tgl Dokumen</label>
                                    <input type="date" :name="`new_documents[${nIdx}][document_date]`" x-model="nd.document_date"
                                        class="w-full text-xs rounded-lg border-slate-300">
                                </div>
                                <div class="md:col-span-1 pb-1.5">
                                    <label class="inline-flex items-center gap-1 text-[11px] font-semibold text-slate-700 cursor-pointer" title="Default: Privat (hanya internal)">
                                        <input type="checkbox" :name="`new_documents[${nIdx}][is_public]`" value="1" x-model="nd.is_public"
                                            class="rounded border-slate-300 text-emerald-600">
                                        <span>Publik</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <template x-if="existingDocs.length === 0 && newDocs.length === 0">
                    <div class="text-xs text-slate-400 italic p-3 rounded-xl bg-slate-50 border border-dashed border-slate-200">
                        Belum ada dokumen PDF di pustaka inovasi ini. Klik "📄 + Tambah Berkas PDF" untuk mengunggah 1 atau beberapa berkas PKS/MoU/KSO.
                    </div>
                </template>
            </div>

            <hr class="border-slate-200">

            <!-- 4B: DAFTAR KERJASAMA / INTEGRASI + CHECKBOX MULTI-PDF -->
            <div class="space-y-4">
                <input type="hidden" name="collaborations_synced" value="1">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h4 class="text-xs font-extrabold uppercase tracking-wider text-indigo-900">B. Daftar Item Kerjasama / Integrasi</h4>
                        <p class="text-[11px] text-slate-500">Setiap item dapat memilih 0, 1, atau beberapa PDF dari Pustaka PDF di atas.</p>
                    </div>
                    <button type="button" @click="addCollaboration()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition cursor-pointer">
                        <span>🤝 + Tambah Item Kerjasama / Integrasi</span>
                    </button>
                </div>

                <template x-if="collaborations.length === 0">
                    <div class="text-xs text-slate-400 italic p-4 rounded-xl bg-slate-50 border border-dashed border-slate-200">
                        Tidak ada kerjasama / integrasi sistem eksternal. Klik "🤝 + Tambah Item Kerjasama / Integrasi" apabila inovasi ini terintegrasi atau bekerja sama dengan pihak eksternal.
                    </div>
                </template>

                <div class="space-y-4">
                    <template x-for="(collab, cIdx) in collaborations" :key="collab._uid">
                        <div class="p-4 rounded-2xl border border-slate-200 bg-white shadow-2xs space-y-3">
                            <input type="hidden" :name="`collaborations[${cIdx}][id]`" :value="collab.id || ''">
                            <input type="hidden" :name="`collaborations[${cIdx}][sort_order]`" :value="cIdx + 1">

                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-700" x-text="'Item Kerjasama / Integrasi #' + (cIdx + 1)"></span>
                                <button type="button" @click="removeCollaboration(cIdx)"
                                    class="text-xs font-bold text-rose-600 hover:text-rose-800 cursor-pointer">
                                    Hapus Item
                                </button>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                                <div class="md:col-span-3">
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Jenis</label>
                                    <select :name="`collaborations[${cIdx}][collaboration_type]`" x-model="collab.collaboration_type"
                                        class="w-full text-xs rounded-lg border-slate-300">
                                        @foreach($collaborationTypes as $ctKey => $ctLabel)
                                            <option value="{{ $ctKey }}">{{ $ctLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="md:col-span-5">
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Nama Kerjasama / Integrasi <span class="text-rose-500">*</span></label>
                                    <input type="text" :name="`collaborations[${cIdx}][title]`" x-model="collab.title"
                                        placeholder="Contoh: Integrasi dengan VClaim BPJS"
                                        class="w-full text-xs rounded-lg border-slate-300">
                                </div>
                                <div class="md:col-span-4">
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Mitra / Instansi</label>
                                    <input type="text" :name="`collaborations[${cIdx}][partner_name]`" x-model="collab.partner_name"
                                        placeholder="Contoh: BPJS Kesehatan / Bank Jateng / JNE"
                                        class="w-full text-xs rounded-lg border-slate-300">
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">Keterangan (Opsional)</label>
                                <input type="text" :name="`collaborations[${cIdx}][description]`" x-model="collab.description"
                                    placeholder="Catatan singkat ruang lingkup kerjasama / integrasi"
                                    class="w-full text-xs rounded-lg border-slate-300">
                            </div>

                            <!-- Multi-select PDF dari Pustaka (Existing + Newly Uploaded) -->
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                                <div class="text-[11px] font-bold text-slate-700 flex items-center gap-1.5">
                                    <span>📎</span>
                                    <span>Tautkan Dokumen PDF dari Pustaka (bisa pilih lebih dari 1, atau berbagi PDF yang sama antar item):</span>
                                </div>

                                <template x-if="activeExistingDocs.length === 0 && newDocs.length === 0">
                                    <p class="text-[11px] text-slate-400 italic">
                                        Belum ada PDF di Pustaka PDF (Bagian A). Tambahkan PDF di atas agar muncul otomatis di sini.
                                    </p>
                                </template>

                                <div class="flex flex-wrap gap-2">
                                    <template x-for="ed in activeExistingDocs" :key="'ex_' + collab._uid + '_' + ed.id">
                                        <label class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-white border border-slate-300 hover:border-indigo-400 text-[11px] cursor-pointer shadow-2xs">
                                            <input type="checkbox"
                                                :name="`collaborations[${cIdx}][document_ids][]`"
                                                :value="ed.id"
                                                :checked="collab.document_ids.includes(ed.id)"
                                                @change="toggleExistingDoc(collab, ed.id)"
                                                class="rounded border-slate-300 text-indigo-600">
                                            <span class="font-semibold text-slate-800" x-text="ed.title || ed.original_filename"></span>
                                            <span class="text-[10px] px-1.5 py-0.2 rounded-full"
                                                :class="ed.is_public ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500'"
                                                x-text="ed.is_public ? 'Publik' : 'Privat'"></span>
                                        </label>
                                    </template>

                                    <template x-for="(nd, nIdx) in newDocs" :key="'nw_' + collab._uid + '_' + nd.temp_key">
                                        <label class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-indigo-50 border border-indigo-300 hover:border-indigo-500 text-[11px] cursor-pointer shadow-2xs">
                                            <input type="checkbox"
                                                :name="`collaborations[${cIdx}][new_document_indices][]`"
                                                :value="nd.temp_key"
                                                :checked="collab.new_document_indices.includes(nd.temp_key)"
                                                @change="toggleNewDoc(collab, nd.temp_key)"
                                                class="rounded border-indigo-400 text-indigo-600">
                                            <span class="font-bold text-indigo-800" x-text="(nd.title || nd.filename || ('PDF Baru #' + (nIdx + 1))) + ' (Baru)'"></span>
                                        </label>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <!-- Submit Actions -->
    <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
        <a href="{{ route('admin.innovations.index') }}"
            class="px-5 py-2.5 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-xs font-bold transition">
            Batal
        </a>
        <button type="submit"
            class="px-6 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md transition cursor-pointer">
            💾 {{ $submitLabel ?? 'Simpan Inovasi' }}
        </button>
    </div>
</div>

@push('scripts')
<script>
    function innovationFormManager(config) {
        const raw = (config.initialLaunchDate || '').trim();
        let initialMode = 'none';
        let day = '';
        let month = '';
        let year = '';

        if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
            initialMode = 'day';
            day = raw;
            month = raw.slice(0, 7);
            year = raw.slice(0, 4);
        } else if (/^\d{4}-\d{2}$/.test(raw)) {
            initialMode = 'month';
            month = raw;
            year = raw.slice(0, 4);
        } else if (/^\d{4}$/.test(raw)) {
            initialMode = 'year';
            year = raw;
        }

        return {
            launchMode: initialMode,
            launchDay: day,
            launchMonth: month,
            launchYear: year,
            existingDocs: config.existingDocs || [],
            newDocs: [],
            newGallery: [],
            collaborations: config.collaborations || [],
            uidCounter: 1,

            get computedLaunchDate() {
                if (this.launchMode === 'day') return (this.launchDay || '').trim();
                if (this.launchMode === 'month') return (this.launchMonth || '').trim();
                if (this.launchMode === 'year') return String(this.launchYear || '').trim();
                return '';
            },

            get activeExistingDocs() {
                return this.existingDocs.filter(d => !d._delete);
            },

            addNewGallery() {
                this.newGallery.push({
                    uid: 'gal_' + (this.uidCounter++),
                    media_role: 'gallery',
                    caption: '',
                    is_public: true,
                });
            },

            removeNewGallery(index) {
                this.newGallery.splice(index, 1);
            },

            addNewDoc() {
                const key = 'new_' + (this.uidCounter++);
                this.newDocs.push({
                    temp_key: key,
                    title: '',
                    document_number: '',
                    document_date: '',
                    is_public: false,
                    filename: '',
                });
            },

            removeNewDoc(index) {
                const removed = this.newDocs[index];
                if (removed) {
                    this.collaborations.forEach(c => {
                        c.new_document_indices = (c.new_document_indices || []).filter(k => k !== removed.temp_key);
                    });
                }
                this.newDocs.splice(index, 1);
            },

            onNewDocFileChosen(nd, event) {
                const file = event.target.files && event.target.files[0];
                if (!file) return;
                nd.filename = file.name;
                if (!nd.title) {
                    nd.title = file.name.replace(/\.pdf$/i, '');
                }
            },

            addCollaboration() {
                this.collaborations.push({
                    _uid: 'col_' + (this.uidCounter++),
                    id: null,
                    collaboration_type: 'integrasi',
                    title: '',
                    partner_name: '',
                    description: '',
                    document_ids: [],
                    new_document_indices: [],
                });
            },

            removeCollaboration(index) {
                this.collaborations.splice(index, 1);
            },

            toggleExistingDoc(collab, docId) {
                const idx = collab.document_ids.indexOf(docId);
                if (idx >= 0) {
                    collab.document_ids.splice(idx, 1);
                } else {
                    collab.document_ids.push(docId);
                }
            },

            toggleNewDoc(collab, tempKey) {
                const idx = collab.new_document_indices.indexOf(tempKey);
                if (idx >= 0) {
                    collab.new_document_indices.splice(idx, 1);
                } else {
                    collab.new_document_indices.push(tempKey);
                }
            },
        };
    }
</script>
@endpush
