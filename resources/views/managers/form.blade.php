@extends('layouts.app')

@section('title', $manager->exists ? 'Edit Manager' : 'Create New Manager')
@section('pretitle', 'Manager Management')

@section('actions')
<a href="{{ route('managers.index') }}" class="btn btn-outline-secondary">Back</a>
@endsection

@section('content')
<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ $manager->exists ? route('managers.update', $manager) : route('managers.store') }}" enctype="multipart/form-data">
            @csrf
            @if($manager->exists) @method('PUT') @endif

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label required">Full Name</label>
                    <input type="text" name="name" value="{{ old('name', $manager->name) }}" class="form-control" required minlength="2" maxlength="100">
                </div>
                <div class="col-md-4">
                    <label class="form-label required">Phone Number</label>
                    <input type="text" name="phone" value="{{ old('phone', $manager->phone) }}" class="form-control" placeholder="+971501234567" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label required">Email</label>
                    <input type="email" name="email" value="{{ old('email', $manager->email) }}" class="form-control" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Profile Image (JPG/PNG, max 2 MB)</label>
                    <input type="file" name="avatar" class="form-control" accept="image/jpeg,image/png">
                </div>

                <div class="col-md-12">
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="panel_access" value="1" id="panelAccessToggle"
                            {{ old('panel_access', $manager->panel_access) ? 'checked' : '' }}>
                        <span class="form-check-label fw-semibold">Give admin panel access</span>
                    </label>
                    <!--<div class="form-hint">When enabled, the backend auto-generates a password and emails it to the manager.</div>-->
                </div>
                {{--
                <div class="col-md-12" id="permissionsBox" style="display: {{ old('panel_access', $manager->panel_access) ? 'block' : 'none' }};">
                    <label class="form-label required">Admin Panel Permissions</label>
                    @php($perms = old('permissions', $manager->permissions ?? []))
                    <div class="d-flex gap-4">
                        <label class="form-check">
                            <input type="checkbox" name="permissions[]" value="{{ \App\Models\User::PERM_MANAGE_AGENTS }}" class="form-check-input"
                                {{ in_array(\App\Models\User::PERM_MANAGE_AGENTS, $perms, true) ? 'checked' : '' }}>
                            <span class="form-check-label">Add / Edit / Block Agent</span>
                        </label>
                        <label class="form-check">
                            <input type="checkbox" name="permissions[]" value="{{ \App\Models\User::PERM_MANAGE_MANAGERS }}" class="form-check-input"
                                {{ in_array(\App\Models\User::PERM_MANAGE_MANAGERS, $perms, true) ? 'checked' : '' }}>
                            <span class="form-check-label">Add / Edit / Block Manager</span>
                        </label>
                    </div>
                </div>
                --}}
            </div>

            <div class="mt-4 d-flex justify-content-end gap-2">
                <a href="{{ route('managers.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">{{ $manager->exists ? 'Save Changes' : 'Create Manager' }}</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
// document.getElementById('panelAccessToggle').addEventListener('change', function () {
//     document.getElementById('permissionsBox').style.display = this.checked ? 'block' : 'none';
// });
</script>
@endpush
