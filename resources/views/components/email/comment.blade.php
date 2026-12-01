{{--
  One comment as a card: who, on which creative, and the words.
  Props: author, body, creative (e.g. "300x250"), tag (e.g. "Reply"), muted (lighter card)
--}}
@props(['author', 'body', 'creative' => null, 'tag' => null, 'muted' => false])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 10px;">
  <tr>
    <td style="border:1px solid #e4e4e7;border-radius:12px;padding:14px 16px;background:{{ $muted ? '#fafafa' : '#ffffff' }};">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
          <td style="font-size:13px;font-weight:600;color:#18181b;">{{ $author }}</td>
          <td align="right" style="white-space:nowrap;">
            @if ($tag)
              <span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;background:#f4f4f5;color:#71717a;font-size:11px;font-weight:500;">{{ $tag }}</span>
            @endif
            @if ($creative)
              <span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;background:#18181b;color:#ffffff;font-size:11px;font-weight:600;font-family:'SFMono-Regular',Menlo,Consolas,monospace;">{{ $creative }}</span>
            @endif
          </td>
        </tr>
        <tr>
          <td colspan="2" style="padding-top:6px;font-size:14px;line-height:1.55;color:#3f3f46;">{!! nl2br(e($body)) !!}</td>
        </tr>
      </table>
    </td>
  </tr>
</table>
