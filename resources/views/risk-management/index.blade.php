<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="font-bold text-xl text-gray-800 leading-tight">
                    🛡️ Manajemen Risiko Sub Unit
                </h2>
                <p class="text-xs text-gray-500 mt-1">
                    Kertas Kerja Identifikasi, Analisis (Tabel 9), Pengendalian, Pemantauan, dan Catatan Kejadian Aktual per Sub Unit per Tahun.
                </p>
            </div>
            @if ($canCreate)
                <div x-data>
                    <button type="button" @click="$dispatch('open-create-worksheet-modal')"
                        class="inline-flex items-center px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold uppercase tracking-wider shadow-sm transition">
                        + Buat Kertas Kerja Baru
                    </button>
                </div>
            @endif
        </div>
    </x-slot>

    <div class="py-8"
        x-data="{
            createModalOpen: {{ $errors->has('year') || $errors->has('sub_unit_id') || $errors->has('title') ? 'true' : 'false' }}
        }"
        @open-create-worksheet-modal.window="createModalOpen = true">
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

            @if (Auth::user()->role === 'Operator' && !Auth::user()->canManageRisk())
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs sm:text-sm text-amber-800">
                    <span class="font-semibold">Mode Pemantauan (Read-Only):</span>
                    Penginputan dan perubahan Kertas Kerja Manajemen Risiko hanya diizinkan bagi Operator dengan hak khusus Manajemen Risiko. Anda tetap dapat meninjau dan mengekspor kertas kerja Sub-Unit Anda.
                </div>
            @endif

            {{-- Ringkasan Metrik --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-sm">
                    <p class="text-xs font-medium text-gray-500">Kertas Kerja Sub Unit</p>
                    <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($metrics['worksheets']) }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-indigo-200 p-4 shadow-sm">
                    <p class="text-xs font-medium text-indigo-700">Total Risiko Teridentifikasi</p>
                    <p class="text-2xl font-bold text-indigo-700 mt-1">{{ number_format($metrics['total_risks']) }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-rose-200 p-4 shadow-sm">
                    <p class="text-xs font-medium text-rose-700">Risiko Tinggi / Sangat Tinggi</p>
                    <p class="text-2xl font-bold text-rose-700 mt-1">{{ number_format($metrics['high_risks']) }}</p>
                </div>
                <div class="bg-white rounded-2xl border border-amber-200 p-4 shadow-sm">
                    <p class="text-xs font-medium text-amber-700">Catatan Kejadian Aktual</p>
                    <p class="text-2xl font-bold text-amber-700 mt-1">{{ number_format($metrics['total_incidents']) }}</p>
                </div>
            </div>

            {{-- Filter & Matriks Analisis Risiko 5x5 Interaktif (Tabel 9) --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <div class="lg:col-span-5 bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
                    <h3 class="text-sm font-bold text-gray-900 mb-3">🔍 Filter Data &amp; Register Risiko</h3>
                    <form method="GET" action="{{ route('risk-management.index') }}" class="space-y-3">
                        @if ($matrixImpact && $matrixLikelihood)
                            <input type="hidden" name="matrix_impact" value="{{ $matrixImpact }}">
                            <input type="hidden" name="matrix_likelihood" value="{{ $matrixLikelihood }}">
                        @endif

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Tahun</label>
                                <select name="year" class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    <option value="">Semua Tahun</option>
                                    @foreach ($availableYears as $yr)
                                        <option value="{{ $yr }}" {{ (int) $selectedYear === (int) $yr ? 'selected' : '' }}>{{ $yr }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Tingkat Risiko</label>
                                <select name="risk_level" class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    <option value="">Semua Tingkat</option>
                                    @foreach (\App\Support\RiskMatrix::LEVEL_ORDER as $lvl)
                                        <option value="{{ $lvl }}" {{ $selectedLevel === $lvl ? 'selected' : '' }}>{{ $lvl }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        @if ($units->count() > 1)
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Unit</label>
                                <select name="unit_id" class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    <option value="">Semua Unit</option>
                                    @foreach ($units as $u)
                                        <option value="{{ $u->id }}" {{ (int) $selectedUnitId === (int) $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        @if ($subUnits->count() > 1)
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Sub Unit</label>
                                <select name="sub_unit_id" class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    <option value="">Semua Sub Unit</option>
                                    @foreach ($subUnits as $su)
                                        <option value="{{ $su->id }}" {{ (int) $selectedSubUnitId === (int) $su->id ? 'selected' : '' }}>
                                            {{ $su->name }} ({{ $su->unit?->code ?? $su->unit?->name }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Kendali Risiko</label>
                                <select name="controllable" class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    <option value="">Semua</option>
                                    <option value="1" {{ $selectedControllable === '1' ? 'selected' : '' }}>Controllable</option>
                                    <option value="0" {{ $selectedControllable === '0' ? 'selected' : '' }}>Uncontrollable</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Kata Kunci</label>
                                <input type="text" name="search" value="{{ $search }}" placeholder="Pekerjaan / tahap / risiko..."
                                    class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            </div>
                        </div>

                        <div class="flex items-center gap-2 pt-2">
                            <button type="submit"
                                class="flex-1 py-2 px-4 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider rounded-xl shadow-sm transition">
                                Terapkan Filter
                            </button>
                            <a href="{{ route('risk-management.index') }}"
                                class="py-2 px-4 bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 text-xs font-semibold rounded-xl transition">
                                Reset
                            </a>
                        </div>
                    </form>
                </div>

                <div class="lg:col-span-7 bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div>
                            <h3 class="text-sm font-bold text-gray-900">📊 Peta Matriks Analisis Risiko 5 × 5 (Tabel 9)</h3>
                            <p class="text-[11px] text-gray-500">Klik sel matriks untuk memfilter risiko berdasarkan kombinasi Skala Dampak &amp; Kemungkinan.</p>
                        </div>
                        @if ($matrixImpact && $matrixLikelihood)
                            <a href="{{ route('risk-management.index', request()->except(['matrix_impact', 'matrix_likelihood'])) }}"
                                class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-900 text-white text-[11px] font-semibold">
                                Filter Sel: Dampak {{ $matrixImpact }} × Kemungkinan {{ $matrixLikelihood }} &times;
                            </a>
                        @endif
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-center text-xs">
                            <thead>
                                <tr class="bg-slate-100 text-slate-700">
                                    <th rowspan="2" class="border border-slate-300 px-2 py-1.5 w-32 text-[11px]">Tingkat Kemungkinan</th>
                                    <th colspan="5" class="border border-slate-300 px-2 py-1 text-[11px] font-bold">Tingkat Dampak</th>
                                </tr>
                                <tr class="bg-slate-50 text-slate-700">
                                    @foreach (\App\Support\RiskMatrix::IMPACT_LABELS as $impVal => $impLabel)
                                        <th class="border border-slate-300 px-1.5 py-1 text-[10px] leading-tight">
                                            <div class="font-bold">{{ $impVal }}</div>
                                            <div class="font-normal text-slate-500">{{ $impLabel }}</div>
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($matrixRows as $row)
                                    <tr>
                                        <td class="border border-slate-300 bg-slate-50 px-2 py-1.5 text-left text-[11px]">
                                            <span class="font-bold">{{ $row['likelihood_scale'] }}</span>
                                            <span class="text-slate-600">· {{ $row['likelihood_label'] }}</span>
                                        </td>
                                        @foreach ($row['cells'] as $cell)
                                            @php
                                                $cellKey = "{$cell['impact_scale']}-{$cell['likelihood_scale']}";
                                                $cellCount = $matrixCellCounts[$cellKey] ?? 0;
                                                $isSelected = $matrixImpact === $cell['impact_scale'] && $matrixLikelihood === $cell['likelihood_scale'];
                                                $cellUrl = route('risk-management.index', array_merge(request()->query(), [
                                                    'matrix_impact' => $cell['impact_scale'],
                                                    'matrix_likelihood' => $cell['likelihood_scale'],
                                                ]));
                                            @endphp
                                            <td class="border border-slate-300 p-0">
                                                <a href="{{ $cellUrl }}"
                                                    class="block px-2 py-2 font-bold transition {{ $cell['cell_class'] }} {{ $isSelected ? 'ring-2 ring-inset ring-slate-950' : '' }}"
                                                    title="Skor {{ $cell['score'] }} ({{ $cell['level'] }}) — {{ $cellCount }} risiko">
                                                    <div class="text-sm leading-none">{{ $cell['score'] }}</div>
                                                    @if ($cellCount > 0)
                                                        <div class="mt-1 inline-block px-1.5 py-0.5 rounded-full bg-white/90 text-slate-900 text-[10px] font-extrabold leading-none">
                                                            {{ $cellCount }} risiko
                                                        </div>
                                                    @endif
                                                </a>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-3 flex flex-wrap gap-2 text-[11px]">
                        <span class="px-2 py-0.5 rounded bg-emerald-700 text-white font-semibold">1–5 Sangat Rendah</span>
                        <span class="px-2 py-0.5 rounded bg-lime-400 text-slate-900 font-semibold">6–10 Rendah</span>
                        <span class="px-2 py-0.5 rounded bg-yellow-300 text-slate-900 font-semibold">11–15 Sedang</span>
                        <span class="px-2 py-0.5 rounded bg-amber-400 text-slate-950 font-semibold">16–19 Tinggi</span>
                        <span class="px-2 py-0.5 rounded bg-red-600 text-white font-semibold">20–25 Sangat Tinggi</span>
                    </div>
                </div>
            </div>

            {{-- Daftar Kertas Kerja Sub Unit --}}
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-bold text-gray-900">📋 Daftar Kertas Kerja Sub Unit</h3>
                        <p class="text-xs text-gray-500">Pilih kertas kerja untuk melihat atau mengelola Pekerjaan, Tahap, Risiko, dan Log Kejadian.</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold">Tahun</th>
                                <th class="px-4 py-3 text-left font-semibold">Sub Unit / Unit</th>
                                <th class="px-4 py-3 text-left font-semibold">Judul Kertas Kerja</th>
                                <th class="px-4 py-3 text-center font-semibold">Pekerjaan / Tahap / Risiko</th>
                                <th class="px-4 py-3 text-center font-semibold">Kejadian</th>
                                <th class="px-4 py-3 text-right font-semibold">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            @forelse ($worksheets as $ws)
                                @php
                                    $stageCount = $ws->jobs->sum(fn($j) => $j->stages->count());
                                    $riskCount = $ws->jobs->sum(fn($j) => $j->stages->sum(fn($s) => $s->riskItems->count()));
                                    $incidentCount = $ws->jobs->sum(fn($j) => $j->stages->sum(fn($s) => $s->riskItems->sum('incidents_count')));
                                @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-4 py-3 whitespace-nowrap font-bold text-indigo-700">{{ $ws->year }}</td>
                                    <td class="px-4 py-3">
                                        <div class="font-semibold text-gray-900">{{ $ws->subUnit?->name ?? 'Level Unit' }}</div>
                                        <div class="text-xs text-gray-500">{{ $ws->unit?->name ?? '-' }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <a href="{{ route('risk-management.worksheets.show', $ws) }}" class="font-semibold text-gray-900 hover:text-indigo-700">
                                            {{ $ws->title }}
                                        </a>
                                        @if ($ws->creator)
                                            <div class="text-xs text-gray-400">Disusun oleh: {{ $ws->creator->name }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap text-xs">
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">{{ $ws->jobs_count }} Pekerjaan</span>
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">{{ $stageCount }} Tahap</span>
                                        <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-semibold">{{ $riskCount }} Risiko</span>
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold {{ $incidentCount > 0 ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-500' }}">
                                            {{ $incidentCount }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <a href="{{ route('risk-management.worksheets.show', $ws) }}"
                                                class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold transition">
                                                Buka →
                                            </a>
                                            <a href="{{ route('risk-management.worksheets.pdf', $ws) }}" target="_blank"
                                                class="px-2.5 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold transition">
                                                PDF
                                            </a>
                                            <a href="{{ route('risk-management.worksheets.csv', $ws) }}"
                                                class="px-2.5 py-1.5 rounded-lg border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-semibold transition">
                                                CSV
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-8 text-center text-gray-500">
                                        Belum ada Kertas Kerja Manajemen Risiko pada filter ini.
                                        @if ($canCreate)
                                            Klik <strong>+ Buat Kertas Kerja Baru</strong> untuk memulai penyusunan.
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Register Risiko Lintas Kertas Kerja (Hasil Filter / Klik Matriks) --}}
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-bold text-gray-900">🎯 Register Risiko Teridentifikasi ({{ $filteredRiskItems->count() }})</h3>
                        <p class="text-xs text-gray-500">Diurutkan otomatis dari skor dampak tertinggi ke terendah.</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold">Sub Unit / Tahun</th>
                                <th class="px-4 py-3 text-left font-semibold">Pekerjaan &amp; Tahap</th>
                                <th class="px-4 py-3 text-left font-semibold">Risiko &amp; Kendali</th>
                                <th class="px-4 py-3 text-center font-semibold">Skor Tertinggi</th>
                                <th class="px-4 py-3 text-center font-semibold">Kelengkapan</th>
                                <th class="px-4 py-3 text-right font-semibold">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            @forelse ($filteredRiskItems as $item)
                                @php $ws = $item->stage?->job?->worksheet; @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-4 py-3 text-xs whitespace-nowrap">
                                        <div class="font-semibold text-gray-900">{{ $ws?->subUnit?->name ?? $ws?->unit?->name ?? '-' }}</div>
                                        <div class="text-gray-500">Tahun {{ $ws?->year ?? '-' }}</div>
                                    </td>
                                    <td class="px-4 py-3 text-xs max-w-xs">
                                        <div class="font-semibold text-gray-800">{{ $item->stage?->job?->name }}</div>
                                        <div class="text-gray-500">Tahap: {{ $item->stage?->name }}</div>
                                    </td>
                                    <td class="px-4 py-3 max-w-md">
                                        <div class="text-sm font-medium text-gray-900 whitespace-normal">{{ $item->risk_statement }}</div>
                                        <span class="inline-flex mt-1 px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $item->is_controllable ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                            {{ $item->is_controllable ? 'Controllable' : 'Uncontrollable' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @if ($item->highest_risk_score > 0)
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-lg border text-xs font-bold {{ $item->highest_level_badge_class }}">
                                                {{ $item->highest_risk_score }} · {{ $item->highest_risk_level }}
                                            </span>
                                        @else
                                            <span class="text-xs text-gray-400">Belum dinilai</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-center text-[11px] text-gray-600 whitespace-nowrap">
                                        Sebab: <strong>{{ $item->causes_count }}</strong> ·
                                        Dampak: <strong>{{ $item->impacts_count }}</strong> ·
                                        RTP: <strong>{{ $item->treatment_plans_count }}</strong> ·
                                        Kejadian: <strong>{{ $item->incidents_count }}</strong>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <a href="{{ route('risk-management.risks.show', $item) }}"
                                            class="inline-flex items-center px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold transition">
                                            Kelola Detail →
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-8 text-center text-gray-500">
                                        Tidak ada item risiko yang sesuai dengan kriteria filter saat ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Modal Buat Kertas Kerja Baru --}}
        @if ($canCreate)
            <div x-show="createModalOpen" style="display: none;"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                <div @click.away="createModalOpen = false" class="bg-white rounded-2xl shadow-xl max-w-lg w-full overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                        <h3 class="text-base font-bold text-gray-900">Buat Kertas Kerja Manajemen Risiko</h3>
                        <button type="button" @click="createModalOpen = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">&times;</button>
                    </div>
                    <form method="POST" action="{{ route('risk-management.worksheets.store') }}" class="p-6 space-y-4">
                        @csrf
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Tahun Anggaran</label>
                            <input type="number" name="year" min="2020" max="2100" value="{{ old('year', now()->format('Y')) }}" required
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            @error('year')
                                <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
                            @enderror
                        </div>

                        @if (Auth::user()->role === 'Administrator')
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Sub Unit Pemilik Kertas Kerja</label>
                                <select name="sub_unit_id" required
                                    class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    <option value="">-- Pilih Sub Unit --</option>
                                    @foreach ($subUnits as $su)
                                        <option value="{{ $su->id }}" {{ (int) old('sub_unit_id') === (int) $su->id ? 'selected' : '' }}>
                                            {{ $su->name }} ({{ $su->unit?->name }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('sub_unit_id')
                                    <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
                                @enderror
                            </div>
                        @else
                            <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5 text-xs text-slate-700">
                                Sub Unit: <strong>{{ Auth::user()->organization_label }}</strong>
                            </div>
                        @endif

                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Judul Kertas Kerja (Opsional)</label>
                            <input type="text" name="title" value="{{ old('title') }}"
                                placeholder="Kosongkan untuk judul otomatis berdasarkan Sub Unit & Tahun"
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan Umum (Opsional)</label>
                            <textarea name="notes" rows="2"
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old('notes') }}</textarea>
                        </div>

                        <div class="pt-3 border-t border-gray-100 flex justify-end gap-2">
                            <button type="button" @click="createModalOpen = false"
                                class="px-4 py-2 rounded-xl border border-gray-300 bg-white text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                Batal
                            </button>
                            <button type="submit"
                                class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider">
                                Simpan &amp; Buka Kertas Kerja
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
