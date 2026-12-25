<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Lead Panther CRM') }} - Emergency Unlock</title>
    <style>
        body {
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #0a0a0a;
            color: #f5f5f5;
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            max-width: 440px;
            width: 100%;
            background: #141414;
            border: 1px solid #262626;
            border-radius: 16px;
            padding: 28px;
        }
        h1 { font-size: 20px; margin: 0 0 8px; }
        p { font-size: 13px; color: #a3a3a3; line-height: 1.5; margin: 0 0 20px; }
        label { display: block; font-size: 12px; font-weight: 600; color: #d4d4d4; margin-bottom: 6px; }
        input {
            width: 100%;
            box-sizing: border-box;
            background: #0a0a0a;
            border: 1px solid #333;
            color: #fff;
            border-radius: 8px;
            padding: 10px 12px;
            font-size: 14px;
            margin-bottom: 14px;
        }
        button {
            width: 100%;
            background: #fff;
            color: #000;
            border: none;
            border-radius: 8px;
            padding: 10px 16px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
        }
        .error {
            background: rgba(239, 68, 68, 0.15);
            border: 1px solid rgba(239, 68, 68, 0.3);
            color: #fca5a5;
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 14px;
        }
    </style>
</head>
<body>
    <div class="card">
        <h1>Emergency System Unlock</h1>
        <p>{{ $reason }}</p>

        @if ($errors->any())
            <div class="error">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('system-unlock.submit') }}">
            @csrf
            <label for="token">Emergency Unlock Token</label>
            <input id="token" name="token" type="password" value="{{ old('token', $token) }}" required autocomplete="off" placeholder="Paste emergency unlock token">
            <button type="submit">Restore All Operations</button>
        </form>
    </div>
</body>
</html>
