@extends('layouts.app')

@section('title', 'Transactions')

@push('styles')
<style>
    #duplicatesContent .duplicate-transaction.table-success > td {
        background-color: #d1e7dd !important;
        box-shadow: inset 0 0 0 9999px #d1e7dd !important;
        color: #0f5132 !important;
    }

    #duplicatesContent .duplicate-transaction.table-danger > td {
        background-color: #f8d7da !important;
        box-shadow: inset 0 0 0 9999px #f8d7da !important;
        color: #842029 !important;
    }
</style>
@endpush

@section('content')
<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3">Transactions</h1>
                <div>
                    <a href="{{ route('transactions.create') }}" class="btn btn-primary mr-2">
                        <i class="fas fa-plus"></i> Add Transaction
                    </a>
                    <a href="{{ route('transactions.import.form') }}" class="btn btn-success">
                        <i class="fas fa-upload"></i> Import CSV
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h6 class="m-0 font-weight-bold text-primary">Filters</h6>
                </div>
                <div class="card-body">
                    <form method="GET" action="{{ route('transactions.index') }}">
                        <div class="row">
                            <div class="col-md-2">
                                <label for="bank_id" class="form-label">Bank</label>
                                <select name="bank_id" id="bank_id" class="form-control">
                                    <option value="">All Banks</option>
                                    @foreach($banks as $bank)
                                        <option value="{{ $bank->id }}" 
                                            {{ request('bank_id') == $bank->id ? 'selected' : '' }}>
                                            {{ $bank->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="date_from" class="form-label">From Date</label>
                                <input type="date" name="date_from" id="date_from" 
                                       class="form-control" value="{{ request('date_from') }}">
                            </div>
                            <div class="col-md-2">
                                <label for="date_to" class="form-label">To Date</label>
                                <input type="date" name="date_to" id="date_to" 
                                       class="form-control" value="{{ request('date_to') }}">
                            </div>
                            <div class="col-md-2">
                                <label for="spending_type_id" class="form-label">Spending Type</label>
                                <select name="spending_type_id" id="spending_type_id" class="form-control">
                                    <option value="">All Types</option>
                                    @foreach($spendingTypes as $id => $name)
                                        <option value="{{ $id }}" 
                                            {{ request('spending_type_id') == $id ? 'selected' : '' }}>
                                            {{ $name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="lock_status" class="form-label">Lock Status</label>
                                <select name="lock_status" id="lock_status" class="form-control">
                                    <option value="">All</option>
                                    <option value="locked" {{ request('lock_status') == 'locked' ? 'selected' : '' }}>
                                        <i class="fas fa-lock"></i> Locked
                                    </option>
                                    <option value="unlocked" {{ request('lock_status') == 'unlocked' ? 'selected' : '' }}>
                                        <i class="fas fa-lock-open"></i> Unlocked
                                    </option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="search" class="form-label">Search Description</label>
                                <div class="input-group">
                                    <input type="text" name="search" id="search" 
                                           class="form-control" value="{{ request('search') }}" 
                                           placeholder="Search transaction details...">
                                    <button type="button" class="btn btn-outline-secondary" id="clearSearch" title="Clear search">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-9 mt-4">                               
                                <!-- Years and Periods side by side -->
                                <div class="d-flex flex-wrap">
                                    @foreach($quickDates['years'] as $quickDate)
                                        <button type="button" 
                                                class="btn btn-sm {{ $quickDate['button_class'] }} date-shortcut me-2"
                                                onclick="selectDateRange('{{ $quickDate['start_date'] }}', '{{ $quickDate['end_date'] }}')">
                                            <i class="{{ $quickDate['icon'] }}"></i> {{ $quickDate['label'] }}
                                        </button>
                                    @endforeach
                                    @foreach($quickDates['periods'] as $quickDate)
                                        <button type="button" 
                                                class="btn btn-sm {{ $quickDate['button_class'] }} date-shortcut me-2"
                                                onclick="selectDateRange('{{ $quickDate['start_date'] }}', '{{ $quickDate['end_date'] }}')">
                                            <i class="{{ $quickDate['icon'] }}"></i> {{ $quickDate['label'] }}
                                        </button>
                                    @endforeach
                                </div>

                                <!-- 12 Months (Jan - Dec) -->
                                <div class="d-flex flex-wrap">
                                    @foreach($quickDates['months'] as $quickDate)
                                        <button type="button" 
                                                class="btn btn-sm {{ $quickDate['button_class'] }} date-shortcut me-2"
                                                onclick="selectDateRange('{{ $quickDate['start_date'] }}', '{{ $quickDate['end_date'] }}')">
                                            <i class="{{ $quickDate['icon'] }}"></i> {{ $quickDate['label'] }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                            <div class="col-md-3 mt-4 d-flex align-items-start justify-content-end">
                                <button type="submit" class="px-4 btn btn-primary me-2">Filter</button>
                                <a href="{{ route('transactions.index') }}" class="px-4 btn btn-secondary">Clear</a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Success/Error Messages -->
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('import_errors') && count(session('import_errors')) > 0)
        <div class="alert alert-warning alert-dismissible fade show border-0 shadow-sm" role="alert">
            <strong>Import Errors:</strong>
            <ul class="mb-0 mt-2">
                @foreach(session('import_errors') as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <!-- Transactions Table -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">
                        Transaction List ({{ $transactions->total() }} total)
                    </h6>
                    <div class="d-flex gap-2">
                        @if($transactions->total() > 0)
                            <a href="{{ route('transactions.export', request()->except('page')) }}" class="btn btn-sm btn-outline-success"
                               title="Download all {{ $transactions->total() }} listed transactions, including other pages">
                                <i class="fas fa-download"></i> Export CSV
                            </a>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-warning" id="findDuplicatesBtn">
                            <i class="fas fa-copy"></i> Find Duplicates
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <!-- Bulk Actions Toolbar -->
                    <div id="bulkActionsToolbar" class="alert alert-info" style="display: none;">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <strong><span id="selectedCount">0</span> transactions selected</strong>
                                <span id="selectedTotals" class="ms-3 text-dark">
                                    Debit: <strong class="text-danger" id="totalDebit">RM0.00</strong>
                                    &nbsp;|&nbsp;
                                    Credit: <strong class="text-success" id="totalCredit">RM0.00</strong>
                                </span>
                            </div>
                            <div class="btn-group">
                                <button type="button" class="btn btn-sm btn-warning" id="bulkLockBtn">
                                    <i class="fas fa-lock"></i> Lock Selected
                                </button>
                                <button type="button" class="btn btn-sm btn-secondary" id="bulkUnlockBtn">
                                    <i class="fas fa-lock-open"></i> Unlock Selected
                                </button>
                                <div class="btn-group" role="group">
                                    <button type="button" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown">
                                        <i class="fas fa-tag"></i> Change Type
                                    </button>
                                    <ul class="dropdown-menu" id="bulkTypeDropdown">
                                        @foreach($spendingTypes as $id => $name)
                                            <li><a class="dropdown-item bulk-type-change" href="#" data-type-id="{{ $id }}">{{ $name }}</a></li>
                                        @endforeach
                                    </ul>
                                </div>
                                <button type="button" class="btn btn-sm btn-danger" id="bulkDeleteBtn">
                                    <i class="fas fa-trash"></i> Delete Selected
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover">
                            <thead class="thead-light">
                                <tr>
                                    <th class="text-center" width="40">
                                        <input type="checkbox" id="selectAll" class="form-check-input">
                                    </th>
                                    <th>
                                        <a href="{{ route('transactions.index', array_merge(request()->all(), ['sort' => 'posted_date', 'direction' => request('sort') == 'posted_date' && request('direction') == 'asc' ? 'desc' : 'asc'])) }}" 
                                           class="text-decoration-none text-dark">
                                            Posted Date
                                            @if(request('sort') == 'posted_date')
                                                <i class="fas fa-sort-{{ request('direction') == 'asc' ? 'up' : 'down' }}"></i>
                                            @else
                                                <i class="fas fa-sort text-muted"></i>
                                            @endif
                                        </a>
                                    </th>
                                    <th>
                                        <a href="{{ route('transactions.index', array_merge(request()->all(), ['sort' => 'transaction_date', 'direction' => request('sort') == 'transaction_date' && request('direction') == 'asc' ? 'desc' : 'asc'])) }}" 
                                           class="text-decoration-none text-dark">
                                            Transaction Date
                                            @if(request('sort') == 'transaction_date' || !request('sort'))
                                                <i class="fas fa-sort-{{ (request('direction') ?? 'desc') == 'asc' ? 'up' : 'down' }}"></i>
                                            @else
                                                <i class="fas fa-sort text-muted"></i>
                                            @endif
                                        </a>
                                    </th>
                                    <th>Bank</th>
                                    <th>Type</th>
                                    <th>
                                        <a href="{{ route('transactions.index', array_merge(request()->all(), ['sort' => 'transaction_detail', 'direction' => request('sort') == 'transaction_detail' && request('direction') == 'asc' ? 'desc' : 'asc'])) }}" 
                                           class="text-decoration-none text-dark">
                                            Description
                                            @if(request('sort') == 'transaction_detail')
                                                <i class="fas fa-sort-{{ request('direction') == 'asc' ? 'up' : 'down' }}"></i>
                                            @else
                                                <i class="fas fa-sort text-muted"></i>
                                            @endif
                                        </a>
                                    </th>
                                    <th class="text-center">Car</th>
                                    <th class="text-right">
                                        <a href="{{ route('transactions.index', array_merge(request()->all(), ['sort' => 'debit', 'direction' => request('sort') == 'debit' && request('direction') == 'asc' ? 'desc' : 'asc'])) }}" 
                                           class="text-decoration-none text-dark">
                                            Debit
                                            @if(request('sort') == 'debit')
                                                <i class="fas fa-sort-{{ request('direction') == 'asc' ? 'up' : 'down' }}"></i>
                                            @else
                                                <i class="fas fa-sort text-muted"></i>
                                            @endif
                                        </a>
                                    </th>
                                    <th class="text-right">
                                        <a href="{{ route('transactions.index', array_merge(request()->all(), ['sort' => 'credit', 'direction' => request('sort') == 'credit' && request('direction') == 'asc' ? 'desc' : 'asc'])) }}" 
                                           class="text-decoration-none text-dark">
                                            Credit
                                            @if(request('sort') == 'credit')
                                                <i class="fas fa-sort-{{ request('direction') == 'asc' ? 'up' : 'down' }}"></i>
                                            @else
                                                <i class="fas fa-sort text-muted"></i>
                                            @endif
                                        </a>
                                    </th>
                                    <th class="text-right">Balance Impact</th>
                                    <th>Type</th>
                                    <th class="text-center" width="60">
                                        <a href="{{ route('transactions.index', array_merge(request()->all(), ['sort' => 'is_locked', 'direction' => request('sort') == 'is_locked' && request('direction') == 'asc' ? 'desc' : 'asc'])) }}" 
                                           class="text-decoration-none text-dark">
                                            Lock
                                            @if(request('sort') == 'is_locked')
                                                <i class="fas fa-sort-{{ request('direction') == 'asc' ? 'up' : 'down' }}"></i>
                                            @else
                                                <i class="fas fa-sort text-muted"></i>
                                            @endif
                                        </a>
                                        <i class="fas fa-circle-info text-muted ms-1" 
                                           data-bs-toggle="tooltip" 
                                           data-bs-placement="top"
                                           title="Locking a transaction protects it from being changed during recategorization. Locked transactions keep their assigned type even when you run recategorize."></i>
                                    </th>
                                    <th width="100">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($transactions as $transaction)
                                <tr>
                                    <td class="text-center">
                                        <input type="checkbox" class="form-check-input transaction-checkbox" value="{{ $transaction->id }}"
                                               data-debit="{{ $transaction->debit }}"
                                               data-credit="{{ $transaction->credit }}">
                                    </td>
                                    <td>{{ $transaction->posted_date->format('M d, Y') }}</td>
                                    <td>{{ $transaction->transaction_date->format('M d, Y') }}</td>
                                    <td>
                                        <span class="badge badge-primary bank-badge">{{ $transaction->bank->name }}</span>
                                    </td>
                                    <td>
                                        @if($transaction->spendingType)
                                            <span class="badge {{ $transaction->spending_type_badge_class }} spending-type-badge">
                                                @if($transaction->spending_type_icon)
                                                    <i class="fas fa-{{ $transaction->spending_type_icon }} mr-1"></i>
                                                @endif
                                                {{ $transaction->spending_type_name }}
                                            </span>
                                        @else
                                            <span class="text-muted small">Not set</span>
                                        @endif
                                    </td>
                                    <td>{{ $transaction->transaction_detail }}</td>
                                    <td class="text-center">
                                        @if($transaction->carExpense)
                                            <a href="{{ route('car-expenses.show', $transaction->carExpense) }}" class="text-warning" title="View car maintenance record">
                                                <i class="fas fa-car"></i>
                                            </a>
                                        @endif
                                    </td>
                                    <td class="text-right text-danger">
                                        @if($transaction->debit > 0)
                                            ${{ number_format($transaction->debit, 2) }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="text-right text-success">
                                        @if($transaction->credit > 0)
                                            ${{ number_format($transaction->credit, 2) }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="text-right font-weight-bold 
                                        @if($transaction->credit > $transaction->debit) text-success @else text-danger @endif">
                                        ${{ number_format($transaction->credit - $transaction->debit, 2) }}
                                    </td>
                                    <td>
                                        <select class="form-select form-select-sm spending-type-dropdown" 
                                                data-transaction-id="{{ $transaction->id }}"
                                                style="min-width: 120px;">
                                            <option value="">- Select Type -</option>
                                            @foreach($spendingTypes as $id => $name)
                                                <option value="{{ $id }}" 
                                                    {{ $transaction->spending_type_id == $id ? 'selected' : '' }}>
                                                    {{ $name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="text-center">
                                        <button type="button" 
                                                class="btn btn-sm lock-toggle-btn {{ $transaction->is_locked ? 'btn-warning' : 'btn-outline-secondary' }}" 
                                                data-transaction-id="{{ $transaction->id }}"
                                                data-locked="{{ $transaction->is_locked ? 'true' : 'false' }}"
                                                title="{{ $transaction->is_locked ? 'Click to unlock' : 'Click to lock' }}">
                                            <i class="fas fa-{{ $transaction->is_locked ? 'lock' : 'lock-open' }}"></i>
                                        </button>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <a href="{{ route('transactions.show', $transaction) }}" class="btn btn-sm btn-outline-secondary" title="View details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="{{ route('transactions.edit', $transaction) }}" 
                                               class="btn btn-sm btn-outline-primary" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <form action="{{ route('transactions.destroy', $transaction) }}" 
                                                  method="POST" 
                                                  onsubmit="return confirm('Are you sure you want to delete this transaction?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="13" class="text-center py-4">
                                        <div class="text-muted">
                                            <i class="fas fa-inbox fa-3x mb-3"></i>
                                            <h5>No transactions found</h5>
                                            <p>Start by <a href="{{ route('transactions.create') }}">adding a transaction</a> 
                                               or <a href="{{ route('transactions.import.form') }}">importing from CSV</a></p>
                                        </div>
                                    </td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <!-- Bottom Pagination -->
                    @if($transactions->hasPages())
                        <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top">
                            <div class="text-muted">
                                <i class="fas fa-info-circle"></i>
                                Showing {{ $transactions->firstItem() ?? 0 }} to {{ $transactions->lastItem() ?? 0 }} 
                                of {{ $transactions->total() }} results (Page {{ $transactions->currentPage() }} of {{ $transactions->lastPage() }})
                            </div>
                            <div class="d-flex align-items-center">
                                {{ $transactions->appends(request()->query())->links('pagination::bootstrap-4') }}
                            </div>
                        </div>
                    @else
                        <div class="text-center mt-3 pt-3 border-top">
                            <small class="text-muted">
                                <i class="fas fa-list"></i>
                                {{ $transactions->total() }} total transactions
                            </small>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Duplicates Modal -->
<div class="modal fade" id="duplicatesModal" tabindex="-1" aria-labelledby="duplicatesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="duplicatesModalLabel"><i class="fas fa-copy"></i> Review Duplicate Transactions</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="duplicatesModalBody">
                <div class="text-center py-4" id="duplicatesLoading">
                    <div class="spinner-border text-warning" role="status"></div>
                    <p class="mt-2 text-muted">Searching for duplicates...</p>
                </div>
                <div id="duplicatesContent" style="display:none;"></div>
            </div>
            <div class="modal-footer" id="duplicatesModalFooter" style="display:none;">
                <span class="text-muted me-auto" id="duplicatesSummary"></span>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="deleteSelectedDuplicatesBtn">
                    <i class="fas fa-trash"></i> Delete Unkept Transactions
                </button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
// Function to select date range from quick shortcuts
function selectDateRange(startDate, endDate) {
    // Set the date input fields
    document.getElementById('date_from').value = startDate;
    document.getElementById('date_to').value = endDate;
    
    // Submit the form automatically
    document.querySelector('form[method="GET"]').submit();
}

// Add some CSS for better button spacing and pagination styling
document.addEventListener('DOMContentLoaded', function() {
    // Initialize Bootstrap tooltips
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function(el) {
        new bootstrap.Tooltip(el);
    });

    // Add custom styling
    const style = document.createElement('style');
    style.textContent = `
        .date-shortcut {
            margin-right: 0.25rem !important;
            margin-bottom: 0.25rem !important;
            font-size: 0.875rem;
        }
        .gap-2 > * {
            margin-right: 0.25rem;
        }
        
        /* Button group styling - fix borders */
        .btn-group {
            display: inline-flex;
        }
        
        .btn-group form {
            display: contents;
        }
        
        .btn-group .btn {
            border-radius: 0;
        }
        
        .btn-group .btn:first-child {
            border-top-left-radius: 0.2rem;
            border-bottom-left-radius: 0.2rem;
            border-right: 1px solid #6c757d !important;
        }
        
        .btn-group .btn:last-child,
        .btn-group form:last-child .btn {
            border-top-right-radius: 0.2rem;
            border-bottom-right-radius: 0.2rem;
            border-left: 1px solid #6c757d !important;
        }
        
        .btn-group .btn + .btn,
        .btn-group .btn + form .btn,
        .btn-group form + .btn,
        .btn-group form + form .btn {
            margin-left: -1px;
        }
        
        /* Bank badge styling */
        .bank-badge {
            background-color: #007bff !important;
            color: #ffffff !important;
            font-weight: 500 !important;
            font-size: 0.75rem !important;
            padding: 0.25rem 0.5rem !important;
            border-radius: 0.25rem !important;
            text-shadow: none !important;
        }
        
        .bank-badge:hover {
            background-color: #0056b3 !important;
            color: #ffffff !important;
        }
        
        /* Spending type badge styling */
        .spending-type-badge {
            font-size: 0.65rem !important;
            padding: 0.2rem 0.4rem !important;
            border-radius: 0.2rem !important;
            font-weight: 500 !important;
        }

        .badge-primary {
            background-color: #007bff !important;
            color: #ffffff !important;
        }
        
        .badge-success {
            background-color: #28a745 !important;
            color: #ffffff !important;
        }
        
        .badge-warning {
            background-color: #ffc107 !important;
            color: #212529 !important;
        }
        
        .badge-info {
            background-color: #17a2b8 !important;
            color: #ffffff !important;
        }
        
        .badge-danger {
            background-color: #dc3545 !important;
            color: #ffffff !important;
        }
        
        .badge-secondary {
            background-color: #6c757d !important;
            color: #ffffff !important;
        }
        
        .badge-dark {
            background-color: #343a40 !important;
            color: #ffffff !important;
        }
        
        .badge-light {
            background-color: #f8f9fa !important;
            color: #212529 !important;
            border: 1px solid #dee2e6 !important;
        }
        
        /* Top pagination styling (in card header) */
        .top-pagination .pagination {
            margin-bottom: 0 !important;
            margin-top: 0 !important;
        }
        
        .top-pagination .pagination .page-item .page-link {
            padding: 0.25rem 0.5rem !important;
            font-size: 0.75rem !important;
            border: 1px solid #dee2e6 !important;
            color: #6c757d !important;
            background-color: #fff !important;
            text-decoration: none !important;
            line-height: 1.2 !important;
        }
        
        .top-pagination .pagination .page-item.active .page-link {
            background-color: #007bff !important;
            border-color: #007bff !important;
            color: #fff !important;
        }
        
        .top-pagination .pagination .page-item .page-link:hover {
            color: #0056b3 !important;
            background-color: #e9ecef !important;
            border-color: #adb5bd !important;
            text-decoration: none !important;
        }
        
        .top-pagination .pagination .page-item.disabled .page-link {
            color: #6c757d !important;
            background-color: #fff !important;
            border-color: #dee2e6 !important;
            cursor: not-allowed !important;
        }
        
        .top-pagination .pagination .page-item:first-child .page-link {
            border-top-left-radius: 0.25rem !important;
            border-bottom-left-radius: 0.25rem !important;
        }
        
        .top-pagination .pagination .page-item:last-child .page-link {
            border-top-right-radius: 0.25rem !important;
            border-bottom-right-radius: 0.25rem !important;
        }
        
        /* Bottom pagination styling */
        .pagination {
            margin-bottom: 0;
        }
        
        .pagination .page-item .page-link {
            padding: 0.375rem 0.75rem;
            font-size: 0.875rem;
            border: 1px solid #dee2e6;
            color: #495057;
            background-color: #fff;
            text-decoration: none;
            position: relative;
        }
        
        .pagination .page-item.active .page-link {
            background-color: #007bff;
            border-color: #007bff;
            color: #fff;
            z-index: 3;
        }
        
        .pagination .page-item .page-link:hover {
            color: #0056b3;
            background-color: #e9ecef;
            border-color: #adb5bd;
            text-decoration: none;
        }
        
        .pagination .page-item.disabled .page-link {
            color: #6c757d;
            background-color: #fff;
            border-color: #dee2e6;
            cursor: not-allowed;
        }
        
        .pagination .page-item:first-child .page-link {
            border-top-left-radius: 0.25rem;
            border-bottom-left-radius: 0.25rem;
        }
        
        .pagination .page-item:last-child .page-link {
            border-top-right-radius: 0.25rem;
            border-bottom-right-radius: 0.25rem;
        }
    `;
    document.head.appendChild(style);
    
    // Handle spending type dropdown change
    document.querySelectorAll('.spending-type-dropdown').forEach(function(dropdown) {
        dropdown.addEventListener('change', function() {
            const transactionId = this.getAttribute('data-transaction-id');
            const spendingTypeId = this.value;
            const originalValue = this.querySelector('option[selected]')?.value || '';
            
            // Show loading state
            this.style.opacity = '0.5';
            this.disabled = true;
            
            // Send AJAX request to update spending type
            fetch(`/transactions/${transactionId}/update-spending-type`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    spending_type_id: spendingTypeId
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update the selected attribute
                    this.querySelectorAll('option').forEach(opt => opt.removeAttribute('selected'));
                    if (spendingTypeId) {
                        this.querySelector(`option[value="${spendingTypeId}"]`).setAttribute('selected', 'selected');
                    }
                    
                    // Show success feedback
                    this.style.opacity = '1';
                    this.style.backgroundColor = '#d4edda';
                    setTimeout(() => {
                        this.style.backgroundColor = '';
                    }, 1000);
                } else {
                    alert('Error updating spending type: ' + (data.message || 'Unknown error'));
                    this.value = originalValue;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error updating spending type. Please try again.');
                this.value = originalValue;
            })
            .finally(() => {
                this.disabled = false;
                this.style.opacity = '1';
            });
        });
    });

    // Handle lock toggle button click
    document.querySelectorAll('.lock-toggle-btn').forEach(function(button) {
        button.addEventListener('click', function() {
            const transactionId = this.getAttribute('data-transaction-id');
            const isLocked = this.getAttribute('data-locked') === 'true';
            const icon = this.querySelector('i');
            
            // Show loading state
            this.style.opacity = '0.5';
            this.disabled = true;
            
            // Send AJAX request to toggle lock
            fetch(`/transactions/${transactionId}/toggle-lock`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update button state
                    const newLockState = data.is_locked;
                    this.setAttribute('data-locked', newLockState ? 'true' : 'false');
                    
                    // Update icon
                    icon.className = newLockState ? 'fas fa-lock' : 'fas fa-lock-open';
                    
                    // Update button style
                    if (newLockState) {
                        this.classList.remove('btn-outline-secondary');
                        this.classList.add('btn-warning');
                        this.title = 'Click to unlock';
                    } else {
                        this.classList.remove('btn-warning');
                        this.classList.add('btn-outline-secondary');
                        this.title = 'Click to lock';
                    }
                    
                    // Show success feedback
                    this.style.opacity = '1';
                    const originalBg = this.style.backgroundColor;
                    this.style.backgroundColor = '#d4edda';
                    setTimeout(() => {
                        this.style.backgroundColor = originalBg;
                    }, 1000);
                } else {
                    alert('Error toggling lock: ' + (data.message || 'Unknown error'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error toggling lock. Please try again.');
            })
            .finally(() => {
                this.disabled = false;
                this.style.opacity = '1';
            });
        });
    });

    // Bulk operations functionality
    const selectAllCheckbox = document.getElementById('selectAll');
    const transactionCheckboxes = document.querySelectorAll('.transaction-checkbox');
    const bulkActionsToolbar = document.getElementById('bulkActionsToolbar');
    const selectedCountSpan = document.getElementById('selectedCount');

    // Select/Deselect all
    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function() {
            transactionCheckboxes.forEach(checkbox => {
                checkbox.checked = this.checked;
            });
            updateBulkActionsToolbar();
        });
    }

    // Individual checkbox change
    transactionCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            updateBulkActionsToolbar();
            // Update select all checkbox state
            const allChecked = Array.from(transactionCheckboxes).every(cb => cb.checked);
            const someChecked = Array.from(transactionCheckboxes).some(cb => cb.checked);
            if (selectAllCheckbox) {
                selectAllCheckbox.checked = allChecked;
                selectAllCheckbox.indeterminate = someChecked && !allChecked;
            }
        });
    });

    // Update bulk actions toolbar visibility
    function updateBulkActionsToolbar() {
        const selectedCheckboxes = Array.from(transactionCheckboxes).filter(cb => cb.checked);
        if (selectedCheckboxes.length > 0) {
            bulkActionsToolbar.style.display = 'block';
            selectedCountSpan.textContent = selectedCheckboxes.length;

            let totalDebit = 0, totalCredit = 0;
            selectedCheckboxes.forEach(cb => {
                totalDebit  += parseFloat(cb.getAttribute('data-debit')  || 0);
                totalCredit += parseFloat(cb.getAttribute('data-credit') || 0);
            });
            document.getElementById('totalDebit').textContent  = 'RM' + totalDebit.toFixed(2);
            document.getElementById('totalCredit').textContent = 'RM' + totalCredit.toFixed(2);
        } else {
            bulkActionsToolbar.style.display = 'none';
        }
    }

    // Get selected transaction IDs
    function getSelectedIds() {
        return Array.from(transactionCheckboxes)
            .filter(cb => cb.checked)
            .map(cb => cb.value);
    }

    // Bulk lock
    document.getElementById('bulkLockBtn').addEventListener('click', function() {
        const selectedIds = getSelectedIds();
        if (selectedIds.length === 0) return;

        if (!confirm(`Lock ${selectedIds.length} transaction(s)?`)) return;

        bulkAction('/transactions/bulk-lock', { transaction_ids: selectedIds });
    });

    // Bulk unlock
    document.getElementById('bulkUnlockBtn').addEventListener('click', function() {
        const selectedIds = getSelectedIds();
        if (selectedIds.length === 0) return;

        if (!confirm(`Unlock ${selectedIds.length} transaction(s)?`)) return;

        bulkAction('/transactions/bulk-unlock', { transaction_ids: selectedIds });
    });

    // Bulk type change
    document.querySelectorAll('.bulk-type-change').forEach(function(link) {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            const typeId = this.getAttribute('data-type-id');
            const typeName = this.textContent;
            const selectedIds = getSelectedIds();
            
            if (selectedIds.length === 0) return;

            if (!confirm(`Change spending type to "${typeName}" for ${selectedIds.length} transaction(s)?`)) return;

            bulkAction('/transactions/bulk-update-type', { 
                transaction_ids: selectedIds, 
                spending_type_id: typeId 
            });
        });
    });

    // Bulk delete
    document.getElementById('bulkDeleteBtn').addEventListener('click', function() {
        const selectedIds = getSelectedIds();
        if (selectedIds.length === 0) return;

        if (!confirm(`Delete ${selectedIds.length} transaction(s)? Locked transactions will be skipped.`)) return;

        bulkAction('/transactions/bulk-delete', { transaction_ids: selectedIds });
    });

    // Generic bulk action function
    function bulkAction(url, data) {
        fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify(data)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert(data.message);
                window.location.reload();
            } else {
                alert('Error: ' + (data.message || 'Unknown error'));
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error performing bulk action. Please try again.');
        });
    }
    // Clear search button
    const clearSearchBtn = document.getElementById('clearSearch');
    const searchInput = document.getElementById('search');
    if (clearSearchBtn && searchInput) {
        clearSearchBtn.addEventListener('click', function () {
            searchInput.value = '';
            document.querySelector('form[method="GET"]').submit();
        });
    }

    // Find Duplicates
    const findDuplicatesBtn = document.getElementById('findDuplicatesBtn');
    if (findDuplicatesBtn) {
        const content = document.getElementById('duplicatesContent');

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, character => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            })[character]);
        }

        function updateDuplicateSummary() {
            const groups = Array.from(content.querySelectorAll('.duplicate-group'))
                .filter(group => group.style.display !== 'none');
            const rows = groups.flatMap(group => Array.from(group.querySelectorAll('.duplicate-transaction')));
            const keepIds = new Set();
            groups.forEach(group => {
                if (group.querySelector('.duplicate-keep-all').checked) {
                    group.querySelectorAll('.duplicate-transaction').forEach(row => {
                        keepIds.add(row.dataset.transactionId);
                    });
                } else {
                    const keepRadio = group.querySelector('.duplicate-keep-radio:checked');
                    if (keepRadio) keepIds.add(keepRadio.value);
                }
            });

            content.querySelectorAll('.duplicate-transaction').forEach(row => {
                const isKept = keepIds.has(row.dataset.transactionId);
                row.classList.toggle('table-success', isKept);
                row.classList.toggle('table-danger', !isKept);
            });

            document.getElementById('duplicatesSummary').textContent =
                `${keepIds.size} transaction(s) marked to keep across ${groups.length} group(s); ${rows.length - keepIds.size} unkept transaction(s) marked for deletion`;
        }

        function applyDuplicateFilters() {
            const query = content.querySelector('.duplicate-description-search').value.trim().toLowerCase();
            const lockFilter = content.querySelector('.duplicate-lock-filter').value;
            const groups = content.querySelectorAll('.duplicate-group');
            let visibleGroups = 0;

            groups.forEach(group => {
                const descriptionMatches = !query || Array.from(group.querySelectorAll('.duplicate-transaction'))
                    .some(row => row.dataset.transactionDescription.toLowerCase().includes(query));
                const lockStatusMatches = lockFilter === 'all' || group.dataset.lockStatus === lockFilter;
                const matches = descriptionMatches && lockStatusMatches;
                group.style.display = matches ? '' : 'none';
                if (matches) visibleGroups++;
            });

            content.querySelector('.duplicate-search-empty').style.display =
                visibleGroups === 0 ? 'block' : 'none';
            updateDuplicateSummary();
        }

        content.addEventListener('click', function (event) {
            const button = event.target.closest('.duplicate-lock-toggle');
            if (!button) return;

            const transactionId = button.dataset.transactionId;
            button.disabled = true;
            button.style.opacity = '0.5';

            fetch(`/transactions/${encodeURIComponent(transactionId)}/toggle-lock`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
            .then(response => {
                if (!response.ok) throw new Error(`Request failed with status ${response.status}`);
                return response.json();
            })
            .then(data => {
                if (!data.success) throw new Error(data.message || 'Unable to update transaction lock.');

                button.dataset.locked = data.is_locked ? 'true' : 'false';
                button.title = data.is_locked ? 'Click to unlock' : 'Click to lock';
                button.setAttribute('aria-label', data.is_locked ? 'Unlock transaction' : 'Lock transaction');
                button.innerHTML = data.is_locked
                    ? '<i class="fas fa-lock text-warning"></i>'
                    : '<i class="fas fa-lock-open text-muted"></i>';
                const group = button.closest('.duplicate-group');
                const hasUnlockedTransaction = Array.from(group.querySelectorAll('.duplicate-lock-toggle'))
                    .some(lockButton => lockButton.dataset.locked === 'false');
                group.dataset.lockStatus = hasUnlockedTransaction ? 'unlocked' : 'locked';
                applyDuplicateFilters();
            })
            .catch(error => {
                console.error('Error toggling transaction lock:', error);
                alert(error.message || 'Error toggling transaction lock. Please try again.');
            })
            .finally(() => {
                button.disabled = false;
                button.style.opacity = '1';
            });
        });

        content.addEventListener('input', function (event) {
            if (!event.target.matches('.duplicate-description-search')) return;
            applyDuplicateFilters();
        });

        content.addEventListener('change', function (event) {
            if (event.target.matches('.duplicate-lock-filter')) {
                applyDuplicateFilters();
            } else if (event.target.matches('.duplicate-keep-all')) {
                event.target.closest('.duplicate-group').querySelectorAll('.duplicate-keep-radio').forEach(radio => {
                    radio.disabled = event.target.checked;
                });
                updateDuplicateSummary();
            } else if (event.target.matches('.duplicate-keep-radio')) {
                updateDuplicateSummary();
            }
        });

        findDuplicatesBtn.addEventListener('click', function () {
            // Reset modal state
            document.getElementById('duplicatesLoading').style.display = 'block';
            content.style.display = 'none';
            document.getElementById('duplicatesModalFooter').style.display = 'none';

            const modal = new bootstrap.Modal(document.getElementById('duplicatesModal'));
            modal.show();

            fetch(`/transactions/find-duplicates${window.location.search}`, {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
            .then(response => {
                if (!response.ok) throw new Error(`Request failed with status ${response.status}`);
                return response.json();
            })
            .then(data => {
                document.getElementById('duplicatesLoading').style.display = 'none';

                if (!data.duplicate_groups || data.duplicate_groups.length === 0) {
                    content.innerHTML = '<div class="alert alert-success"><i class="fas fa-check-circle"></i> No duplicate transactions found.</div>';
                    content.style.display = 'block';
                    return;
                }

                let html = `<div class="alert alert-warning"><i class="fas fa-exclamation-triangle"></i> Found <strong>${data.duplicate_groups.length}</strong> group(s) of possible duplicates (<strong>${data.total_duplicates}</strong> extra record(s)). Choose one transaction to keep or keep all in a group; unkept transactions will be deleted.</div>`;
                html += `<div class="row g-2 align-items-end mb-3">
                    <div class="col-12 col-md-8">
                        <label for="duplicateDescriptionSearch" class="form-label">Search transaction descriptions</label>
                        <input type="search" class="form-control duplicate-description-search" id="duplicateDescriptionSearch" placeholder="Search descriptions..." autocomplete="off">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="duplicateLockFilter" class="form-label">Lock status</label>
                        <select class="form-select duplicate-lock-filter" id="duplicateLockFilter">
                            <option value="unlocked" selected>Has unlocked transaction</option>
                            <option value="all">All lock states</option>
                            <option value="locked">All transactions locked</option>
                        </select>
                    </div>
                </div>
                <div class="alert alert-secondary duplicate-search-empty" style="display:none;">No duplicate groups match these filters.</div>`;

                data.duplicate_groups.forEach(function (group, gi) {
                    const hasUnlockedTransaction = group.some(txn => !txn.is_locked);
                    html += `<div class="card mb-3 border-warning duplicate-group" data-lock-status="${hasUnlockedTransaction ? 'unlocked' : 'locked'}">
                        <div class="card-header bg-warning bg-opacity-10 py-2 d-flex justify-content-between align-items-center">
                            <div><strong>Group ${gi + 1}</strong> — ${escapeHtml(group[0].bank)} &nbsp;|&nbsp; Transaction date: ${escapeHtml(group[0].transaction_date)} &nbsp;|&nbsp; Posted date: ${escapeHtml(group[0].posted_date)}</div>
                            <label class="form-check-label text-nowrap ms-3"><input type="checkbox" class="form-check-input duplicate-keep-all"> Keep all (${group.length}/${group.length})</label>
                        </div>
                        <div class="card-body p-0">
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th width="60" class="text-center">Keep</th>
                                    <th>ID</th><th>Posted</th><th>Txn Date</th><th>Description</th><th>Bank</th><th class="text-right">Debit</th><th class="text-right">Credit</th><th>Type</th><th>Locked</th>
                                </tr>
                            </thead>
                            <tbody>`;
                    group.forEach(function (txn, ti) {
                        const checked = ti === 0 ? 'checked' : '';
                        const id = escapeHtml(txn.id);
                        const debit = Number.parseFloat(txn.debit) || 0;
                        const credit = Number.parseFloat(txn.credit) || 0;
                        html += `<tr class="duplicate-transaction${ti === 0 ? ' table-success' : ''}" data-transaction-id="${id}" data-transaction-description="${escapeHtml(txn.transaction_detail)}">
                            <td class="text-center"><input type="radio" class="form-check-input duplicate-keep-radio" name="duplicate-keep-${gi}" value="${id}" aria-label="Keep transaction ${id}" ${checked}></td>
                            <td>${id}</td>
                            <td>${escapeHtml(txn.posted_date)}</td>
                            <td>${escapeHtml(txn.transaction_date)}</td>
                            <td>${escapeHtml(txn.transaction_detail)}</td>
                            <td>${escapeHtml(txn.bank)}</td>
                            <td class="text-right text-danger">${debit > 0 ? '$' + debit.toFixed(2) : '-'}</td>
                            <td class="text-right text-success">${credit > 0 ? '$' + credit.toFixed(2) : '-'}</td>
                            <td>${escapeHtml(txn.spending_type)}</td>
                            <td class="text-center"><button type="button" class="btn btn-sm p-0 border-0 bg-transparent duplicate-lock-toggle" data-transaction-id="${id}" data-locked="${txn.is_locked ? 'true' : 'false'}" title="${txn.is_locked ? 'Click to unlock' : 'Click to lock'}" aria-label="${txn.is_locked ? 'Unlock transaction' : 'Lock transaction'}"><i class="fas fa-${txn.is_locked ? 'lock text-warning' : 'lock-open text-muted'}"></i></button></td>
                        </tr>`;
                    });
                    html += `</tbody></table></div></div>`;
                });

                content.innerHTML = html;
                content.style.display = 'block';
                document.getElementById('duplicatesModalFooter').style.display = 'flex';
                applyDuplicateFilters();
            })
            .catch(err => {
                console.error('Error fetching duplicate transactions:', err);
                document.getElementById('duplicatesLoading').style.display = 'none';
                content.innerHTML = '<div class="alert alert-danger">Error fetching duplicates. Please try again.</div>';
                content.style.display = 'block';
            });
        });
    }

    // Delete selected duplicates
    const deleteBtn = document.getElementById('deleteSelectedDuplicatesBtn');
    if (deleteBtn) {
        deleteBtn.addEventListener('click', function () {
        const groups = Array.from(document.querySelectorAll('#duplicatesContent .duplicate-group'))
            .filter(group => group.style.display !== 'none');
        if (groups.length === 0) {
            alert('There are no visible duplicate groups to process.');
            return;
        }
        const incompleteGroup = groups.some(group =>
            !group.querySelector('.duplicate-keep-all').checked &&
            !group.querySelector('.duplicate-keep-radio:checked')
            );
            if (incompleteGroup) {
                alert('Choose a transaction to keep or select Keep all in every duplicate group.');
                return;
            }

            const keepIds = new Set();
            groups.forEach(group => {
                if (group.querySelector('.duplicate-keep-all').checked) {
                    group.querySelectorAll('.duplicate-transaction').forEach(row => {
                        keepIds.add(row.dataset.transactionId);
                    });
                } else {
                    keepIds.add(group.querySelector('.duplicate-keep-radio:checked').value);
                }
            });
            const ids = groups.flatMap(group => Array.from(group.querySelectorAll('.duplicate-transaction')))
                .map(row => row.dataset.transactionId)
                .filter(id => !keepIds.has(id));
            if (ids.length === 0) {
                alert('There are no unkept transactions to delete.');
                return;
            }
            if (!confirm(`Delete ${ids.length} unkept transaction(s)? Locked transactions will be skipped.`)) return;

            fetch('/transactions/delete-duplicates', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ transaction_ids: ids })
            })
            .then(response => {
                if (!response.ok) throw new Error(`Request failed with status ${response.status}`);
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    bootstrap.Modal.getInstance(document.getElementById('duplicatesModal')).hide();
                    alert(data.message);
                    window.location.reload();
                } else {
                    alert('Error: ' + (data.message || 'Unknown error'));
                }
            })
            .catch(error => {
                console.error('Error deleting duplicate transactions:', error);
                alert('Error deleting duplicates. Please try again.');
            });
        });
    }
});
</script>
@endpush

@endsection