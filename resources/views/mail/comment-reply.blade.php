<x-email.layout :preheader="$replier.' replied: '.\Illuminate\Support\Str::limit($reply, 80)" reason="You get this because you commented on this preview.">
  <p style="margin:0 0 6px;font-size:12px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#a1a1aa;">{{ $previewName }}</p>
  <h1 style="margin:0 0 6px;font-size:22px;line-height:1.3;font-weight:700;color:#111113;">{{ $replier }} replied</h1>
  <p style="margin:0 0 24px;color:#52525b;">On {{ $creative }} · {{ $roundName }}</p>

  <x-email.comment author="You wrote" :body="$original" :creative="$creative" muted />
  <x-email.comment :author="$replier" :body="$reply" tag="Reply" />

  <x-email.button :url="$link">View and reply</x-email.button>
</x-email.layout>
