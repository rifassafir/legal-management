<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- The browser uses the title as the suggested file name in "Save as PDF". --}}
    <title>{{ $pdfFilename }}</title>
    <style>
        @page { size: A4; margin: 16mm 14mm 18mm; }

        :root {
            --ink: #111827; --muted: #6b7280; --line: #e5e7eb; --soft: #f9fafb;
            --brand: #0B6E4F; --brand-soft: #e7f3ee; --warn: #92400e; --warn-soft: #fef3c7;
        }
        * { box-sizing: border-box; }
        html { background: #e5e7eb; }
        body {
            margin: 0; color: var(--ink); background: #e5e7eb;
            font: 13px/1.5 "Segoe UI", "Helvetica Neue", Arial, sans-serif;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }

        /* Screen-only toolbar */
        .toolbar {
            position: sticky; top: 0; z-index: 10; display: flex; gap: 8px; align-items: center;
            justify-content: space-between; flex-wrap: wrap;
            padding: 10px 16px; background: #fff; border-bottom: 1px solid var(--line);
        }
        .toolbar .hint { color: var(--muted); font-size: 12px; }
        .toolbar .actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn {
            display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 8px;
            font: 600 13px/1 inherit; text-decoration: none; cursor: pointer; border: 1px solid var(--line);
            background: #fff; color: var(--ink);
        }
        .btn-primary { background: var(--brand); border-color: var(--brand); color: #fff; }
        .btn:focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; }

        /* The A4 sheet */
        .sheet {
            width: 210mm; max-width: calc(100% - 32px); min-height: 297mm; margin: 20px auto;
            padding: 16mm 14mm; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,.12);
        }

        header.doc { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;
            padding-bottom: 12px; border-bottom: 3px solid var(--brand); }
        .brand { font-size: 18px; font-weight: 800; color: var(--brand); letter-spacing: -.01em; }
        .brand small { display: block; font-size: 11px; font-weight: 500; color: var(--muted); letter-spacing: 0; }
        h1 { margin: 0; font-size: 20px; text-align: right; }
        .meta-right { text-align: right; color: var(--muted); font-size: 11px; }

        .details { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px 16px;
            margin: 16px 0; padding: 12px 14px; background: var(--soft); border: 1px solid var(--line); border-radius: 8px; }
        .details div { min-width: 0; }
        .details dt { font-size: 10px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
        .details dd { margin: 1px 0 0; font-weight: 600; overflow-wrap: anywhere; }
        .details .wide { grid-column: span 2; }

        h2 { display: flex; align-items: baseline; gap: 8px; margin: 22px 0 8px; font-size: 15px; }
        h2 .count { font-size: 12px; font-weight: 600; color: var(--muted); }

        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted);
            padding: 6px 8px; border-bottom: 1px solid var(--ink); }
        td { padding: 9px 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
        tr { break-inside: avoid; }
        .num { width: 32px; color: var(--muted); font-variant-numeric: tabular-nums; }
        .date { width: 110px; white-space: nowrap; color: var(--muted); }
        .tick { width: 84px; text-align: center; }
        .box { display: inline-block; width: 14px; height: 14px; border: 1.5px solid var(--ink); border-radius: 3px; }
        .done { color: var(--brand); font-weight: 700; }
        .doc-name { font-weight: 600; }

        .callout { margin-top: 18px; padding: 10px 14px; border-radius: 8px; break-inside: avoid; }
        .callout.appt { background: var(--brand-soft); border: 1px solid #b7dccd; }
        .callout.ok { background: var(--brand-soft); border: 1px solid #b7dccd; font-weight: 600; }
        .callout.note { background: var(--warn-soft); border: 1px solid #fcd34d; color: var(--warn); }

        .received-inline { color: var(--muted); }

        .poc { display: flex; gap: 16px; align-items: center; justify-content: space-between; flex-wrap: wrap;
            margin: 0 0 6px; padding: 12px 14px; border: 2px solid var(--brand); border-radius: 8px; background: var(--brand-soft); break-inside: avoid; }
        .poc-label { font-size: 10px; text-transform: uppercase; letter-spacing: .06em; color: var(--brand); font-weight: 700; }
        .poc-name { font-size: 15px; font-weight: 700; }
        .poc-role { font-weight: 500; color: var(--muted); font-size: 12px; }
        .poc-contact { font-size: 13px; }
        .poc-note { margin: 0; max-width: 320px; font-size: 11.5px; color: var(--ink); }
        td.notes { color: var(--ink); font-size: 12px; overflow-wrap: anywhere; }

        footer.doc { margin-top: 28px; padding-top: 8px; border-top: 1px solid var(--line);
            display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; color: var(--muted); font-size: 11px; }

        @media (max-width: 640px) {
            .sheet { padding: 20px 16px; min-height: 0; }
            .details { grid-template-columns: 1fr 1fr; }
            header.doc { flex-direction: column; }
            h1, .meta-right { text-align: left; }
        }

        @media print {
            html, body { background: #fff; }
            .toolbar { display: none; }
            .sheet { width: auto; max-width: none; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
            a { color: inherit; text-decoration: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar" role="toolbar" aria-label="Report actions">
        <span class="hint">In the print dialog choose <strong>Save as PDF</strong> as the destination.</span>
        <div class="actions">
            <a class="btn" href="{{ \App\Filament\Resources\FileCaseResource::getUrl('view', ['record' => $file]) }}">← Back to file</a>
            @if ($scope === 'pending')
                <a class="btn" href="{{ request()->fullUrlWithQuery(['scope' => 'all', 'print' => null]) }}">Show full checklist</a>
            @else
                <a class="btn" href="{{ request()->fullUrlWithQuery(['scope' => 'pending', 'print' => null]) }}">Show pending only</a>
            @endif
            <button type="button" class="btn btn-primary" onclick="window.print()">Download PDF</button>
        </div>
    </div>

    <main class="sheet">
        <header class="doc">
            <div class="brand">
                {{ config('firm.name') }}
                <small>{{ $file->branch?->name ?? 'Property Legal Services' }}@if (config('firm.address')) · {{ config('firm.address') }}@endif</small>
            </div>
            <div>
                <h1>{{ $scope === 'all' ? 'Document Checklist' : 'Pending Documents' }}</h1>
                <div class="meta-right">
                    {{ $file->case_no }} · {{ $generatedAt->format('d M Y') }}
                </div>
            </div>
        </header>

        <dl class="details">
            <div><dt>Case No.</dt><dd>{{ $file->case_no }}</dd></div>
            <div><dt>Client</dt><dd>{{ $file->client?->name ?? '—' }}</dd></div>
            <div><dt>Client Phone</dt><dd>{{ $file->client?->phone ?? '—' }}</dd></div>
            <div class="wide"><dt>Property</dt><dd>{{ collect([$file->property_address, $file->district, $file->pincode])->filter()->implode(', ') ?: '—' }}</dd></div>
            <div><dt>Property Type</dt><dd>{{ $file->property_type ?? '—' }}</dd></div>
            <div><dt>File Type</dt><dd>{{ $file->template?->name ?? '—' }}</dd></div>
            <div><dt>Current Stage</dt><dd>{{ $file->currentStage?->name ?? '—' }}</dd></div>
            @if ($file->loan_type || $file->bank_name)
                <div><dt>Bank / Loan</dt><dd>{{ collect([$file->bank_name, $file->loan_type])->filter()->implode(' · ') }}</dd></div>
            @else
                <div><dt>Advocate</dt><dd>{{ $file->advocate?->name ?? '—' }}</dd></div>
            @endif
        </dl>

        {{-- Immediate point of contact: the file's case worker --}}
        @php $cw = $file->caseWorker; @endphp
        <section class="poc" aria-label="Your point of contact">
            @if ($cw)
                <div>
                    <div class="poc-label">Your point of contact</div>
                    <div class="poc-name">{{ $cw->name }} <span class="poc-role">· Case Worker</span></div>
                    <div class="poc-contact">
                        @if ($cw->phone) <strong>{{ $cw->phone }}</strong> @endif
                        @if ($cw->phone && $cw->email) · @endif
                        {{ $cw->email }}
                    </div>
                </div>
                <p class="poc-note">
                    For any question about this list, contact {{ \Illuminate\Support\Str::before($cw->name, ' ') ?: $cw->name }} directly first —
                    please quote file <strong>{{ $file->case_no }}</strong>.
                    @if (config('firm.phone')) If you cannot reach them, call our office on {{ config('firm.phone') }}. @endif
                </p>
            @else
                <div>
                    <div class="poc-label">Your point of contact</div>
                    <div class="poc-name">{{ config('firm.name') }} office</div>
                    <div class="poc-contact">{{ config('firm.phone') ?? '' }}</div>
                </div>
                <p class="poc-note">Please quote file <strong>{{ $file->case_no }}</strong> when you call.</p>
            @endif
        </section>

        <h2>Documents still required <span class="count">({{ $pending->count() }})</span></h2>

        @if ($pending->isEmpty())
            <div class="callout ok">All documents for this file have been received. Thank you.</div>
        @else
            <table>
                <thead>
                    <tr>
                        <th class="num">#</th>
                        <th>Document</th>
                        <th>Details / notes</th>
                        <th class="date">Requested On</th>
                        <th class="tick">Submitted</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pending as $i => $doc)
                        <tr>
                            <td class="num">{{ $i + 1 }}</td>
                            <td class="doc-name">{{ $doc->name }}</td>
                            <td class="notes">{{ $doc->notes ?: '—' }}</td>
                            <td class="date">{{ ($doc->requested_at ?? $doc->created_at)?->format('d M Y') ?? '—' }}</td>
                            <td class="tick"><span class="box" aria-label="Not yet submitted"></span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="received-inline" style="margin-top:8px;font-size:11px">
                Please bring originals along with one self-attested photocopy of each document.
            </p>
        @endif

        @if ($nextAppointment)
            <div class="callout appt">
                <strong>Next appointment:</strong>
                {{ $nextAppointment->scheduled_at->format('l, d M Y \a\t h:i A') }}
                @if ($nextAppointment->staff) · with {{ $nextAppointment->staff->name }} @endif
                @if ($nextAppointment->purpose) <br>{{ $nextAppointment->purpose }} @endif
            </div>
        @endif

        @if ($received->isNotEmpty())
            @if ($scope === 'all')
                <h2>Documents received <span class="count">({{ $received->count() }})</span></h2>
                <table>
                    <thead>
                        <tr>
                            <th class="num">#</th>
                            <th>Document</th>
                            <th>Details / notes</th>
                            <th class="date">Received</th>
                            <th class="tick">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($received as $i => $doc)
                            <tr>
                                <td class="num">{{ $i + 1 }}</td>
                                <td>{{ $doc->name }}</td>
                                <td class="notes">{{ $doc->notes ?: '—' }}</td>
                                <td class="date">{{ $doc->updated_at?->format('d M Y') ?? '—' }}</td>
                                <td class="tick done">✓ Received</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p class="received-inline" style="margin-top:18px">
                    <strong>Already received ({{ $received->count() }}):</strong>
                    {{ $received->pluck('name')->implode(', ') }}
                </p>
            @endif
        @endif

        <footer class="doc">
            <span>Ref. {{ $file->case_no }} · Prepared by {{ $generatedBy->name }}{{ $file->advocate ? ' · Advocate: '.$file->advocate->name : '' }}</span>
            <span>Generated {{ $generatedAt->format('d M Y, h:i A') }}</span>
        </footer>
    </main>

    @if ($autoPrint)
        <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
    @endif
</body>
</html>
