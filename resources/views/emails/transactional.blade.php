{{ $greeting }}

@foreach ($lines as $line)
{{ $line }}
@endforeach
@if ($actionLabel && $actionUrl)
{{ $actionLabel }}: {{ $actionUrl }}
@endif

Drypp
