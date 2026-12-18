<p>Hello {{ $user->name }},</p>
<p>Your <strong>Rainbow Properties CRM</strong> account has been created.</p>
<ul>
    <li><strong>User ID:</strong> {{ $user->user_code }}</li>
    <li><strong>Role:</strong> {{ $user->roleLabel() }}</li>
    <li><strong>Login URL:</strong> {{ route('login') }}</li>
    <li><strong>Email:</strong> {{ $user->email }}</li>
    <li><strong>Temporary Password:</strong> {{ $plainPassword }}</li>
</ul>
<p>Please sign in and change your password from the Profile screen.</p>
