<!DOCTYPE html>
<html>
<body>
    <p>{{ $chatterMessage->record_label }}</p>
    {!! $chatterMessage->body !!}
    @if (! empty($signature))
        <div>{!! $signature !!}</div>
    @endif
    @if (! empty($buttons))
        <p>
            @foreach ($buttons as $button)
                <a href="{{ $button['url'] }}">{{ $button['title'] }}</a>
            @endforeach
        </p>
    @endif
</body>
</html>
