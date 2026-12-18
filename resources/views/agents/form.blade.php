@extends('layouts.app')

@section('title', $agent->exists ? 'Edit Agent' : 'Create New Agent')
@section('pretitle', 'Agent Management')

@section('actions')
<a href="{{ route('agents.index') }}" class="btn btn-outline-secondary">Back</a>
@endsection

@section('content')
<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ $agent->exists ? route('agents.update', $agent) : route('agents.store') }}" enctype="multipart/form-data">
            @csrf
            @if($agent->exists) @method('PUT') @endif

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label required">Full Name</label>
                    <input type="text" name="name" value="{{ old('name', $agent->name) }}" class="form-control" required minlength="2" maxlength="100">
                </div>
                <div class="col-md-4">
                    <label class="form-label required">Phone Number</label>
                    <input type="text" name="phone" value="{{ old('phone', $agent->phone) }}" class="form-control" placeholder="+971521001000" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label required">Email</label>
                    <input type="email" name="email" value="{{ old('email', $agent->email) }}" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label required">Assign Agent to Manager</label>
                    <select name="manager_id" class="form-select" required>
                        @foreach($managers as $m)
                            <option value="{{ $m->id }}" {{ old('manager_id', $agent->manager_id) == $m->id ? 'selected' : '' }}>
                                {{ $m->name }} ({{ $m->user_code }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <!--<div class="col-md-12">-->
                <!--    <label class="form-check form-switch">-->
                <!--        <input class="form-check-input" type="checkbox" name="panel_access" value="1" id="panelAccessToggle"-->
                <!--            {{ old('panel_access', $agent->panel_access) ? 'checked' : '' }}>-->
                <!--        <span class="form-check-label fw-semibold">Give admin panel access</span>-->
                <!--    </label>-->
                <!--    <div class="form-hint">When enabled, the backend auto-generates a password and emails it to the agent.</div>-->
                <!--</div>-->
                <div class="col-md-6">
                    <label class="form-label">Profile Image (JPG/PNG, max 2 MB)</label>
                    <input type="file" name="avatar" class="form-control" accept="image/jpeg,image/png">
                </div>
            </div>

            <div class="form-hint mt-3">
                Auto generated password will be sent to agent email so the agent can sign into the agent mobile application.
            </div>

            <div class="mt-4 d-flex justify-content-end gap-2">
                <a href="{{ route('agents.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">{{ $agent->exists ? 'Save Changes' : 'Create Agent' }}</button>
            </div>
        </form>
    </div>
</div>
@endsection
