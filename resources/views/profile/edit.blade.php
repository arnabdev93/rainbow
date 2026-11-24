@extends('layouts.app')

@section('title', 'Profile & Password')
@section('pretitle', 'Account')

@section('content')
<div class="row row-cards">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header"><h3 class="card-title">My Profile</h3></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-4 text-secondary">User ID</dt>
                    <dd class="col-8 fw-semibold">{{ $user->user_code }}</dd>
                    <dt class="col-4 text-secondary">Full Name</dt>
                    <dd class="col-8">{{ $user->name }}</dd>
                    <dt class="col-4 text-secondary">Email</dt>
                    <dd class="col-8">{{ $user->email }}</dd>
                    <dt class="col-4 text-secondary">Phone</dt>
                    <dd class="col-8">{{ $user->phone ?? '—' }}</dd>
                    <dt class="col-4 text-secondary">Role</dt>
                    <dd class="col-8"><span class="badge bg-primary-lt">{{ $user->roleLabel() }}</span></dd>
                    @if($user->manager)
                        <dt class="col-4 text-secondary">Manager</dt>
                        <dd class="col-8">{{ $user->manager->name }}</dd>
                    @endif
                </dl>
            </div>
        </div>
    </div>

    <div class="col-md-7">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Change Password</h3></div>
            <div class="card-body">
                <form method="POST" action="{{ route('profile.password') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label required">Current Password</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label required">New Password</label>
                        <input type="password" name="password" class="form-control" minlength="8" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label required">Confirm New Password</label>
                        <input type="password" name="password_confirmation" class="form-control" minlength="8" required>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-lock me-1"></i> Update Password
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
