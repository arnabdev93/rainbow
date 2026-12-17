<div class="card mb-2 kanban-card" data-lead-id="{{ $lead->id }}">
    <div class="card-body p-2">
        <div class="d-flex justify-content-between align-items-start mb-1">
            <a href="{{ route('leads.show', $lead) }}" class="fw-semibold text-reset text-decoration-none">
                {{ $lead->client_name }}
            </a>
            @if($lead->isFromMeta())
                <span class="badge bg-blue-lt" title="Meta Lead Ad"><i class="ti ti-brand-meta"></i></span>
            @endif
        </div>
        <div class="small text-secondary mb-1">
            <i class="ti ti-phone me-1"></i>{{ $lead->phone }}
        </div>
        <div class="small text-secondary mb-1">
            {{ $lead->property_type ?? 'Property' }} · {{ $lead->formattedBudget() }}
        </div>
        <div class="d-flex justify-content-between align-items-center mt-2 pt-1 border-top">
            <span class="small text-secondary">{{ $lead->agent?->name ?? 'Unassigned' }}</span>
            <span class="small text-muted">{{ $lead->updated_at->diffForHumans(null, true) }}</span>
        </div>
    </div>
</div>