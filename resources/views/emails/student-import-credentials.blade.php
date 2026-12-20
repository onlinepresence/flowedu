<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Student portal account') }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6;">
    <h2 style="color: #7c3aed;">{{ __('Welcome to :school', ['school' => \App\Models\School::current()?->name ?? config('app.name')]) }}</h2>

    <p>{{ __('Hello :name,', ['name' => trim(($student?->firstname ?? '').' '.($student?->lastname ?? '')) ?: $user->name]) }}</p>

    <p>{{ __('Your student portal account has been created. Use the details below to sign in:') }}</p>

    <table cellpadding="6" style="border: 1px solid #e5e7eb; border-radius: 6px;">
        <tr>
            <td><strong>{{ __('Username (index number)') }}</strong></td>
            <td style="font-family: monospace;">{{ $user->username }}</td>
        </tr>
        <tr>
            <td><strong>{{ __('Temporary password') }}</strong></td>
            <td style="font-family: monospace;">{{ $password }}</td>
        </tr>
        <tr>
            <td><strong>{{ __('Login') }}</strong></td>
            <td><a href="{{ $loginUrl }}">{{ $loginUrl }}</a></td>
        </tr>
    </table>

    <p>{{ __('After signing in you will be asked to change your password, then complete your onboarding details and activate your dashboard.') }}</p>

    <p style="color: #6b7280; font-size: 12px;">{{ __('If you did not expect this message, contact the administration office.') }}</p>
</body>
</html>
