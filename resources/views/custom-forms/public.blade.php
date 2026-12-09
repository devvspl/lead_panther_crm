<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>{{ $schema['name'] }}</title><link rel="stylesheet" href="{{ asset('custom-forms.css') }}"><script src="{{ asset('custom-forms.js') }}" defer></script></head>
<body>
    @include('custom-forms.renderer', ['preview' => $preview ?? false])
</body></html>
