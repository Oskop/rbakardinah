@php
    $initialCauses = $riskItem->causes->map(fn($c) => [
        'id' => $c->id,
        'cause_description' => $c->cause_description,
        'source' => $c->source,
    ])->values()->all();

    $initialImpacts = $riskItem->impacts->map(fn($imp) => [
        'id' => $imp->id,
        'impact_description' => $imp->impact_description,
        'impact_scale' => (int) $imp->impact_scale,
        'likelihood_scale' => (int) $imp->likelihood_scale,
        'affected_parties' => $imp->affectedParties->pluck('party_name')->values()->all() ?: [''],
    ])->values()->all();

    $initialControls = $riskItem->existingControls->pluck('description')->values()->all();
    $initialGaps = $riskItem->controlGaps->pluck('description')->values()->all();

    $initialTreatments = $riskItem->treatmentPlans->map(fn($rtp) => [
        'action_plan' => $rtp->action_plan,
        'execution_time_label' => $rtp->execution_time_label,
        'execution_start_date' => $rtp->execution_start_date?->format('Y-m-d') ?? '',
        'execution_end_date' => $rtp->execution_end_date?->format('Y-m-d') ?? '',
        'progress_status' => $rtp->progress_status ?? 'planned',
        'communications' => $rtp->communications->map(fn($cm) => [
            'communication_media' => $cm->communication_media,
            'execution_type' => $cm->execution_type ?? 'period',
            'execution_time_label' => $cm->execution_time_label,
            'execution_date' => $cm->execution_date?->format('Y-m-d') ?? '',
            'execution_end_date' => $cm->execution_end_date?->format('Y-m-d') ?? '',
            'providers' => $cm->providers->pluck('participant_name')->values()->all() ?: [''],
            'receivers' => $cm->receivers->pluck('participant_name')->values()->all() ?: [''],
        ])->values()->all(),
    ])->values()->all();

    $initialMonitorings = $riskItem->monitorings->map(fn($m) => [
        'monitoring_method' => $m->monitoring_method,
        'responsible_name' => $m->responsible_name,
        'responsible_user_id' => $m->responsible_user_id ? (string) $m->responsible_user_id : '',
        'execution_time_label' => $m->execution_time_label,
        'execution_start_date' => $m->execution_start_date?->format('Y-m-d') ?? '',
        'execution_end_date' => $m->execution_end_date?->format('Y-m-d') ?? '',
    ])->values()->all();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-1.5 text-xs text-gray-500 mb-1">
                    <a href="{{ route('risk-management.index') }}" class="hover:text-indigo-600 font-medium">🛡️ Manajemen Risiko</a>
                    <span>/</span>
                    <a href="{{ route('risk-management.worksheets.show', $worksheet) }}" class="hover:text-indigo-600 font-medium">
                        {{ $worksheet->subUnit?->name ?? $worksheet->unit?->name }} ({{ $worksheet->year }})
                    </a>
                    <span>/</span>
                    <span>{{ $riskItem->stage->job->name }}</span>
                    <span>/</span>
                    <span class="font-semibold text-gray-700">{{ $riskItem->stage->name }}</span>
                </div>
                <h2 class="font-bold text-lg sm:text-xl text-gray-800 leading-tight">
                    Detail Analisis Risiko
                </h2>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('risk-management.worksheets.show', $worksheet) }}"
                    class="inline-flex items-center px-3.5 py-2 bg-slate-800 hover:bg-slate-700 text-white rounded-xl text-xs font-semibold uppercase tracking-wider shadow-sm transition">
                    ← Kembali ke Kertas Kerja
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-8"
        x-data="{
            activeTab: @js($activeTab ?: 'analysis'),
            matrixConfig: @js($matrixConfig),
            causes: @js($initialCauses),
            impacts: @js($initialImpacts),
            existingControls: @js($initialControls),
            controlGaps: @js($initialGaps),
            treatmentPlans: @js($initialTreatments),
            monitorings: @js($initialMonitorings),
            incidentModalOpen: false,
            incidentFormAction: @js(route('risk-management.incidents.store', $riskItem)),
            incidentFormMethod: 'POST',
            incidentForm: {
                occurred_at: '',
                occurred_time_label: '',
                follow_up_description: '',
                incident_causes: [{ risk_cause_id: '', description: '' }],
                incident_impacts: [{ risk_impact_id: '', description: '' }],
                evidence_links: [{ title: '', url: '' }]
            },
            evaluateScore(impact, likelihood) {
                const key = `${impact}-${likelihood}`;
                return this.matrixConfig.lookup[key] || { score: 0, level: '-', badge_class: 'bg-gray-100 text-gray-600 border-gray-200' };
            },
            addCause() {
                this.causes.push({ id: null, cause_description: '', source: 'Internal' });
            },
            addImpact() {
                this.impacts.push({ id: null, impact_description: '', impact_scale: 3, likelihood_scale: 3, affected_parties: [''] });
            },
            addTreatmentPlan() {
                this.treatmentPlans.push({
                    action_plan: '',
                    execution_time_label: '',
                    execution_start_date: '',
                    execution_end_date: '',
                    progress_status: 'planned',
                    communications: []
                });
            },
            addCommunication(planIdx) {
                this.treatmentPlans[planIdx].communications.push({
                    communication_media: '',
                    execution_type: 'period',
                    execution_time_label: '',
                    execution_date: '',
                    execution_end_date: '',
                    providers: [''],
                    receivers: ['']
                });
            },
            addMonitoring() {
                this.monitorings.push({
                    monitoring_method: '',
                    responsible_name: '',
                    responsible_user_id: '',
                    execution_time_label: '',
                    execution_start_date: '',
                    execution_end_date: ''
                });
            },
            openNewIncidentModal() {
                this.incidentFormAction = @js(route('risk-management.incidents.store', $riskItem));
                this.incidentFormMethod = 'POST';
                this.incidentForm = {
                    occurred_at: '',
                    occurred_time_label: '',
                    follow_up_description: '',
                    incident_causes: [{ risk_cause_id: '', description: '' }],
                    incident_impacts: [{ risk_impact_id: '', description: '' }],
                    evidence_links: [{ title: '', url: '' }]
                };
                this.incidentModalOpen = true;
            },
            openEditIncidentModal(payload) {
                this.incidentFormAction = payload.action;
                this.incidentFormMethod = 'PUT';
                this.incidentForm = payload.form;
                this.incidentModalOpen = true;
            },
            appendIdentifiedCause(causeId, causeText) {
                const emptyIdx = this.incidentForm.incident_causes.findIndex(c => !c.description.trim());
                if (emptyIdx >= 0) {
                    this.incidentForm.incident_causes[emptyIdx] = { risk_cause_id: String(causeId), description: causeText };
                } else {
                    this.incidentForm.incident_causes.push({ risk_cause_id: String(causeId), description: causeText });
                }
            },
            appendIdentifiedImpact(impactId, impactText) {
                const emptyIdx = this.incidentForm.incident_impacts.findIndex(i => !i.description.trim());
                if (emptyIdx >= 0) {
                    this.incidentForm.incident_impacts[emptyIdx] = { risk_impact_id: String(impactId), description: impactText };
                } else {
                    this.incidentForm.incident_impacts.push({ risk_impact_id: String(impactId), description: impactText });
                }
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
                    <p class="font-bold mb-1">Periksa kembali isian Anda:</p>
                    <ul class="list-disc list-inside space-y-0.5 text-xs">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Ringkasan Pernyataan Risiko --}}
            <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div class="space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold {{ $riskItem->is_controllable ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                {{ $riskItem->is_controllable ? 'Controllable (Dapat Dikendalikan)' : 'Uncontrollable (Tidak Dapat Dikendalikan)' }}
                            </span>
                            @if ($riskItem->highest_risk_score > 0)
                                <span class="px-2.5 py-0.5 rounded-lg border text-xs font-bold {{ $riskItem->highest_level_badge_class }}">
                                    Skor Tertinggi: {{ $riskItem->highest_risk_score }} · {{ $riskItem->highest_risk_level }}
                                </span>
                            @endif
                        </div>
                        <h3 class="text-lg font-bold text-gray-900">{{ $riskItem->risk_statement }}</h3>
                        <p class="text-xs text-gray-500">
                            Pekerjaan: <strong>{{ $riskItem->stage->job->name }}</strong> &bull;
                            Tahap: <strong>{{ $riskItem->stage->name }}</strong>
                        </p>
                    </div>

                    @if ($canEdit)
                        <form method="POST" action="{{ route('risk-management.risks.update', $riskItem) }}"
                            class="flex flex-wrap items-center gap-2 bg-slate-50 border border-slate-200 rounded-xl p-3">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="redirect_to" value="detail">
                            <input type="hidden" name="risk_statement" value="{{ $riskItem->risk_statement }}">
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-gray-700 cursor-pointer">
                                <input type="hidden" name="is_controllable" value="0">
                                <input type="checkbox" name="is_controllable" value="1" {{ $riskItem->is_controllable ? 'checked' : '' }}
                                    class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500">
                                <span>Controllable</span>
                            </label>
                            <button type="submit"
                                class="px-3 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold transition">
                                Ubah Status
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            {{-- 5 Tab Fokus --}}
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="border-b border-gray-200 bg-gray-50/80 px-4 pt-3 flex flex-wrap gap-2">
                    <button type="button" @click="activeTab = 'analysis'"
                        :class="activeTab === 'analysis' ? 'bg-white text-indigo-700 border-gray-200 border-b-white -mb-px shadow-sm' : 'text-gray-600 hover:text-gray-900 border-transparent'"
                        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider rounded-t-xl border transition">
                        1. Sebab &amp; Dampak (Skoring)
                    </button>
                    <button type="button" @click="activeTab = 'controls'"
                        :class="activeTab === 'controls' ? 'bg-white text-indigo-700 border-gray-200 border-b-white -mb-px shadow-sm' : 'text-gray-600 hover:text-gray-900 border-transparent'"
                        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider rounded-t-xl border transition">
                        2. Pengendalian &amp; Celah
                    </button>
                    <button type="button" @click="activeTab = 'treatments'"
                        :class="activeTab === 'treatments' ? 'bg-white text-indigo-700 border-gray-200 border-b-white -mb-px shadow-sm' : 'text-gray-600 hover:text-gray-900 border-transparent'"
                        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider rounded-t-xl border transition">
                        3. RTP &amp; Komunikasi
                    </button>
                    <button type="button" @click="activeTab = 'monitorings'"
                        :class="activeTab === 'monitorings' ? 'bg-white text-indigo-700 border-gray-200 border-b-white -mb-px shadow-sm' : 'text-gray-600 hover:text-gray-900 border-transparent'"
                        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider rounded-t-xl border transition">
                        4. Pemantauan ({{ $riskItem->monitorings->count() }})
                    </button>
                    <button type="button" @click="activeTab = 'incidents'"
                        :class="activeTab === 'incidents' ? 'bg-white text-amber-800 border-gray-200 border-b-white -mb-px shadow-sm' : 'text-gray-600 hover:text-gray-900 border-transparent'"
                        class="px-4 py-2.5 text-xs font-bold uppercase tracking-wider rounded-t-xl border transition">
                        5. Kejadian Aktual ({{ $riskItem->incidents->count() }})
                    </button>
                </div>

                {{-- TAB 1: SEBAB & SUMBER + DAMPAK, SKALA, KEMUNGKINAN, SKORING, PIHAK TERDAMPAK --}}
                <div x-show="activeTab === 'analysis'" style="display: none;" class="p-6">
                    <form method="POST" action="{{ route('risk-management.risks.analysis.sync', $riskItem) }}" class="space-y-8">
                        @csrf
                        @method('PUT')

                        {{-- Bagian 1A: Sebab & Sumber --}}
                        <div class="space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-gray-100">
                                <div>
                                    <h4 class="text-sm font-bold text-gray-900">Sebab &amp; Sumber Penyebab (`Internal` / `Eksternal`)</h4>
                                    <p class="text-xs text-gray-500">Tambahkan satu atau lebih akar penyebab risiko (teks bebas) dan tentukan sumbernya.</p>
                                </div>
                                @if ($canEdit)
                                    <button type="button" @click="addCause()"
                                        class="px-3 py-1.5 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-700 hover:bg-indigo-100 text-xs font-bold">
                                        + Tambah Sebab
                                    </button>
                                @endif
                            </div>

                            <template x-if="causes.length === 0">
                                <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-4 text-center text-xs text-gray-500">
                                    Belum ada Sebab yang dicatat.
                                </div>
                            </template>

                            <div class="space-y-3">
                                <template x-for="(cause, cIdx) in causes" :key="cIdx">
                                    <div class="rounded-xl border border-gray-200 bg-slate-50/70 p-4 grid grid-cols-1 sm:grid-cols-12 gap-3 items-start">
                                        <div class="sm:col-span-8">
                                            <label class="block text-xs font-semibold text-gray-700 mb-1" x-text="'Uraian Sebab #' + (cIdx + 1)"></label>
                                            <textarea :name="`causes[${cIdx}][cause_description]`" rows="2" x-model="cause.cause_description"
                                                {{ $canEdit ? 'required' : 'readonly' }}
                                                placeholder="Tuliskan penyebab terjadinya risiko..."
                                                class="w-full rounded-xl border-gray-300 text-sm bg-white shadow-sm"></textarea>
                                        </div>
                                        <div class="sm:col-span-3">
                                            <label class="block text-xs font-semibold text-gray-700 mb-1">Sumber</label>
                                            <select :name="`causes[${cIdx}][source]`" x-model="cause.source" {{ $canEdit ? '' : 'disabled' }}
                                                class="w-full rounded-xl border-gray-300 text-sm bg-white shadow-sm">
                                                <option value="Internal">Internal</option>
                                                <option value="Eksternal">Eksternal</option>
                                            </select>
                                        </div>
                                        @if ($canEdit)
                                            <div class="sm:col-span-1 pt-0 sm:pt-6 text-right">
                                                <button type="button" @click="causes.splice(cIdx, 1)"
                                                    class="px-2.5 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold">
                                                    Hapus
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                </template>
                            </div>
                        </div>

                        {{-- Bagian 1B: Dampak, Skala, Kemungkinan, SKORING Tabel 9, Pihak Terdampak --}}
                        <div class="space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-gray-100">
                                <div>
                                    <h4 class="text-sm font-bold text-gray-900">Dampak, Skoring Matriks 5×5 (Tabel 9) &amp; Pihak Terdampak</h4>
                                    <p class="text-xs text-gray-500">Setiap dampak dinilai dengan Skala Dampak (1–5) dan Skala Kemungkinan (1–5) serta daftar pihak terdampak (`1..N`).</p>
                                </div>
                                @if ($canEdit)
                                    <button type="button" @click="addImpact()"
                                        class="px-3 py-1.5 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-700 hover:bg-indigo-100 text-xs font-bold">
                                        + Tambah Dampak
                                    </button>
                                @endif
                            </div>

                            <template x-if="impacts.length === 0">
                                <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-4 text-center text-xs text-gray-500">
                                    Belum ada Dampak &amp; Skoring yang dicatat.
                                </div>
                            </template>

                            <div class="space-y-4">
                                <template x-for="(imp, iIdx) in impacts" :key="iIdx">
                                    <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm space-y-4">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <div class="flex items-center gap-2">
                                                <span class="px-2.5 py-0.5 rounded bg-slate-800 text-white text-xs font-bold" x-text="'Dampak #' + (iIdx + 1)"></span>
                                                <span class="px-3 py-0.5 rounded-lg border text-xs font-bold"
                                                    :class="evaluateScore(imp.impact_scale, imp.likelihood_scale).badge_class"
                                                    x-text="'SKORING: ' + evaluateScore(imp.impact_scale, imp.likelihood_scale).score + ' (' + evaluateScore(imp.impact_scale, imp.likelihood_scale).level + ')'"></span>
                                            </div>
                                            @if ($canEdit)
                                                <button type="button" @click="impacts.splice(iIdx, 1)"
                                                    class="px-2.5 py-1 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold">
                                                    Hapus Dampak
                                                </button>
                                            @endif
                                        </div>

                                        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                                            <div class="lg:col-span-6">
                                                <label class="block text-xs font-semibold text-gray-700 mb-1">Uraian Dampak</label>
                                                <textarea :name="`impacts[${iIdx}][impact_description]`" rows="2" x-model="imp.impact_description"
                                                    {{ $canEdit ? 'required' : 'readonly' }}
                                                    placeholder="Tuliskan dampak spesifik yang ditimbulkan..."
                                                    class="w-full rounded-xl border-gray-300 text-sm shadow-sm"></textarea>
                                            </div>
                                            <div class="lg:col-span-3">
                                                <label class="block text-xs font-semibold text-gray-700 mb-1">Skala Dampak (1–5)</label>
                                                <select :name="`impacts[${iIdx}][impact_scale]`" x-model.number="imp.impact_scale" {{ $canEdit ? '' : 'disabled' }}
                                                    class="w-full rounded-xl border-gray-300 text-sm shadow-sm">
                                                    @foreach (\App\Support\RiskMatrix::IMPACT_LABELS as $val => $label)
                                                        <option value="{{ $val }}">{{ $val }} — {{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="lg:col-span-3">
                                                <label class="block text-xs font-semibold text-gray-700 mb-1">Skala Kemungkinan (1–5)</label>
                                                <select :name="`impacts[${iIdx}][likelihood_scale]`" x-model.number="imp.likelihood_scale" {{ $canEdit ? '' : 'disabled' }}
                                                    class="w-full rounded-xl border-gray-300 text-sm shadow-sm">
                                                    @foreach (\App\Support\RiskMatrix::LIKELIHOOD_LABELS as $val => $label)
                                                        <option value="{{ $val }}">{{ $val }} — {{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>

                                        {{-- Sub-entitas: Pihak Terdampak 1..N --}}
                                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5 space-y-2">
                                            <div class="flex items-center justify-between">
                                                <span class="text-xs font-bold text-slate-700">Pihak Terdampak (`1..N`)</span>
                                                @if ($canEdit)
                                                    <button type="button" @click="imp.affected_parties.push('')"
                                                        class="text-xs font-semibold text-indigo-700 hover:text-indigo-900">
                                                        + Tambah Pihak Terdampak
                                                    </button>
                                                @endif
                                            </div>
                                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                                                <template x-for="(party, pIdx) in imp.affected_parties" :key="pIdx">
                                                    <div class="flex items-center gap-1.5">
                                                        <input type="text" :name="`impacts[${iIdx}][affected_parties][${pIdx}]`"
                                                            x-model="imp.affected_parties[pIdx]" {{ $canEdit ? '' : 'readonly' }}
                                                            placeholder="Contoh: Pasien / Staf Ruangan"
                                                            class="flex-1 rounded-lg border-gray-300 text-xs bg-white">
                                                        @if ($canEdit)
                                                            <button type="button" x-show="imp.affected_parties.length > 1"
                                                                @click="imp.affected_parties.splice(pIdx, 1)"
                                                                class="px-2 py-1 text-rose-600 hover:text-rose-800 text-xs font-bold">&times;</button>
                                                        @endif
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        @if ($canEdit)
                            <div class="pt-3 border-t border-gray-100 flex justify-end">
                                <button type="submit"
                                    class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider shadow-sm transition">
                                    Simpan Sebab &amp; Dampak
                                </button>
                            </div>
                        @endif
                    </form>
                </div>

                {{-- TAB 2: PENGENDALIAN YANG SUDAH ADA & CELAH PENGENDALIAN --}}
                <div x-show="activeTab === 'controls'" style="display: none;" class="p-6">
                    <form method="POST" action="{{ route('risk-management.risks.controls.sync', $riskItem) }}" class="space-y-8">
                        @csrf
                        @method('PUT')

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            {{-- Pengendalian Yang Sudah Ada --}}
                            <div class="rounded-2xl border border-gray-200 p-5 space-y-4">
                                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                                    <div>
                                        <h4 class="text-sm font-bold text-gray-900">Pengendalian Yang Sudah Ada (`1..N`)</h4>
                                        <p class="text-xs text-gray-500">SOP, checklist, atau mekanisme kontrol yang saat ini berjalan.</p>
                                    </div>
                                    @if ($canEdit)
                                        <button type="button" @click="existingControls.push('')"
                                            class="px-3 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold">
                                            + Tambah
                                        </button>
                                    @endif
                                </div>

                                <template x-if="existingControls.length === 0">
                                    <p class="text-xs text-gray-500 text-center py-4 bg-gray-50 rounded-xl border border-dashed border-gray-300">
                                        Belum ada pengendalian yang dicatat.
                                    </p>
                                </template>

                                <div class="space-y-2.5">
                                    <template x-for="(ctrl, idx) in existingControls" :key="idx">
                                        <div class="flex items-start gap-2">
                                            <span class="pt-2 text-xs font-bold text-gray-400" x-text="(idx + 1) + '.'"></span>
                                            <textarea :name="`existing_controls[${idx}]`" rows="2" x-model="existingControls[idx]"
                                                {{ $canEdit ? 'required' : 'readonly' }}
                                                placeholder="Uraikan pengendalian yang sudah berjalan..."
                                                class="flex-1 rounded-xl border-gray-300 text-sm shadow-sm"></textarea>
                                            @if ($canEdit)
                                                <button type="button" @click="existingControls.splice(idx, 1)"
                                                    class="px-2 py-1.5 rounded-lg border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold">
                                                    &times;
                                                </button>
                                            @endif
                                        </div>
                                    </template>
                                </div>
                            </div>

                            {{-- Celah Pengendalian --}}
                            <div class="rounded-2xl border border-gray-200 p-5 space-y-4">
                                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                                    <div>
                                        <h4 class="text-sm font-bold text-gray-900">Celah Pengendalian (`1..N`)</h4>
                                        <p class="text-xs text-gray-500">Kekurangan atau kelemahan pengendalian yang ada saat ini.</p>
                                    </div>
                                    @if ($canEdit)
                                        <button type="button" @click="controlGaps.push('')"
                                            class="px-3 py-1 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs font-bold">
                                            + Tambah
                                        </button>
                                    @endif
                                </div>

                                <template x-if="controlGaps.length === 0">
                                    <p class="text-xs text-gray-500 text-center py-4 bg-gray-50 rounded-xl border border-dashed border-gray-300">
                                        Belum ada celah pengendalian yang dicatat.
                                    </p>
                                </template>

                                <div class="space-y-2.5">
                                    <template x-for="(gap, idx) in controlGaps" :key="idx">
                                        <div class="flex items-start gap-2">
                                            <span class="pt-2 text-xs font-bold text-gray-400" x-text="(idx + 1) + '.'"></span>
                                            <textarea :name="`control_gaps[${idx}]`" rows="2" x-model="controlGaps[idx]"
                                                {{ $canEdit ? 'required' : 'readonly' }}
                                                placeholder="Uraikan celah pengendalian..."
                                                class="flex-1 rounded-xl border-gray-300 text-sm shadow-sm"></textarea>
                                            @if ($canEdit)
                                                <button type="button" @click="controlGaps.splice(idx, 1)"
                                                    class="px-2 py-1.5 rounded-lg border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold">
                                                    &times;
                                                </button>
                                            @endif
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>

                        @if ($canEdit)
                            <div class="pt-3 border-t border-gray-100 flex justify-end">
                                <button type="submit"
                                    class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider shadow-sm transition">
                                    Simpan Pengendalian &amp; Celah
                                </button>
                            </div>
                        @endif
                    </form>
                </div>

                {{-- TAB 3: RENCANA TINDAK PENGENDALIAN (RTP) & MEDIA/SARANA KOMUNIKASI --}}
                <div x-show="activeTab === 'treatments'" style="display: none;" class="p-6">
                    <form method="POST" action="{{ route('risk-management.risks.treatments.sync', $riskItem) }}" class="space-y-6">
                        @csrf
                        @method('PUT')

                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-100">
                            <div>
                                <h4 class="text-sm font-bold text-gray-900">Rencana Tindak Pengendalian (RTP) &amp; Sarana Komunikasi</h4>
                                <p class="text-xs text-gray-500">Setiap RTP dapat memiliki banyak Media/Sarana Komunikasi beserta banyak Penyedia &amp; Penerima Informasi.</p>
                            </div>
                            @if ($canEdit)
                                <button type="button" @click="addTreatmentPlan()"
                                    class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold">
                                    + Tambah RTP
                                </button>
                            @endif
                        </div>

                        <template x-if="treatmentPlans.length === 0">
                            <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-6 text-center text-xs text-gray-500">
                                Belum ada Rencana Tindak Pengendalian.
                            </div>
                        </template>

                        <div class="space-y-6">
                            <template x-for="(rtp, pIdx) in treatmentPlans" :key="pIdx">
                                <div class="rounded-2xl border border-indigo-200/80 bg-slate-50/50 p-5 space-y-4">
                                    <div class="flex items-center justify-between">
                                        <span class="px-2.5 py-0.5 rounded bg-indigo-600 text-white text-xs font-bold" x-text="'RTP #' + (pIdx + 1)"></span>
                                        @if ($canEdit)
                                            <button type="button" @click="treatmentPlans.splice(pIdx, 1)"
                                                class="px-2.5 py-1 rounded-lg border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold">
                                                Hapus RTP
                                            </button>
                                        @endif
                                    </div>

                                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
                                        <div class="lg:col-span-5">
                                            <label class="block text-xs font-semibold text-gray-700 mb-1">Uraian Rencana Tindak Pengendalian</label>
                                            <textarea :name="`treatment_plans[${pIdx}][action_plan]`" rows="2" x-model="rtp.action_plan"
                                                {{ $canEdit ? 'required' : 'readonly' }}
                                                class="w-full rounded-xl border-gray-300 text-sm bg-white shadow-sm"></textarea>
                                        </div>
                                        <div class="lg:col-span-3">
                                            <label class="block text-xs font-semibold text-gray-700 mb-1">Waktu Pelaksanaan (Periode/Tanggal)</label>
                                            <input type="text" :name="`treatment_plans[${pIdx}][execution_time_label]`" x-model="rtp.execution_time_label"
                                                {{ $canEdit ? 'required' : 'readonly' }}
                                                placeholder="Contoh: Triwulan II 2026"
                                                class="w-full rounded-xl border-gray-300 text-sm bg-white shadow-sm">
                                        </div>
                                        <div class="lg:col-span-2">
                                            <label class="block text-xs font-semibold text-gray-700 mb-1">Tgl Mulai (Ops.)</label>
                                            <input type="date" :name="`treatment_plans[${pIdx}][execution_start_date]`" x-model="rtp.execution_start_date"
                                                {{ $canEdit ? '' : 'readonly' }}
                                                class="w-full rounded-xl border-gray-300 text-xs bg-white shadow-sm">
                                        </div>
                                        <div class="lg:col-span-2">
                                            <label class="block text-xs font-semibold text-gray-700 mb-1">Status</label>
                                            <select :name="`treatment_plans[${pIdx}][progress_status]`" x-model="rtp.progress_status" {{ $canEdit ? '' : 'disabled' }}
                                                class="w-full rounded-xl border-gray-300 text-xs bg-white shadow-sm">
                                                <option value="planned">Direncanakan</option>
                                                <option value="in_progress">Sedang Berjalan</option>
                                                <option value="completed">Selesai</option>
                                            </select>
                                        </div>
                                    </div>

                                    {{-- Sub-entitas: Media / Bentuk Sarana Komunikasi (1..N) --}}
                                    <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3">
                                        <div class="flex items-center justify-between">
                                            <h5 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Media / Bentuk Sarana Komunikasi (`1..N`)</h5>
                                            @if ($canEdit)
                                                <button type="button" @click="addCommunication(pIdx)"
                                                    class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold">
                                                    + Tambah Media Komunikasi
                                                </button>
                                            @endif
                                        </div>

                                        <template x-if="rtp.communications.length === 0">
                                            <p class="text-xs text-gray-400 italic">Belum ada sarana komunikasi ditambahkan untuk RTP ini.</p>
                                        </template>

                                        <div class="space-y-3">
                                            <template x-for="(cm, cmIdx) in rtp.communications" :key="cmIdx">
                                                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-3">
                                                    <div class="flex items-center justify-between">
                                                        <span class="text-xs font-bold text-slate-700" x-text="'Sarana Komunikasi #' + (cmIdx + 1)"></span>
                                                        @if ($canEdit)
                                                            <button type="button" @click="rtp.communications.splice(cmIdx, 1)"
                                                                class="text-xs text-rose-600 hover:text-rose-800 font-semibold">Hapus Media</button>
                                                        @endif
                                                    </div>

                                                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                                                        <div class="sm:col-span-4">
                                                            <label class="block text-[11px] font-semibold text-gray-700 mb-1">Media / Bentuk Sarana</label>
                                                            <input type="text" :name="`treatment_plans[${pIdx}][communications][${cmIdx}][communication_media]`"
                                                                x-model="cm.communication_media" {{ $canEdit ? 'required' : 'readonly' }}
                                                                placeholder="Contoh: Rapat Unit / Surat Edaran / WA Grup"
                                                                class="w-full rounded-lg border-gray-300 text-xs bg-white">
                                                        </div>
                                                        <div class="sm:col-span-3">
                                                            <label class="block text-[11px] font-semibold text-gray-700 mb-1">Tipe Waktu</label>
                                                            <select :name="`treatment_plans[${pIdx}][communications][${cmIdx}][execution_type]`"
                                                                x-model="cm.execution_type" {{ $canEdit ? '' : 'disabled' }}
                                                                class="w-full rounded-lg border-gray-300 text-xs bg-white">
                                                                <option value="period">Periode / Keterangan Waktu</option>
                                                                <option value="date">Tanggal Tunggal</option>
                                                                <option value="date_range">Rentang Tanggal</option>
                                                            </select>
                                                        </div>
                                                        <div class="sm:col-span-5" x-show="cm.execution_type === 'period'">
                                                            <label class="block text-[11px] font-semibold text-gray-700 mb-1">Keterangan Periode Waktu</label>
                                                            <input type="text" :name="`treatment_plans[${pIdx}][communications][${cmIdx}][execution_time_label]`"
                                                                x-model="cm.execution_time_label" {{ $canEdit ? '' : 'readonly' }}
                                                                placeholder="Contoh: Setiap Awal Bulan / Semester I"
                                                                class="w-full rounded-lg border-gray-300 text-xs bg-white">
                                                        </div>
                                                        <div class="sm:col-span-5 grid grid-cols-2 gap-2" x-show="cm.execution_type !== 'period'">
                                                            <div>
                                                                <label class="block text-[11px] font-semibold text-gray-700 mb-1">Tanggal</label>
                                                                <input type="date" :name="`treatment_plans[${pIdx}][communications][${cmIdx}][execution_date]`"
                                                                    x-model="cm.execution_date" {{ $canEdit ? '' : 'readonly' }}
                                                                    class="w-full rounded-lg border-gray-300 text-xs bg-white">
                                                            </div>
                                                            <div x-show="cm.execution_type === 'date_range'">
                                                                <label class="block text-[11px] font-semibold text-gray-700 mb-1">Sampai Tanggal</label>
                                                                <input type="date" :name="`treatment_plans[${pIdx}][communications][${cmIdx}][execution_end_date]`"
                                                                    x-model="cm.execution_end_date" {{ $canEdit ? '' : 'readonly' }}
                                                                    class="w-full rounded-lg border-gray-300 text-xs bg-white">
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-2 border-t border-slate-200">
                                                        {{-- Penyedia Informasi (1..N) --}}
                                                        <div class="space-y-1.5">
                                                            <div class="flex items-center justify-between">
                                                                <span class="text-[11px] font-bold text-indigo-800">Penyedia Informasi (`1..N`)</span>
                                                                @if ($canEdit)
                                                                    <button type="button" @click="cm.providers.push('')"
                                                                        class="text-[11px] font-semibold text-indigo-700 hover:underline">+ Tambah</button>
                                                                @endif
                                                            </div>
                                                            <template x-for="(prov, prIdx) in cm.providers" :key="prIdx">
                                                                <div class="flex items-center gap-1">
                                                                    <input type="text"
                                                                        :name="`treatment_plans[${pIdx}][communications][${cmIdx}][providers][${prIdx}]`"
                                                                        x-model="cm.providers[prIdx]" {{ $canEdit ? '' : 'readonly' }}
                                                                        placeholder="Nama / Jabatan Penyedia"
                                                                        class="flex-1 rounded-lg border-gray-300 text-xs bg-white">
                                                                    @if ($canEdit)
                                                                        <button type="button" x-show="cm.providers.length > 1" @click="cm.providers.splice(prIdx, 1)"
                                                                            class="text-rose-600 px-1.5 text-xs font-bold">&times;</button>
                                                                    @endif
                                                                </div>
                                                            </template>
                                                        </div>

                                                        {{-- Penerima Informasi (1..N) --}}
                                                        <div class="space-y-1.5">
                                                            <div class="flex items-center justify-between">
                                                                <span class="text-[11px] font-bold text-emerald-800">Penerima Informasi (`1..N`)</span>
                                                                @if ($canEdit)
                                                                    <button type="button" @click="cm.receivers.push('')"
                                                                        class="text-[11px] font-semibold text-emerald-700 hover:underline">+ Tambah</button>
                                                                @endif
                                                            </div>
                                                            <template x-for="(recv, rcIdx) in cm.receivers" :key="rcIdx">
                                                                <div class="flex items-center gap-1">
                                                                    <input type="text"
                                                                        :name="`treatment_plans[${pIdx}][communications][${cmIdx}][receivers][${rcIdx}]`"
                                                                        x-model="cm.receivers[rcIdx]" {{ $canEdit ? '' : 'readonly' }}
                                                                        placeholder="Nama / Jabatan / Unit Penerima"
                                                                        class="flex-1 rounded-lg border-gray-300 text-xs bg-white">
                                                                    @if ($canEdit)
                                                                        <button type="button" x-show="cm.receivers.length > 1" @click="cm.receivers.splice(rcIdx, 1)"
                                                                            class="text-rose-600 px-1.5 text-xs font-bold">&times;</button>
                                                                    @endif
                                                                </div>
                                                            </template>
                                                        </div>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        @if ($canEdit)
                            <div class="pt-3 border-t border-gray-100 flex justify-end">
                                <button type="submit"
                                    class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider shadow-sm transition">
                                    Simpan RTP &amp; Sarana Komunikasi
                                </button>
                            </div>
                        @endif
                    </form>
                </div>

                {{-- TAB 4: METODE PEMANTAUAN, PENANGGUNG JAWAB & WAKTU PELAKSANAAN (1..N) --}}
                <div x-show="activeTab === 'monitorings'" style="display: none;" class="p-6">
                    <form method="POST" action="{{ route('risk-management.risks.monitorings.sync', $riskItem) }}" class="space-y-6">
                        @csrf
                        @method('PUT')

                        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-100">
                            <div>
                                <h4 class="text-sm font-bold text-gray-900">Pemantauan Risiko (`1..N` Berkala / Berlapis)</h4>
                                <p class="text-xs text-gray-500">Isikan metode pemantauan, penanggung jawab (PJ), serta waktu pelaksanaan.</p>
                            </div>
                            @if ($canEdit)
                                <button type="button" @click="addMonitoring()"
                                    class="px-3.5 py-2 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-700 hover:bg-indigo-100 text-xs font-bold">
                                    + Tambah Pemantauan
                                </button>
                            @endif
                        </div>

                        <template x-if="monitorings.length === 0">
                            <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-6 text-center text-xs text-gray-500">
                                Belum ada metode pemantauan yang tercatat.
                            </div>
                        </template>

                        <div class="space-y-4">
                            <template x-for="(mon, mIdx) in monitorings" :key="mIdx">
                                <div class="rounded-2xl border border-gray-200 bg-slate-50/70 p-4 space-y-3">
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-bold text-slate-700" x-text="'Pemantauan #' + (mIdx + 1)"></span>
                                        @if ($canEdit)
                                            <button type="button" @click="monitorings.splice(mIdx, 1)"
                                                class="text-xs font-semibold text-rose-600 hover:text-rose-800">Hapus</button>
                                        @endif
                                    </div>

                                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
                                        <div class="lg:col-span-5">
                                            <label class="block text-xs font-semibold text-gray-700 mb-1">Metode Pemantauan</label>
                                            <textarea :name="`monitorings[${mIdx}][monitoring_method]`" rows="2" x-model="mon.monitoring_method"
                                                {{ $canEdit ? 'required' : 'readonly' }}
                                                placeholder="Contoh: Audit checklist harian / Evaluasi log bulanan"
                                                class="w-full rounded-xl border-gray-300 text-sm bg-white shadow-sm"></textarea>
                                        </div>
                                        <div class="lg:col-span-4 space-y-1.5">
                                            <label class="block text-xs font-semibold text-gray-700">Penanggung Jawab</label>
                                            <input type="text" :name="`monitorings[${mIdx}][responsible_name]`" x-model="mon.responsible_name"
                                                {{ $canEdit ? 'required' : 'readonly' }}
                                                placeholder="Nama / Jabatan Penanggung Jawab"
                                                class="w-full rounded-xl border-gray-300 text-sm bg-white shadow-sm">
                                            @if ($canEdit && $unitUsers->isNotEmpty())
                                                <select :name="`monitorings[${mIdx}][responsible_user_id]`" x-model="mon.responsible_user_id"
                                                    @change="if ($event.target.value) { mon.responsible_name = $event.target.options[$event.target.selectedIndex].dataset.name; }"
                                                    class="w-full rounded-lg border-gray-300 text-xs bg-white text-gray-600">
                                                    <option value="">-- Atau pilih akun user terkait (opsional) --</option>
                                                    @foreach ($unitUsers as $u)
                                                        <option value="{{ $u->id }}" data-name="{{ $u->name }}{{ $u->jabatan ? ' (' . $u->jabatan . ')' : '' }}">
                                                            {{ $u->name }}{{ $u->jabatan ? ' · ' . $u->jabatan : '' }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            @endif
                                        </div>
                                        <div class="lg:col-span-3 space-y-1.5">
                                            <label class="block text-xs font-semibold text-gray-700">Waktu Pelaksanaan</label>
                                            <input type="text" :name="`monitorings[${mIdx}][execution_time_label]`" x-model="mon.execution_time_label"
                                                {{ $canEdit ? 'required' : 'readonly' }}
                                                placeholder="Contoh: Bulanan / Setiap Tanggal 25"
                                                class="w-full rounded-xl border-gray-300 text-sm bg-white shadow-sm">
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        @if ($canEdit)
                            <div class="pt-3 border-t border-gray-100 flex justify-end">
                                <button type="submit"
                                    class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider shadow-sm transition">
                                    Simpan Metode Pemantauan
                                </button>
                            </div>
                        @endif
                    </form>
                </div>

                {{-- TAB 5: KEJADIAN AKTUAL (WAKTU KEJADIAN 1..N) --}}
                <div x-show="activeTab === 'incidents'" style="display: none;" class="p-6 space-y-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-100">
                        <div>
                            <h4 class="text-sm font-bold text-gray-900">Catatan Kejadian Risiko Aktual (`Waktu Kejadian` 1..N)</h4>
                            <p class="text-xs text-gray-500">Catat realisasi saat risiko benar-benar terjadi, sebab aktual, dampak aktual, Link Data Dukung, dan tindak lanjutnya.</p>
                        </div>
                        @if ($canEdit)
                            <button type="button" @click="openNewIncidentModal()"
                                class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold uppercase tracking-wider shadow-sm">
                                + Catat Kejadian Baru
                            </button>
                        @endif
                    </div>

                    @forelse ($riskItem->incidents as $incIndex => $incident)
                        @php
                            $editPayload = [
                                'action' => route('risk-management.incidents.update', $incident),
                                'form' => [
                                    'occurred_at' => $incident->occurred_at?->format('Y-m-d\TH:i') ?? '',
                                    'occurred_time_label' => $incident->occurred_time_label ?? '',
                                    'follow_up_description' => $incident->follow_up_description ?? '',
                                    'incident_causes' => $incident->causes->map(fn($c) => [
                                        'risk_cause_id' => $c->risk_cause_id ? (string) $c->risk_cause_id : '',
                                        'description' => $c->description,
                                    ])->values()->all() ?: [['risk_cause_id' => '', 'description' => '']],
                                    'incident_impacts' => $incident->impacts->map(fn($i) => [
                                        'risk_impact_id' => $i->risk_impact_id ? (string) $i->risk_impact_id : '',
                                        'description' => $i->description,
                                    ])->values()->all() ?: [['risk_impact_id' => '', 'description' => '']],
                                    'evidence_links' => $incident->evidences->map(fn($e) => [
                                        'title' => $e->title ?? '',
                                        'url' => $e->url ?? '',
                                    ])->values()->all() ?: [['title' => '', 'url' => '']],
                                ],
                            ];
                        @endphp
                        <div class="rounded-2xl border border-amber-200 bg-amber-50/30 p-5 space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="px-2.5 py-0.5 rounded bg-amber-600 text-white text-xs font-bold">
                                        Kejadian #{{ $incIndex + 1 }}
                                    </span>
                                    <span class="text-sm font-bold text-gray-900">{{ $incident->occurred_display }}</span>
                                </div>

                                @if ($canEdit)
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="openEditIncidentModal(@js($editPayload))"
                                            class="px-3 py-1 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-xs font-semibold">
                                            ✏️ Edit
                                        </button>
                                        <form method="POST" action="{{ route('risk-management.incidents.destroy', $incident) }}"
                                            onsubmit="return confirm('Hapus catatan kejadian aktual ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="px-3 py-1 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold">
                                                Hapus
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                                <div class="rounded-xl bg-white border border-gray-200 p-3.5 space-y-1.5">
                                    <div class="font-bold text-gray-800">Sebab Aktual (`1..N`)</div>
                                    <ul class="list-disc list-inside space-y-0.5 text-gray-700">
                                        @forelse ($incident->causes as $ic)
                                            <li>{{ $ic->description }}</li>
                                        @empty
                                            <li class="list-none text-gray-400">Tidak ada rincian sebab.</li>
                                        @endforelse
                                    </ul>
                                </div>
                                <div class="rounded-xl bg-white border border-gray-200 p-3.5 space-y-1.5">
                                    <div class="font-bold text-gray-800">Dampak Aktual (`1..N`)</div>
                                    <ul class="list-disc list-inside space-y-0.5 text-gray-700">
                                        @forelse ($incident->impacts as $ii)
                                            <li>{{ $ii->description }}</li>
                                        @empty
                                            <li class="list-none text-gray-400">Tidak ada rincian dampak.</li>
                                        @endforelse
                                    </ul>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                                <div class="rounded-xl bg-white border border-gray-200 p-3.5 space-y-1.5">
                                    <div class="font-bold text-gray-800">Link Data Dukung</div>
                                    @forelse ($incident->evidences as $ev)
                                        <div>
                                            <a href="{{ $ev->displayUrl() }}" target="_blank" rel="noopener noreferrer"
                                                class="text-indigo-600 hover:underline font-medium break-all">
                                                🔗 {{ $ev->displayLabel() }}
                                            </a>
                                        </div>
                                    @empty
                                        <span class="text-gray-400">Belum ada tautan data dukung.</span>
                                    @endforelse
                                </div>
                                <div class="rounded-xl bg-white border border-gray-200 p-3.5 space-y-1.5">
                                    <div class="font-bold text-gray-800">Uraian Tindak Lanjut</div>
                                    <p class="text-gray-700 whitespace-pre-line">{{ $incident->follow_up_description ?: '-' }}</p>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-6 text-center text-xs text-gray-500">
                            Belum ada kejadian risiko aktual yang tercatat untuk risiko ini.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- MODAL TAMBAH / EDIT KEJADIAN AKTUAL --}}
        @if ($canEdit)
            <div x-show="incidentModalOpen" style="display: none;"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                <div @click.away="incidentModalOpen = false"
                    class="bg-white rounded-2xl shadow-xl max-w-3xl w-full max-h-[90vh] overflow-y-auto">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between sticky top-0 bg-white">
                        <h3 class="text-base font-bold text-gray-900"
                            x-text="incidentFormMethod === 'POST' ? 'Catat Kejadian Risiko Baru' : 'Edit Catatan Kejadian Risiko'"></h3>
                        <button type="button" @click="incidentModalOpen = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">&times;</button>
                    </div>

                    <form method="POST" :action="incidentFormAction" class="p-6 space-y-5">
                        @csrf
                        <input type="hidden" name="_method" :value="incidentFormMethod">

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal &amp; Jam Kejadian</label>
                                <input type="datetime-local" name="occurred_at" x-model="incidentForm.occurred_at"
                                    class="w-full rounded-xl border-gray-300 text-sm shadow-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Keterangan Waktu (Opsional / Periode)</label>
                                <input type="text" name="occurred_time_label" x-model="incidentForm.occurred_time_label"
                                    placeholder="Contoh: Shift Malam / Minggu ke-2"
                                    class="w-full rounded-xl border-gray-300 text-sm shadow-sm">
                            </div>
                        </div>

                        {{-- Sebab Aktual --}}
                        <div class="rounded-xl border border-gray-200 bg-slate-50 p-4 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-bold text-gray-800">Sebab Kejadian (`1..N`)</span>
                                <div class="flex flex-wrap gap-1.5">
                                    @if ($riskItem->causes->isNotEmpty())
                                        <select @change="if($event.target.value){ const opt = $event.target.options[$event.target.selectedIndex]; appendIdentifiedCause($event.target.value, opt.dataset.desc); $event.target.value=''; }"
                                            class="rounded-lg border-indigo-200 bg-indigo-50 text-indigo-800 text-[11px] font-semibold">
                                            <option value="">+ Salin dari Sebab Teridentifikasi</option>
                                            @foreach ($riskItem->causes as $rc)
                                                <option value="{{ $rc->id }}" data-desc="{{ $rc->cause_description }}">
                                                    [{{ $rc->source }}] {{ \Illuminate\Support\Str::limit($rc->cause_description, 50) }}
                                                </option>
                                            @endforeach
                                        </select>
                                    @endif
                                    <button type="button" @click="incidentForm.incident_causes.push({ risk_cause_id: '', description: '' })"
                                        class="px-2.5 py-1 rounded-lg bg-white border border-gray-300 text-xs font-semibold">
                                        + Baris Baru
                                    </button>
                                </div>
                            </div>
                            <template x-for="(ic, idx) in incidentForm.incident_causes" :key="idx">
                                <div class="flex items-center gap-2">
                                    <input type="hidden" :name="`incident_causes[${idx}][risk_cause_id]`" x-model="ic.risk_cause_id">
                                    <input type="text" :name="`incident_causes[${idx}][description]`" x-model="ic.description"
                                        placeholder="Uraikan sebab aktual kejadian..."
                                        class="flex-1 rounded-lg border-gray-300 text-xs bg-white">
                                    <button type="button" x-show="incidentForm.incident_causes.length > 1"
                                        @click="incidentForm.incident_causes.splice(idx, 1)"
                                        class="text-rose-600 font-bold text-xs px-1.5">&times;</button>
                                </div>
                            </template>
                        </div>

                        {{-- Dampak Aktual --}}
                        <div class="rounded-xl border border-gray-200 bg-slate-50 p-4 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-bold text-gray-800">Dampak Kejadian (`1..N`)</span>
                                <div class="flex flex-wrap gap-1.5">
                                    @if ($riskItem->impacts->isNotEmpty())
                                        <select @change="if($event.target.value){ const opt = $event.target.options[$event.target.selectedIndex]; appendIdentifiedImpact($event.target.value, opt.dataset.desc); $event.target.value=''; }"
                                            class="rounded-lg border-indigo-200 bg-indigo-50 text-indigo-800 text-[11px] font-semibold">
                                            <option value="">+ Salin dari Dampak Teridentifikasi</option>
                                            @foreach ($riskItem->impacts as $ri)
                                                <option value="{{ $ri->id }}" data-desc="{{ $ri->impact_description }}">
                                                    {{ \Illuminate\Support\Str::limit($ri->impact_description, 50) }} (Skor {{ $ri->risk_score }})
                                                </option>
                                            @endforeach
                                        </select>
                                    @endif
                                    <button type="button" @click="incidentForm.incident_impacts.push({ risk_impact_id: '', description: '' })"
                                        class="px-2.5 py-1 rounded-lg bg-white border border-gray-300 text-xs font-semibold">
                                        + Baris Baru
                                    </button>
                                </div>
                            </div>
                            <template x-for="(ii, idx) in incidentForm.incident_impacts" :key="idx">
                                <div class="flex items-center gap-2">
                                    <input type="hidden" :name="`incident_impacts[${idx}][risk_impact_id]`" x-model="ii.risk_impact_id">
                                    <input type="text" :name="`incident_impacts[${idx}][description]`" x-model="ii.description"
                                        placeholder="Uraikan dampak aktual kejadian..."
                                        class="flex-1 rounded-lg border-gray-300 text-xs bg-white">
                                    <button type="button" x-show="incidentForm.incident_impacts.length > 1"
                                        @click="incidentForm.incident_impacts.splice(idx, 1)"
                                        class="text-rose-600 font-bold text-xs px-1.5">&times;</button>
                                </div>
                            </template>
                        </div>

                        {{-- Link Data Dukung (Arsitektur risk_incident_evidences siap multi-upload di masa depan) --}}
                        <div class="rounded-xl border border-indigo-100 bg-indigo-50/40 p-4 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <div>
                                    <span class="text-xs font-bold text-gray-800">Link Data Dukung</span>
                                    <p class="text-[11px] text-gray-500">Masukkan tautan URL bukti dukung (struktur data sudah siap dikembangkan untuk multi-unggah berkas di masa depan).</p>
                                </div>
                                <button type="button" @click="incidentForm.evidence_links.push({ title: '', url: '' })"
                                    class="px-2.5 py-1 rounded-lg bg-white border border-indigo-200 text-indigo-700 text-xs font-semibold">
                                    + Tambah Link
                                </button>
                            </div>
                            <template x-for="(ev, idx) in incidentForm.evidence_links" :key="idx">
                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                                    <div class="sm:col-span-4">
                                        <input type="text" :name="`evidence_links[${idx}][title]`" x-model="ev.title"
                                            placeholder="Judul/Label (Opsional)"
                                            class="w-full rounded-lg border-gray-300 text-xs bg-white">
                                    </div>
                                    <div class="sm:col-span-7">
                                        <input type="url" :name="`evidence_links[${idx}][url]`" x-model="ev.url"
                                            placeholder="https://drive.google.com/..."
                                            class="w-full rounded-lg border-gray-300 text-xs bg-white">
                                    </div>
                                    <div class="sm:col-span-1 text-right">
                                        <button type="button" x-show="incidentForm.evidence_links.length > 1"
                                            @click="incidentForm.evidence_links.splice(idx, 1)"
                                            class="text-rose-600 font-bold text-xs px-1.5">&times;</button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Uraian Tindak Lanjut</label>
                            <textarea name="follow_up_description" rows="3" x-model="incidentForm.follow_up_description"
                                placeholder="Langkah perbaikan / penanganan yang dilakukan setelah kejadian..."
                                class="w-full rounded-xl border-gray-300 text-sm shadow-sm"></textarea>
                        </div>

                        <div class="pt-3 border-t border-gray-100 flex justify-end gap-2">
                            <button type="button" @click="incidentModalOpen = false"
                                class="px-4 py-2 rounded-xl border border-gray-300 text-xs font-semibold">Batal</button>
                            <button type="submit"
                                class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold uppercase tracking-wider">
                                Simpan Kejadian
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
