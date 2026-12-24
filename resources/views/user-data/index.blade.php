@extends('layouts.app')

@section('title', 'Third Party Leads Import')
@section('pretitle', 'Third Party Leads Import')

@section('actions')
<div class="btn-list">
    <a href="{{ route('user-data.template') }}" class="btn btn-outline-success">
        <i class="ti ti-download me-1"></i> Download Sample (.xlsx)
    </a>
</div>
@endsection

@section('content')
<div class="row row-cards">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Upload Excel / CSV File</h3></div>
            <div class="card-body">
                <p class="small text-secondary">
                    Accepted formats: <code>.xlsx</code>, <code>.xls</code>, <code>.csv</code> (max 5 MB / 5,000 rows).<br>
                    Columns: @foreach($columns as $col)<code>{{ $col }}</code>@if(!$loop->last), @endif @endforeach
                </p>
                <form method="POST" action="{{ route('user-data.preview') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label required">Select File</label>
                        <input type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="ti ti-file-check me-1"></i> Validate & Preview
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        @if($preview)
            <div class="card mb-3 border-primary">
                <div class="card-header">
                    <h3 class="card-title">Validation Preview: {{ $preview['file_name'] }}</h3>
                </div>
                <div class="card-body">
                    <div class="row text-center mb-3">
                        <div class="col-4">
                            <div class="h2 mb-0">{{ $preview['total_rows'] }}</div>
                            <div class="small text-secondary">Total Rows</div>
                        </div>
                        <div class="col-4">
                            <div class="h2 mb-0 text-green">{{ count($preview['valid_rows']) }}</div>
                            <div class="small text-secondary">Valid Rows</div>
                        </div>
                        <div class="col-4">
                            <div class="h2 mb-0 text-danger">{{ count($preview['invalid_rows']) }}</div>
                            <div class="small text-secondary">Invalid Rows</div>
                        </div>
                    </div>

                    @if(count($preview['invalid_rows']) > 0)
                        <div class="table-responsive mb-3" style="max-height: 200px;">
                            <table class="table table-sm table-bordered">
                                <thead><tr><th>Row</th><th>Name</th><th>Phone</th><th>Error Reason</th></tr></thead>
                                <tbody>
                                    @foreach(array_slice($preview['invalid_rows'], 0, 20) as $err)
                                        <tr>
                                            <td>{{ $err['row'] }}</td>
                                            <td>{{ $err['name'] }}</td>
                                            <td>{{ $err['phone'] }}</td>
                                            <td class="text-danger small">{{ $err['reason'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('user-data.confirm') }}">
                        @csrf
                        <button type="submit" class="btn btn-success w-100" {{ count($preview['valid_rows']) === 0 ? 'disabled' : '' }}>
                            <i class="ti ti-check me-1"></i> Confirm & Import {{ count($preview['valid_rows']) }} Valid Rows
                        </button>
                    </form>
                    <form method="POST" action="{{ route('user-data.cancel') }}" class="mt-2">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary w-100">
                            <i class="ti ti-x me-1"></i> Cancel & Upload New File
                        </button>
                    </form>
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header"><h3 class="card-title">Recent Import History</h3></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>File</th>
                            <th>By</th>
                            <th class="text-center">Success / Failed</th>
                            <th>Date</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($jobs as $job)
                            <tr>
                                <td class="fw-medium">{{ $job->file_name }}</td>
                                <td class="small">{{ $job->uploader?->name ?? '—' }}</td>
                                <td class="text-center">
                                    <span class="badge bg-green-lt">{{ $job->success_rows }}</span>
                                    <span class="badge bg-red-lt">{{ $job->failed_rows }}</span>
                                </td>
                                <td class="small text-secondary">{{ $job->created_at->format('d M Y, H:i') }}</td>
                                <td>
                                    @if($job->failed_rows > 0)
                                        <a href="{{ route('user-data.errors', $job) }}" class="btn btn-sm btn-outline-danger">Errors CSV</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-4">No imports yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
