@php
  // Older mails queued before the thread existed: fall back to comment + reply.
  $messages = $thread ?: [
    ['author' => 'You', 'initials' => '', 'body' => $original, 'mine' => true, 'at' => null],
    ['author' => $replier, 'initials' => mb_strtoupper(mb_substr($replier, 0, 1)), 'body' => $reply, 'mine' => false, 'at' => null],
  ];
@endphp
<x-email.layout :preheader="$replier.' replied: '.\Illuminate\Support\Str::limit($reply, 80)" reason="You get this because you commented on this preview.">
  <p style="margin:0 0 6px;font-size:12px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#a1a1aa;">{{ $previewName }}</p>
  <h1 style="margin:0 0 6px;font-size:22px;line-height:1.3;font-weight:700;color:#111113;">{{ $replier }} replied</h1>
  <p style="margin:0 0 20px;color:#52525b;">
    On <span style="display:inline-block;padding:1px 8px;border-radius:999px;background:#18181b;color:#ffffff;font-size:12px;font-weight:600;font-family:'SFMono-Regular',Menlo,Consolas,monospace;">{{ $creative }}</span> · {{ $roundName }}
  </p>

  {{-- The conversation --}}
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;border-top:1px solid #f0f0f1;">
    <tr>
      <td style="padding:18px 0 4px;">
        @foreach ($messages as $i => $m)
          @php($prev = $messages[$i - 1] ?? null)
          <x-email.bubble
            :author="$m['author']"
            :initials="$m['initials']"
            :body="$m['body']"
            :mine="$m['mine']"
            :at="$m['at']"
            :first="! $prev || $prev['author'] !== $m['author'] || $prev['mine'] !== $m['mine']"
          />
          @if (isset($messages[$i + 1]) && ($messages[$i + 1]['author'] !== $m['author'] || $messages[$i + 1]['mine'] !== $m['mine']))
            <div style="height:10px;line-height:10px;font-size:0;">&nbsp;</div>
          @endif
        @endforeach
      </td>
    </tr>
  </table>

  <x-email.button :url="$link">Reply in the preview</x-email.button>
</x-email.layout>
