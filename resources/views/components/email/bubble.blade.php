{{--
  One chat message. The reader's own messages sit on the right in a dark
  bubble; everyone else's on the left in a grey bubble with initials.
  Tables and inline styles only, so Outlook and Gmail keep the layout.

  Props: author, initials, body, mine (bool), at (e.g. "2 Dec, 14:05"), first (first of a run by this author)
--}}
@props(['author', 'initials' => '?', 'body', 'mine' => false, 'at' => null, 'first' => true])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 {{ $first ? '4' : '2' }}px;">
  <tr>
    @if ($mine)
      <td width="15%" style="font-size:0;line-height:0;">&nbsp;</td>
      <td align="right" style="padding:0;">
        @if ($first)
          <div style="padding:0 6px 3px;font-size:11px;color:#a1a1aa;">You{{ $at ? ' · '.$at : '' }}</div>
        @endif
        <table role="presentation" cellpadding="0" cellspacing="0" align="right">
          <tr>
            <td style="background:#18181b;color:#ffffff;border-radius:18px 18px 4px 18px;padding:10px 14px;font-size:14px;line-height:1.5;text-align:left;">{!! nl2br(e($body)) !!}</td>
          </tr>
        </table>
      </td>
    @else
      <td width="36" valign="bottom" style="padding:0 8px 0 0;">
        @if ($first)
          <table role="presentation" cellpadding="0" cellspacing="0">
            <tr>
              <td width="28" height="28" align="center" valign="middle" style="width:28px;height:28px;border-radius:14px;background:#e4e4e7;color:#3f3f46;font-size:11px;font-weight:700;line-height:28px;">{{ $initials }}</td>
            </tr>
          </table>
        @endif
      </td>
      <td align="left" style="padding:0;">
        @if ($first)
          <div style="padding:0 6px 3px;font-size:11px;color:#a1a1aa;"><b style="color:#52525b;font-weight:600;">{{ $author }}</b>{{ $at ? ' · '.$at : '' }}</div>
        @endif
        <table role="presentation" cellpadding="0" cellspacing="0" align="left">
          <tr>
            <td style="background:#f4f4f5;color:#18181b;border-radius:18px 18px 18px 4px;padding:10px 14px;font-size:14px;line-height:1.5;">{!! nl2br(e($body)) !!}</td>
          </tr>
        </table>
      </td>
      <td width="15%" style="font-size:0;line-height:0;">&nbsp;</td>
    @endif
  </tr>
</table>
