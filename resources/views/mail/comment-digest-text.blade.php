{{ count($items) }} new comment(s) on {{ $previewName }} · {{ $projectName }} · {{ $roundName }}

@foreach ($items as $item)
- {{ $item['author'] }} on {{ $item['creative'] }}{{ $item['reply'] ? ' (reply)' : '' }}:
  {{ $item['body'] }}

@endforeach
Open in Update: {{ $link }}
