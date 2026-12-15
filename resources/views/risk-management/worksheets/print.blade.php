<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kertas Kerja Manajemen Risiko - {{ $worksheet->subUnit?->name ?? $worksheet->unit?->name }} ({{ $worksheet->year }})</title>
    <style>
        body { font-family: sans-serif; font-size: 9pt; color: #111827; margin: 0; padding: {{ $isPdfRender ? '0' : '16px' }}; }
        .no-print { background: #1e293b; color: #fff; padding: 10px 16px; margin-bottom: 16px; border-radius: 8px; display: flex; justify-content: space-between; align-items: center; }
        .no-print a, .no-print button { background: #4f46e5; color: #fff; border: none; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: bold; text-decoration: none; cursor: pointer; margin-left: 6px; }
        .header-box { border-bottom: 2px solid #1e293b; padding-bottom: 8px; margin-bottom: 12px; }
        .header-title { font-size: 13pt; font-weight: bold; margin: 0 0 4px 0; }
        .meta { font-size: 8.5pt; color: #374151; }
        table.register { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.register thead { display: table-header-group; }
        table.register tfoot { display: table-footer-group; }
        table.register tbody tr { page-break-inside: avoid; break-inside: avoid; }
        table.register th, table.register td { border: 1px solid #94a3b8; padding: 5px; vertical-align: top; text-align: left; font-size: 7.8pt; }
        table.register th { background-color: #f1f5f9; font-weight: bold; color: #0f172a; }
        table.register tr.row-job-start td { border-top: 2px solid #475569; }
        table.register td.cell-group-start { border-bottom: 0 none !important; }
        table.register td.cell-group-mid { border-top: 0 none !important; border-bottom: 0 none !important; }
        table.register td.cell-group-end { border-top: 0 none !important; }
        .badge { display: inline-block; padding: 2px 5px; border-radius: 3px; font-weight: bold; font-size: 7.2pt; }
        .list-item { margin-bottom: 3px; }
        @if (!$isPdfRender)
            @page { size: A4 landscape; margin: 10mm; }
            @media print {
                body { padding: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                .no-print { display: none; }
                table.register thead { display: table-header-group; }
                table.register tfoot { display: table-footer-group; }
                table.register tbody tr { page-break-inside: avoid; break-inside: avoid; }
            }
        @endif
    </style>
</head>
<body>
    @if (!$isPdfRender)
        <div class="no-print">
            <div><strong>Pratinjau Cetak Kertas Kerja Manajemen Risiko</strong></div>
            <div>
                <button type="button" onclick="window.print()">🖨️ Cetak Halaman</button>
                <a href="{{ route('risk-management.worksheets.pdf', $worksheet) }}">📄 Unduh PDF</a>
                <a href="{{ route('risk-management.worksheets.show', $worksheet) }}" style="background:#475569;">← Kembali</a>
            </div>
        </div>
    @endif

    <div class="header-box">
        <div class="header-title">KERTAS KERJA MANAJEMEN RISIKO SUB UNIT</div>
        <div class="meta">
            <strong>Judul:</strong> {{ $worksheet->title }} &nbsp;|&nbsp;
            <strong>Sub Unit / Unit:</strong> {{ $worksheet->organization_display }} &nbsp;|&nbsp;
            <strong>Tahun:</strong> {{ $worksheet->year }}
        </div>
    </div>

    <table class="register">
        <thead>
            <tr>
                <th style="width:9%;">Pekerjaan</th>
                <th style="width:9%;">Tahap</th>
                <th style="width:11%;">Risiko &amp; Kendali</th>
                <th style="width:10%;">Sebab &amp; Sumber</th>
                <th style="width:14%;">Dampak, Skoring (Tabel 9) &amp; Pihak Terdampak</th>
                <th style="width:10%;">Pengendalian Ada &amp; Celah</th>
                <th style="width:14%;">RTP &amp; Sarana Komunikasi</th>
                <th style="width:10%;">Pemantauan</th>
                <th style="width:13%;">Kejadian Aktual &amp; Tindak Lanjut</th>
            </tr>
        </thead>
        <tbody>
            @php
                $groupCellClass = static function (int $index, int $total): string {
                    if ($total <= 1) {
                        return '';
                    }
                    if ($index === 0) {
                        return 'cell-group-start';
                    }
                    if ($index === $total - 1) {
                        return 'cell-group-end';
                    }

                    return 'cell-group-mid';
                };
            @endphp

            @forelse ($worksheet->jobs as $job)
                @php
                    $jobTotalRows = $job->stages->isEmpty()
                        ? 1
                        : $job->stages->sum(fn ($s) => max(1, $s->riskItems->count()));
                    $jobRowIndex = 0;
                @endphp

                @forelse ($job->stages as $stage)
                    @php
                        $stageTotalRows = max(1, $stage->riskItems->count());
                        $stageRowIndex = 0;
                    @endphp

                    @forelse ($stage->riskItems as $risk)
                        @php
                            $jobCellClass = $groupCellClass($jobRowIndex, $jobTotalRows);
                            $stageCellClass = $groupCellClass($stageRowIndex, $stageTotalRows);
                            $isJobStart = $jobRowIndex === 0;
                            $isStageStart = $stageRowIndex === 0;
                        @endphp
                        <tr @if ($isJobStart) class="row-job-start" @endif>
                            <td @if ($jobCellClass !== '') class="{{ $jobCellClass }}" @endif>
                                @if ($isJobStart)
                                    <strong>{{ $job->name }}</strong>
                                @else
                                    &nbsp;
                                @endif
                            </td>
                            <td @if ($stageCellClass !== '') class="{{ $stageCellClass }}" @endif>
                                @if ($isStageStart)
                                    {{ $stage->name }}
                                @else
                                    &nbsp;
                                @endif
                            </td>
                            <td>
                                <div>{{ $risk->risk_statement }}</div>
                                <div style="margin-top:4px;">
                                    <span class="badge" style="background:{{ $risk->is_controllable ? '#dcfce7' : '#fef3c7' }};color:{{ $risk->is_controllable ? '#166534' : '#92400e' }};">
                                        {{ $risk->is_controllable ? 'Controllable' : 'Uncontrollable' }}
                                    </span>
                                </div>
                            </td>
                            <td>
                                @foreach ($risk->causes as $idx => $c)
                                    <div class="list-item">{{ $idx + 1 }}. [<strong>{{ $c->source }}</strong>] {{ $c->cause_description }}</div>
                                @endforeach
                            </td>
                            <td>
                                @foreach ($risk->impacts as $idx => $imp)
                                    @php
                                        $hex = \App\Support\RiskMatrix::hexForScore($imp->risk_score);
                                        $textCol = $imp->risk_score >= 20 || $imp->risk_score <= 5 ? '#ffffff' : '#0f172a';
                                        $parties = $imp->affectedParties->pluck('party_name')->implode(', ');
                                    @endphp
                                    <div class="list-item">
                                        {{ $idx + 1 }}. {{ $imp->impact_description }}<br>
                                        <span class="badge" style="background:{{ $hex }};color:{{ $textCol }};">
                                            D={{ $imp->impact_scale }}, K={{ $imp->likelihood_scale }} | Skor {{ $imp->risk_score }} ({{ $imp->risk_level }})
                                        </span>
                                        @if ($parties)
                                            <br><span style="color:#475569;">Pihak: {{ $parties }}</span>
                                        @endif
                                    </div>
                                @endforeach
                            </td>
                            <td>
                                @if ($risk->existingControls->isNotEmpty())
                                    <strong>Sudah Ada:</strong>
                                    @foreach ($risk->existingControls as $idx => $ec)
                                        <div class="list-item">{{ $idx + 1 }}. {{ $ec->description }}</div>
                                    @endforeach
                                @endif
                                @if ($risk->controlGaps->isNotEmpty())
                                    <strong>Celah:</strong>
                                    @foreach ($risk->controlGaps as $idx => $cg)
                                        <div class="list-item">{{ $idx + 1 }}. {{ $cg->description }}</div>
                                    @endforeach
                                @endif
                            </td>
                            <td>
                                @foreach ($risk->treatmentPlans as $idx => $rtp)
                                    <div class="list-item">
                                        <strong>{{ $idx + 1 }}. {{ $rtp->action_plan }}</strong> ({{ $rtp->execution_time_label }})
                                        @foreach ($rtp->communications as $cm)
                                            <div style="margin-left:6px;color:#334155;">
                                                • {{ $cm->communication_media }} [{{ $cm->formatted_execution_time }}]
                                                @if ($cm->providers->isNotEmpty())
                                                    | Penyedia: {{ $cm->providers->pluck('participant_name')->implode(', ') }}
                                                @endif
                                                @if ($cm->receivers->isNotEmpty())
                                                    | Penerima: {{ $cm->receivers->pluck('participant_name')->implode(', ') }}
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endforeach
                            </td>
                            <td>
                                @foreach ($risk->monitorings as $idx => $mon)
                                    <div class="list-item">
                                        {{ $idx + 1 }}. {{ $mon->monitoring_method }}<br>
                                        <span style="color:#475569;">PJ: {{ $mon->responsible_name }} ({{ $mon->execution_time_label }})</span>
                                    </div>
                                @endforeach
                            </td>
                            <td>
                                @foreach ($risk->incidents as $idx => $inc)
                                    <div class="list-item">
                                        <strong>{{ $idx + 1 }}. {{ $inc->occurred_display }}</strong><br>
                                        @if ($inc->causes->isNotEmpty())
                                            Sebab: {{ $inc->causes->pluck('description')->implode('; ') }}<br>
                                        @endif
                                        @if ($inc->impacts->isNotEmpty())
                                            Dampak: {{ $inc->impacts->pluck('description')->implode('; ') }}<br>
                                        @endif
                                        @if ($inc->evidences->isNotEmpty())
                                            Bukti: {{ $inc->evidences->map(fn($e) => $e->displayUrl())->filter()->implode(', ') }}<br>
                                        @endif
                                        @if ($inc->follow_up_description)
                                            Tindak lanjut: {{ $inc->follow_up_description }}
                                        @endif
                                    </div>
                                @endforeach
                            </td>
                        </tr>
                        @php
                            $jobRowIndex++;
                            $stageRowIndex++;
                        @endphp
                    @empty
                        @php
                            $jobCellClass = $groupCellClass($jobRowIndex, $jobTotalRows);
                            $isJobStart = $jobRowIndex === 0;
                        @endphp
                        <tr @if ($isJobStart) class="row-job-start" @endif>
                            <td @if ($jobCellClass !== '') class="{{ $jobCellClass }}" @endif>
                                @if ($isJobStart)
                                    <strong>{{ $job->name }}</strong>
                                @else
                                    &nbsp;
                                @endif
                            </td>
                            <td>{{ $stage->name }}</td>
                            <td colspan="7" style="color:#64748b;">Belum ada risiko pada tahap ini.</td>
                        </tr>
                        @php
                            $jobRowIndex++;
                        @endphp
                    @endforelse
                @empty
                    <tr class="row-job-start">
                        <td><strong>{{ $job->name }}</strong></td>
                        <td colspan="8" style="color:#64748b;">Belum ada tahap pada pekerjaan ini.</td>
                    </tr>
                @endforelse
            @empty
                <tr>
                    <td colspan="9" style="text-align:center;color:#64748b;padding:12px;">Belum ada data Kertas Kerja.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
