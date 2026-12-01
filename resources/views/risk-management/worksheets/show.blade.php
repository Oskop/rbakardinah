<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <div class="flex items-center gap-2 text-xs text-gray-500 mb-1">
                    <a href="{{ route('risk-management.index') }}" class="hover:text-indigo-600 font-medium">🛡️ Manajemen Risiko</a>
                    <span>/</span>
                    <span>{{ $worksheet->organization_display }}</span>
                    <span>/</span>
                    <span class="font-bold text-indigo-700">Tahun {{ $worksheet->year }}</span>
                </div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight">{{ $worksheet->title }}</h2>
                @if ($worksheet->notes)
                    <p class="text-xs text-gray-500 mt-1">{{ $worksheet->notes }}</p>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('risk-management.worksheets.pdf', $worksheet) }}" target="_blank"
                    class="inline-flex items-center px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold uppercase tracking-wider shadow-sm transition">
                    📄 Unduh PDF Landscape
                </a>
                <a href="{{ route('risk-management.worksheets.pdf', ['worksheet' => $worksheet, 'format' => 'html']) }}" target="_blank"
                    class="inline-flex items-center px-3.5 py-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 rounded-xl text-xs font-semibold uppercase tracking-wider shadow-sm transition">
                    🖨️ Pratinjau Cetak
                </a>
                <a href="{{ route('risk-management.worksheets.csv', $worksheet) }}"
                    class="inline-flex items-center px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold uppercase tracking-wider shadow-sm transition">
                    📊 Export CSV
                </a>
                <a href="{{ route('risk-management.index') }}"
                    class="inline-flex items-center px-3.5 py-2 bg-slate-800 hover:bg-slate-700 text-white rounded-xl text-xs font-semibold uppercase tracking-wider shadow-sm transition">
                    ← Kembali
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-8"
        x-data="{
            editWorksheetOpen: false,
            cloneModalOpen: false,
            addJobOpen: false,
            editJobOpen: false,
            editJob: { name: '', description: '', action: '' },
            addStageOpen: false,
            addStageAction: '',
            addStageJobName: '',
            addStageRisks: [{ risk_statement: '', is_controllable: true }],
            editStageOpen: false,
            editStage: { name: '', description: '', action: '' },
            addRiskOpen: false,
            addRiskAction: '',
            addRiskStageName: '',
            editRiskOpen: false,
            editRisk: { risk_statement: '', is_controllable: true, action: '' },
            openEditJob(data) {
                this.editJob = data;
                this.editJobOpen = true;
            },
            openAddStage(jobName, actionUrl) {
                this.addStageJobName = jobName;
                this.addStageAction = actionUrl;
                this.addStageRisks = [{ risk_statement: '', is_controllable: true }];
                this.addStageOpen = true;
            },
            openEditStage(data) {
                this.editStage = data;
                this.editStageOpen = true;
            },
            openAddRisk(stageName, actionUrl) {
                this.addRiskStageName = stageName;
                this.addRiskAction = actionUrl;
                this.addRiskOpen = true;
            },
            openEditRisk(data) {
                this.editRisk = data;
                this.editRiskOpen = true;
            }
        }">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 shadow-sm">
                    {{ session('success') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 shadow-sm">
                    <ul class="list-disc list-inside space-y-0.5 text-xs">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Toolbar Editor --}}
            @if ($canEdit)
                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
                    <div class="text-xs text-gray-600">
                        Hierarki Kertas Kerja: <strong>1 Sub Unit / Tahun → Banyak Pekerjaan → Banyak Tahap → Banyak Risiko (+ Controllable?)</strong>.
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($cloneSources->isNotEmpty())
                            <button type="button" @click="cloneModalOpen = true"
                                class="px-3.5 py-2 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold transition">
                                📋 Salin dari Tahun Sebelumnya
                            </button>
                        @endif
                        <button type="button" @click="editWorksheetOpen = true"
                            class="px-3.5 py-2 rounded-xl border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 text-xs font-semibold transition">
                            ✏️ Edit Info Kertas Kerja
                        </button>
                        <button type="button" @click="addJobOpen = true"
                            class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider shadow-sm transition">
                            + Tambah Pekerjaan
                        </button>
                    </div>
                </div>
            @else
                <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs sm:text-sm text-slate-700">
                    Anda sedang membuka Kertas Kerja ini dalam <strong>mode baca-saja (Read-Only)</strong>.
                </div>
            @endif

            {{-- Daftar Pekerjaan -> Tahap -> Risiko --}}
            @forelse ($worksheet->jobs as $jobIndex => $job)
                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                    <div class="bg-slate-900 text-white px-5 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded bg-indigo-500 text-white text-[11px] font-bold uppercase">
                                    Pekerjaan {{ $jobIndex + 1 }}
                                </span>
                                <h3 class="text-base font-bold">{{ $job->name }}</h3>
                            </div>
                            @if ($job->description)
                                <p class="text-xs text-slate-300 mt-1">{{ $job->description }}</p>
                            @endif
                        </div>

                        @if ($canEdit)
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button"
                                    @click="openAddStage(@js($job->name), @js(route('risk-management.stages.store', $job)))"
                                    class="px-3 py-1.5 rounded-lg bg-emerald-500 hover:bg-emerald-600 text-white text-xs font-bold transition">
                                    + Tambah Tahap
                                </button>
                                <button type="button"
                                    @click="openEditJob(@js([
                                        'name' => $job->name,
                                        'description' => $job->description ?? '',
                                        'action' => route('risk-management.jobs.update', $job),
                                    ]))"
                                    class="px-2.5 py-1.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-white text-xs font-semibold transition">
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('risk-management.jobs.destroy', $job) }}"
                                    onsubmit="return confirm('Hapus Pekerjaan ini beserta seluruh Tahap dan Risikonya?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                        class="px-2.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold transition">
                                        Hapus
                                    </button>
                                </form>
                            </div>
                        @endif
                    </div>

                    <div class="p-5 space-y-5">
                        @forelse ($job->stages as $stageIndex => $stage)
                            <div class="rounded-xl border border-slate-200 bg-slate-50/60 overflow-hidden">
                                <div class="px-4 py-3 bg-slate-100/80 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                    <div>
                                        <div class="flex items-center gap-2">
                                            <span class="px-2 py-0.5 rounded bg-white border border-slate-300 text-slate-700 text-[11px] font-bold">
                                                Tahap {{ $stageIndex + 1 }}
                                            </span>
                                            <h4 class="text-sm font-bold text-gray-900">{{ $stage->name }}</h4>
                                        </div>
                                        @if ($stage->description)
                                            <p class="text-xs text-gray-600 mt-1">{{ $stage->description }}</p>
                                        @endif
                                    </div>

                                    @if ($canEdit)
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <button type="button"
                                                @click="openAddRisk(@js($stage->name), @js(route('risk-management.risks.store', $stage)))"
                                                class="px-3 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition">
                                                + Tambah Risiko
                                            </button>
                                            <button type="button"
                                                @click="openEditStage(@js([
                                                    'name' => $stage->name,
                                                    'description' => $stage->description ?? '',
                                                    'action' => route('risk-management.stages.update', $stage),
                                                ]))"
                                                class="px-2.5 py-1 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 text-xs font-semibold transition">
                                                Edit Tahap
                                            </button>
                                            <form method="POST" action="{{ route('risk-management.stages.destroy', $stage) }}"
                                                onsubmit="return confirm('Hapus Tahap ini beserta seluruh Risikonya?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="px-2.5 py-1 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold transition">
                                                    Hapus
                                                </button>
                                            </form>
                                        </div>
                                    @endif
                                </div>

                                <div class="divide-y divide-slate-200 bg-white">
                                    @forelse ($stage->riskItems as $riskIndex => $risk)
                                        <div class="p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 hover:bg-indigo-50/20 transition">
                                            <div class="space-y-1.5 flex-1">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="text-xs font-bold text-slate-500">#{{ $riskIndex + 1 }}</span>
                                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $risk->is_controllable ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                                        {{ $risk->is_controllable ? 'Controllable' : 'Uncontrollable' }}
                                                    </span>
                                                    @if ($risk->highest_risk_score > 0)
                                                        <span class="px-2.5 py-0.5 rounded-lg border text-[11px] font-bold {{ $risk->highest_level_badge_class }}">
                                                            Skor Tertinggi: {{ $risk->highest_risk_score }} ({{ $risk->highest_risk_level }})
                                                        </span>
                                                    @else
                                                        <span class="px-2 py-0.5 rounded bg-gray-100 text-gray-500 text-[11px]">
                                                            Belum ada penilaian dampak
                                                        </span>
                                                    @endif
                                                </div>

                                                <p class="text-sm font-semibold text-gray-900">{{ $risk->risk_statement }}</p>

                                                <div class="flex flex-wrap gap-3 text-[11px] text-gray-500">
                                                    <span>Sebab: <strong class="text-gray-800">{{ $risk->causes_count }}</strong></span>
                                                    <span>Dampak: <strong class="text-gray-800">{{ $risk->impacts_count }}</strong></span>
                                                    <span>Pengendalian Ada: <strong class="text-gray-800">{{ $risk->existing_controls_count }}</strong></span>
                                                    <span>Celah: <strong class="text-gray-800">{{ $risk->control_gaps_count }}</strong></span>
                                                    <span>RTP: <strong class="text-gray-800">{{ $risk->treatment_plans_count }}</strong></span>
                                                    <span>Pemantauan: <strong class="text-gray-800">{{ $risk->monitorings_count }}</strong></span>
                                                    <span>Kejadian Aktual: <strong class="{{ $risk->incidents_count > 0 ? 'text-amber-700' : 'text-gray-800' }}">{{ $risk->incidents_count }}</strong></span>
                                                </div>
                                            </div>

                                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                                <a href="{{ route('risk-management.risks.show', $risk) }}"
                                                    class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition shadow-sm">
                                                    Kelola 5 Tab Detail →
                                                </a>
                                                @if ($canEdit)
                                                    <button type="button"
                                                        @click="openEditRisk(@js([
                                                            'risk_statement' => $risk->risk_statement,
                                                            'is_controllable' => (bool) $risk->is_controllable,
                                                            'action' => route('risk-management.risks.update', $risk),
                                                        ]))"
                                                        class="px-2.5 py-2 rounded-xl border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 text-xs font-semibold transition">
                                                        Edit
                                                    </button>
                                                    <form method="POST" action="{{ route('risk-management.risks.destroy', $risk) }}"
                                                        onsubmit="return confirm('Hapus item Risiko ini beserta seluruh detailnya?')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit"
                                                            class="px-2.5 py-2 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold transition">
                                                            Hapus
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </div>
                                    @empty
                                        <div class="p-4 text-xs text-gray-500 text-center">
                                            Belum ada risiko yang diidentifikasi pada Tahap ini.
                                            @if ($canEdit)
                                                Klik <strong>+ Tambah Risiko</strong> di kanan atas Tahap ini.
                                            @endif
                                        </div>
                                    @endforelse
                                </div>
                            </div>
                        @empty
                            <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-6 text-center text-sm text-gray-500">
                                Belum ada Tahap untuk Pekerjaan ini.
                                @if ($canEdit)
                                    Klik <strong>+ Tambah Tahap</strong> di header Pekerjaan.
                                @endif
                            </div>
                        @endforelse
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-2xl border border-dashed border-gray-300 p-10 text-center text-gray-500">
                    Kertas Kerja Tahun {{ $worksheet->year }} belum memiliki Pekerjaan.
                    @if ($canEdit)
                        Klik tombol <strong>+ Tambah Pekerjaan</strong> di atas atau gunakan fitur salin dari tahun sebelumnya.
                    @endif
                </div>
            @endforelse
        </div>

        @if ($canEdit)
            {{-- Modal Edit Worksheet Info --}}
            <div x-show="editWorksheetOpen" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                <div @click.away="editWorksheetOpen = false" class="bg-white rounded-2xl shadow-xl max-w-lg w-full overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                        <h3 class="text-base font-bold text-gray-900">Edit Info Kertas Kerja</h3>
                        <button type="button" @click="editWorksheetOpen = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">&times;</button>
                    </div>
                    <form method="POST" action="{{ route('risk-management.worksheets.update', $worksheet) }}" class="p-6 space-y-4">
                        @csrf
                        @method('PUT')
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Judul Kertas Kerja</label>
                            <input type="text" name="title" value="{{ $worksheet->title }}" required
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan</label>
                            <textarea name="notes" rows="3"
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">{{ $worksheet->notes }}</textarea>
                        </div>
                        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                            <button type="button" @click="editWorksheetOpen = false" class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold uppercase">Simpan</button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Modal Clone Tahun Sebelumnya --}}
            @if ($cloneSources->isNotEmpty())
                <div x-show="cloneModalOpen" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <div @click.away="cloneModalOpen = false" class="bg-white rounded-2xl shadow-xl max-w-lg w-full overflow-hidden">
                        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                            <h3 class="text-base font-bold text-gray-900">Salin Struktur dari Tahun Sebelumnya</h3>
                            <button type="button" @click="cloneModalOpen = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">&times;</button>
                        </div>
                        <form method="POST" action="{{ route('risk-management.worksheets.clone', $worksheet) }}" class="p-6 space-y-4">
                            @csrf
                            <p class="text-xs text-gray-600">
                                Menyalin seluruh <strong>Pekerjaan, Tahap, Risiko, Sebab, Dampak, Pengendalian, Celah, RTP, Komunikasi, &amp; Pemantauan</strong> ke Kertas Kerja Tahun {{ $worksheet->year }}. Catatan Kejadian Aktual tidak ikut disalin.
                            </p>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Pilih Sumber Kertas Kerja</label>
                                <select name="source_worksheet_id" required class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    @foreach ($cloneSources as $src)
                                        <option value="{{ $src->id }}">Tahun {{ $src->year }} — {{ $src->title }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                                <button type="button" @click="cloneModalOpen = false" class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold">Batal</button>
                                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold uppercase">Salin Struktur</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            {{-- Modal Tambah Pekerjaan --}}
            <div x-show="addJobOpen" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                <div @click.away="addJobOpen = false" class="bg-white rounded-2xl shadow-xl max-w-lg w-full overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                        <h3 class="text-base font-bold text-gray-900">Tambah Pekerjaan Baru</h3>
                        <button type="button" @click="addJobOpen = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">&times;</button>
                    </div>
                    <form method="POST" action="{{ route('risk-management.jobs.store', $worksheet) }}" class="p-6 space-y-4">
                        @csrf
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Pekerjaan / Layanan</label>
                            <input type="text" name="name" required placeholder="Contoh: Pengelolaan Infrastruktur Jaringan SIMRS"
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Deskripsi (Opsional)</label>
                            <textarea name="description" rows="2"
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                        </div>
                        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                            <button type="button" @click="addJobOpen = false" class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold uppercase">Simpan Pekerjaan</button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Modal Edit Pekerjaan --}}
            <div x-show="editJobOpen" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                <div @click.away="editJobOpen = false" class="bg-white rounded-2xl shadow-xl max-w-lg w-full overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                        <h3 class="text-base font-bold text-gray-900">Edit Pekerjaan</h3>
                        <button type="button" @click="editJobOpen = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">&times;</button>
                    </div>
                    <form method="POST" :action="editJob.action" class="p-6 space-y-4">
                        @csrf
                        @method('PUT')
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Pekerjaan</label>
                            <input type="text" name="name" x-model="editJob.name" required
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Deskripsi</label>
                            <textarea name="description" rows="2" x-model="editJob.description"
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                        </div>
                        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                            <button type="button" @click="editJobOpen = false" class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold uppercase">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Modal Tambah Tahap (+ Banyak Risiko Awal Opsional) --}}
            <div x-show="addStageOpen" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                <div @click.away="addStageOpen = false" class="bg-white rounded-2xl shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between sticky top-0 bg-white">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">Tambah Tahap Pekerjaan</h3>
                            <p class="text-xs text-gray-500" x-text="'Pekerjaan: ' + addStageJobName"></p>
                        </div>
                        <button type="button" @click="addStageOpen = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">&times;</button>
                    </div>
                    <form method="POST" :action="addStageAction" class="p-6 space-y-4">
                        @csrf
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Tahap</label>
                            <input type="text" name="name" required placeholder="Contoh: Verifikasi Kelengkapan Dokumen Pengadaan"
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Deskripsi Tahap (Opsional)</label>
                            <textarea name="description" rows="2"
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                        </div>

                        <div class="pt-3 border-t border-gray-100 space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-gray-800">Daftar Risiko Awal pada Tahap Ini (Bisa Lebih dari 1, Opsional)</span>
                                <button type="button" @click="addStageRisks.push({ risk_statement: '', is_controllable: true })"
                                    class="px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-700 text-xs font-semibold hover:bg-indigo-100">
                                    + Tambah Baris Risiko
                                </button>
                            </div>
                            <template x-for="(rRow, rIdx) in addStageRisks" :key="rIdx">
                                <div class="p-3 rounded-xl border border-gray-200 bg-slate-50 space-y-2">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-bold text-gray-600" x-text="'Risiko #' + (rIdx + 1)"></span>
                                        <button type="button" x-show="addStageRisks.length > 1" @click="addStageRisks.splice(rIdx, 1)"
                                            class="text-xs text-rose-600 hover:text-rose-800 font-semibold">Hapus baris</button>
                                    </div>
                                    <textarea :name="`initial_risks[${rIdx}][risk_statement]`" rows="2" x-model="rRow.risk_statement"
                                        placeholder="Uraian pernyataan risiko (kosongkan jika akan diisi nanti)..."
                                        class="w-full rounded-lg border-gray-300 text-xs bg-white"></textarea>
                                    <label class="inline-flex items-center gap-2 text-xs text-gray-700 cursor-pointer">
                                        <input type="hidden" :name="`initial_risks[${rIdx}][is_controllable]`" value="0">
                                        <input type="checkbox" :name="`initial_risks[${rIdx}][is_controllable]`" value="1" x-model="rRow.is_controllable"
                                            class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500">
                                        <span>Controllable (Dapat Dikendalikan oleh Sub-Unit)</span>
                                    </label>
                                </div>
                            </template>
                        </div>

                        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                            <button type="button" @click="addStageOpen = false" class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold uppercase">Simpan Tahap</button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Modal Edit Tahap --}}
            <div x-show="editStageOpen" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                <div @click.away="editStageOpen = false" class="bg-white rounded-2xl shadow-xl max-w-lg w-full overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                        <h3 class="text-base font-bold text-gray-900">Edit Tahap Pekerjaan</h3>
                        <button type="button" @click="editStageOpen = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">&times;</button>
                    </div>
                    <form method="POST" :action="editStage.action" class="p-6 space-y-4">
                        @csrf
                        @method('PUT')
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Tahap</label>
                            <input type="text" name="name" x-model="editStage.name" required
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Deskripsi</label>
                            <textarea name="description" rows="2" x-model="editStage.description"
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm"></textarea>
                        </div>
                        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                            <button type="button" @click="editStageOpen = false" class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold uppercase">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Modal Tambah Risiko ke Tahap --}}
            <div x-show="addRiskOpen" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                <div @click.away="addRiskOpen = false" class="bg-white rounded-2xl shadow-xl max-w-lg w-full overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-bold text-gray-900">Tambah Risiko Baru</h3>
                            <p class="text-xs text-gray-500" x-text="'Tahap: ' + addRiskStageName"></p>
                        </div>
                        <button type="button" @click="addRiskOpen = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">&times;</button>
                    </div>
                    <form method="POST" :action="addRiskAction" class="p-6 space-y-4">
                        @csrf
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Pernyataan Risiko</label>
                            <textarea name="risk_statement" rows="3" required placeholder="Contoh: Kesalahan input volume barang atau keterlambatan verifikasi berkas"
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                        </div>
                        <label class="flex items-center gap-2 text-sm text-gray-800 cursor-pointer">
                            <input type="hidden" name="is_controllable" value="0">
                            <input type="checkbox" name="is_controllable" value="1" checked
                                class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500">
                            <span>Controllable (Risiko dapat dikendalikan oleh Sub-Unit)</span>
                        </label>
                        <label class="flex items-center gap-2 text-xs text-gray-600 cursor-pointer">
                            <input type="checkbox" name="open_detail" value="1" checked
                                class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <span>Langsung buka halaman 5 Tab Detail Risiko setelah disimpan</span>
                        </label>
                        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                            <button type="button" @click="addRiskOpen = false" class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold uppercase">Simpan Risiko</button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Modal Edit Risiko --}}
            <div x-show="editRiskOpen" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                <div @click.away="editRiskOpen = false" class="bg-white rounded-2xl shadow-xl max-w-lg w-full overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                        <h3 class="text-base font-bold text-gray-900">Edit Pernyataan Risiko</h3>
                        <button type="button" @click="editRiskOpen = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">&times;</button>
                    </div>
                    <form method="POST" :action="editRisk.action" class="p-6 space-y-4">
                        @csrf
                        @method('PUT')
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Pernyataan Risiko</label>
                            <textarea name="risk_statement" rows="3" x-model="editRisk.risk_statement" required
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm"></textarea>
                        </div>
                        <label class="flex items-center gap-2 text-sm text-gray-800 cursor-pointer">
                            <input type="hidden" name="is_controllable" value="0">
                            <input type="checkbox" name="is_controllable" value="1" x-model="editRisk.is_controllable"
                                class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500">
                            <span>Controllable (Risiko dapat dikendalikan)</span>
                        </label>
                        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                            <button type="button" @click="editRiskOpen = false" class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold">Batal</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold uppercase">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
