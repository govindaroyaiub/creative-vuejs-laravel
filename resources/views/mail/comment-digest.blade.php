@php($n = count($items))
<x-email.layout :preheader="$n.' new comment'.($n === 1 ? '' : 's').' on '.$previewName.' · '.$roundName" reason="You get this because you work on this preview.">
  <p style="margin:0 0 6px;font-size:12px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#a1a1aa;">{{ $previewName }}</p>
  <h1 style="margin:0 0 6px;font-size:22px;line-height:1.3;font-weight:700;color:#111113;">{{ $n }} new comment{{ $n === 1 ? '' : 's' }}</h1>
  <p style="margin:0 0 24px;color:#52525b;">On <strong style="color:#18181b;">{{ $projectName }}</strong> · {{ $roundName }}</p>

  @foreach ($items as $item)
    <x-email.comment :author="$item['author']" :body="$item['body']" :creative="$item['creative']" :tag="$item['reply'] ? 'Reply' : null" />
  @endforeach

  <x-email.button :url="$link">Open in Update</x-email.button>
</x-email.layout>
