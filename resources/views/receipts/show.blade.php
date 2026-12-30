@extends('layouts.app')

@section('title', 'Review Receipt')

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-1">Review Receipt</h1>
            <div class="text-muted">{{ $receipt->original_filename }} · Captured {{ $receipt->captured_at->format('d M Y H:i') }}</div>
        </div>
        <a href="{{ route('receipts.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Inbox</a>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('warning'))<div class="alert alert-warning">{{ session('warning') }}</div>@endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="alert alert-info">
        <strong>Receipt status:</strong>
        {{ str_replace('_', ' ', ucfirst($receipt->extraction_status)) }} ·
        {{ str_replace('_', ' ', ucfirst($receipt->reconciliation_status)) }}.
        Capturing or extracting this receipt does not create or change a transaction.
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Private original</strong>
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('receipts.file', $receipt) }}" target="_blank" rel="noopener">Open file</a>
                </div>
                <div class="card-body text-center">
                    @if(str_starts_with($receipt->mime_type, 'image/'))
                        <img src="{{ route('receipts.file', $receipt) }}" alt="Receipt image" class="img-fluid rounded">
                    @else
                        <iframe src="{{ route('receipts.file', $receipt) }}" title="Receipt PDF" style="width:100%;height:65vh;border:0"></iframe>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm mb-4">
                <div class="card-header"><strong>Receipt details</strong></div>
                <div class="card-body">
                    @if($receipt->canEditDetails())
                        @php($issues = $receipt->reviewed_at ? [] : ($receipt->extractions->first()?->validation_issues ?? []))
                        <p class="text-muted small">
                            {{ $receipt->reviewed_at
                                ? 'Last saved by you ' . $receipt->reviewed_at->format('d M Y H:i') . '.'
                                : 'Suggested from the OCR text. Check each value against the original, then save.' }}
                        </p>
                        <form method="POST" action="{{ route('receipts.update', $receipt) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="version" value="{{ $receipt->detailsVersion() }}">
                            @foreach([
                                ['merchant', 'Merchant', 'text', $receipt->merchant, 'maxlength=255'],
                                ['receipt_date', 'Receipt date', 'date', $receipt->receipt_date?->toDateString(), ''],
                                ['total_amount', 'Total', 'text', $receipt->total_amount, 'inputmode=decimal'],
                                ['currency', 'Currency', 'text', $receipt->currency, 'maxlength=3 placeholder=MYR'],
                            ] as [$name, $label, $type, $value, $attributes])
                                <div class="mb-3">
                                    <label class="form-label" for="{{ $name }}">{{ $label }}</label>
                                    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($name, $value) }}" {{ $attributes }}
                                        class="form-control @error($name) is-invalid @enderror">
                                    @if(!empty($issues[$name]))
                                        <div class="small text-warning mt-1">{{ $issues[$name] }}</div>
                                    @endif
                                </div>
                            @endforeach
                            <button class="btn btn-primary">Save details</button>
                        </form>
                        <hr>
                    @endif
                    <dl class="row mb-0">
                        @unless($receipt->canEditDetails())
                            <dt class="col-sm-4">Merchant</dt><dd class="col-sm-8">{{ $receipt->merchant ?: 'Not identified' }}</dd>
                            <dt class="col-sm-4">Receipt date</dt><dd class="col-sm-8">{{ $receipt->receipt_date?->format('d M Y') ?: 'Not identified' }}</dd>
                            <dt class="col-sm-4">Total</dt><dd class="col-sm-8">{{ $receipt->total_amount !== null ? (($receipt->currency ?: 'Unknown currency') . ' ' . $receipt->total_amount) : 'Not identified' }}</dd>
                        @endunless
                        <dt class="col-sm-4">Source</dt><dd class="col-sm-8">{{ ucfirst($receipt->source) }}</dd>
                        <dt class="col-sm-4">Context</dt><dd class="col-sm-8">{{ $receipt->review_note ?: '—' }}</dd>
                    </dl>
                </div>
            </div>

            @if($receipt->extraction_status === \App\Models\Receipt::EXTRACTION_FAILED)
                <form method="POST" action="{{ route('receipts.retry', $receipt) }}" class="mb-4">
                    @csrf
                    <button class="btn btn-warning"><i class="fas fa-rotate me-1"></i>Retry local OCR</button>
                </form>
            @endif

            @foreach($receipt->extractions as $extraction)
                <div class="card shadow-sm mb-3">
                    <div class="card-header d-flex justify-content-between">
                        <strong>OCR attempt {{ $extraction->attempt_number }}</strong>
                        <span>{{ ucfirst($extraction->status) }}</span>
                    </div>
                    <div class="card-body">
                        @if($extraction->error_summary)
                            <div class="alert alert-warning">{{ $extraction->error_summary }}</div>
                        @endif
                        @if($extraction->ocr_text)
                            <label class="form-label" for="ocr-text-{{ $extraction->id }}">OCR text (check and redact before sharing)</label>
                            <textarea id="ocr-text-{{ $extraction->id }}" class="form-control font-monospace mb-2" rows="10">{{ $extraction->ocr_text }}</textarea>
                            <button type="button" class="btn btn-sm btn-outline-primary copy-ocr" data-target="ocr-text-{{ $extraction->id }}">
                                Copy reviewed text for manual review
                            </button>
                            <span class="copy-status small ms-2" role="status"></span>
                            <div class="form-text mt-2">Copying does not send anything. If you paste this into Copilot chat, that text is shared with the chat service.</div>
                        @elseif($extraction->status === 'queued' || $extraction->status === 'processing')
                            <div class="text-muted">Local OCR is processing this receipt.</div>
                        @else
                            <div class="text-muted">No OCR text was produced in this attempt.</div>
                        @endif
                    </div>
                </div>
            @endforeach

            <form method="POST" action="{{ route('receipts.destroy', $receipt) }}" onsubmit="return confirm('Delete this receipt and its private OCR history? Linked transactions will not be changed.');">
                @csrf
                @method('DELETE')
                <button class="btn btn-outline-danger"><i class="fas fa-trash me-1"></i>Delete receipt</button>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.copy-ocr').forEach(button => {
    button.addEventListener('click', async () => {
        const text = document.getElementById(button.dataset.target);
        const status = button.nextElementSibling;
        try {
            await navigator.clipboard.writeText(text.value);
            status.textContent = 'Copied. Pasting into Copilot shares this text with the chat service.';
            status.className = 'copy-status small ms-2 text-warning';
        } catch (error) {
            status.textContent = 'Clipboard access failed. Select and copy the reviewed text manually.';
            status.className = 'copy-status small ms-2 text-danger';
        }
    });
});
</script>
@endpush
