@php
  // approved = green, withdrawn = amber, issue = red
  [$dot, $bg, $fg] = match ($tone) {
      'good' => ['#10b981', '#ecfdf5', '#047857'],
      'warn' => ['#f59e0b', '#fffbeb', '#b45309'],
      default => ['#ef4444', '#fef2f2', '#b91c1c'],
  };
@endphp
<x-email.layout :preheader="$line" reason="You get this because you work on this preview.">
  <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 18px;">
    <tr>
      <td style="background:{{ $bg }};border-radius:999px;padding:6px 12px;font-size:12px;font-weight:600;color:{{ $fg }};">
        <span style="display:inline-block;width:8px;height:8px;border-radius:999px;background:{{ $dot }};margin-right:6px;vertical-align:middle;"></span>{{ $title }}
      </td>
    </tr>
  </table>
  <h1 style="margin:0 0 20px;font-size:20px;line-height:1.35;font-weight:700;color:#111113;">{{ $line }}</h1>

  @if ($note)
    <x-email.comment author="Their note" :body="$note" muted />
  @endif

  <x-email.button :url="$link">Open in Update</x-email.button>
</x-email.layout>
