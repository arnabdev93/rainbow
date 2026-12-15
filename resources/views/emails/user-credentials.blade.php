<p>Hello {{ $user->name }},</p>
<p>Your account has been created as <strong>{{ ucfirst($user->role) }}</strong>.</p>
<p>
    Email: <strong>{{ $user->email }}</strong><br>
    Password: <strong>{{ $plainPassword }}</strong>
</p>
<p>Please login and change your password immediately.</p>
<p>Regards,<br>Rainbow Properties CRM</p>
