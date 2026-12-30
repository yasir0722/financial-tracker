@extends('layouts.app')

@section('title', 'Receipts')

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h3 mb-1">Receipt Inbox</h1>
            <div class="text-muted">Receipts are evidence only. Upload and OCR do not create transactions.</div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('warning'))
        <div class="alert alert-warning">{{ session('warning') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="card shadow-sm mb-4">
        <div class="card-header"><strong>Capture a receipt</strong></div>
        <div class="card-body">
            <form method="POST" action="{{ route('receipts.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="row g-3 align-items-end">
                    <div class="col-md-6">
                        <label for="receipt_file" class="form-label">Image or PDF</label>
                        <input id="receipt_file" name="receipt_file" type="file" class="form-control"
                               accept="image/jpeg,image/png,image/webp,application/pdf" required>
                        <div class="form-text">Maximum {{ number_format(config('receipts.max_file_kilobytes') / 1024) }} MB. Files are stored privately.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="review_note" class="form-label">Optional context</label>
                        <input id="review_note" name="review_note" class="form-control" maxlength="2000"
                               value="{{ old('review_note') }}" placeholder="For example: car service">
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-primary w-100"><i class="fas fa-upload me-1"></i>Save receipt</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <strong>Saved receipts</strong>
            <form method="GET" action="{{ route('receipts.index') }}" class="d-flex gap-2">
                <select name="status" class="form-select form-select-sm" aria-label="Filter by reconciliation status">
                    <option value="">All statuses</option>
                    @foreach(['pending', 'possible_match', 'needs_review', 'linked_existing', 'transaction_created', 'ignored'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
                    @endforeach
                </select>
                <button class="btn btn-sm btn-outline-secondary">Filter</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr><th>Captured</th><th>File</th><th>Source</th><th>Merchant</th><th>Date</th><th>Total</th><th>Extraction</th><th>Review</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse($receipts as $receipt)
                        <tr>
                            <td class="text-nowrap">{{ $receipt->captured_at->format('d M Y H:i') }}</td>
                            <td>{{ $receipt->original_filename }}</td>
                            <td>{{ ucfirst($receipt->source) }}</td>
                            <td>{{ $receipt->merchant ?: '—' }}</td>
                            <td>{{ $receipt->receipt_date?->format('d M Y') ?: '—' }}</td>
                            <td>{{ $receipt->total_amount !== null ? (($receipt->currency ?: 'Unknown') . ' ' . $receipt->total_amount) : '—' }}</td>
                            <td>{{ str_replace('_', ' ', ucfirst($receipt->extraction_status)) }}</td>
                            <td>{{ str_replace('_', ' ', ucfirst($receipt->reconciliation_status)) }}</td>
                            <td>
                                @if($receipt->isDeletionRequested())
                                    <div class="small text-warning mb-1">Deletion pending; receipt access is blocked.</div>
                                    <form method="POST" action="{{ route('receipts.destroy', $receipt) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-warning">Retry deletion</button>
                                    </form>
                                @else
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('receipts.show', $receipt) }}">Review</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">No receipts yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body">{{ $receipts->links() }}</div>
    </div>
</div>
@endsection
