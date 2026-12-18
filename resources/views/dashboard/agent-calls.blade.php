@extends('layouts.app')

@section('title', $agent->name . ' — Call Log')
@section('pretitle', 'Agent Productivity')

@section('actions')
<a href="{{ route('dashboard', request()->except(['outcome', 'page'])) }}" class="btn btn-outline-secondary">
    <i class="ti ti-arrow-left me-1"></i> Back to Dashboard
</a>
@endsection

@section('content')
@php
    $labels = [
        'all' => 'All Calls', 'connected' => 'Connected', 'not_answered' => 'Not Answered',
        'busy' => 'Busy', 'wrong_number' => 'Wrong Number',
    ];
    $badge = ['connected' => 'green', 'not_answered' => 'yellow', 'busy' => 'orange', 'wrong_number' => 'red'];
    $fmt = fn ($s) => $s ? ($s >= 3600 ? gmdate('H:i:s', $s) : gmdate('i:s', $s)) : '—';
@endphp

<div class="card mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="h3 mb-0">{{ $agent->name }}</div>
            <div class="text-secondary small">
                {{ $agent->user_code }} · Manager: {{ $agent->manager?->name ?? '—' }}
            </div>
        </div>
        <div class="text-secondary small">
            @if($dateFrom && $dateTo)
                {{ \Carbon\Carbon::parse($dateFrom)->format('d M Y') }} – {{ \Carbon\Carbon::parse($dateTo)->format('d M Y') }}
            @else
                {{ ['today' => 'Today', '7days' => 'Last 7 Days', '30days' => 'Last 30 Days', 'all' => 'All Time'][$datePreset] ?? 'Custom' }}
            @endif
            · Total talk time: <strong>{{ $fmt($totalDuration) }}</strong>
        </div>
    </div>
</div>

<div class="row row-cards mb-3">
    @foreach($labels as $key => $label)
        <div class="col-6 col-lg">
            <a href="{{ request()->fullUrlWithQuery(['outcome' => $key === 'all' ? null : $key, 'page' => null]) }}"
               class="card card-sm clickable-card {{ ($outcome ?: 'all') === $key ? 'border-primary' : '' }}">
                <div class="card-body">
                    <div class="text-secondary small">{{ $label }}</div>
                    <div class="h2 mb-0">{{ $outcomeCounts[$key] }}</div>
                </div>
            </a>
        </div>
    @endforeach
</div>

<div class="card">
    <div class="card-header"><h3 class="card-title">Call Log</h3></div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover">
            <thead>
                <tr>
                    <th>Date & Time</th>
                    <th>Lead</th>
                    <th>Duration</th>
                    <th>Outcome</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
                @forelse($calls as $call)
                    <tr>
                        <td>
                            <div>{{ $call->call_time?->format('d M Y') }}</div>
                            <div class="text-secondary small">{{ $call->call_time?->format('h:i A') }}</div>
                        </td>
                        <td>
                            @if($call->lead)
                                <a href="{{ route('leads.show', $call->lead) }}" class="fw-semibold">{{ $call->lead->name }}</a>
                                <div class="text-secondary small">{{ $call->lead->lead_code }}</div>
                            @else
                                —
                            @endif
                        </td>
                        <td>{{ $fmt($call->duration_seconds) }}</td>
                        <td>
                            <span class="badge bg-{{ $badge[$call->outcome] ?? 'secondary' }}-lt">
                                {{ $labels[$call->outcome] ?? ucfirst(str_replace('_', ' ', $call->outcome)) }}
                            </span>
                        </td>
                        <td class="text-secondary small">{{ \Illuminate\Support\Str::limit($call->note, 80) ?: '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center text-secondary py-4">No calls found for the selected filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($calls->hasPages())
        <div class="card-footer">{{ $calls->links() }}</div>
    @endif
</div>
@endsection