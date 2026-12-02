{{ $replier }} replied on {{ $creative }} · {{ $roundName }} ({{ $previewName }})

@forelse ($thread as $m)
{{ $m['mine'] ? 'You' : $m['author'] }}{{ $m['at'] ? ' ('.$m['at'].')' : '' }}:
{{ $m['body'] }}

@empty
You wrote:
{{ $original }}

{{ $replier }}:
{{ $reply }}

@endforelse
Reply in the preview: {{ $link }}
