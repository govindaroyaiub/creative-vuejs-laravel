{{-- The one call to action of an email: a black pill, left-aligned. --}}
@props(['url'])
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:28px 0 4px;">
  <tr>
    <td style="border-radius:999px;background:#111113;">
      <a href="{{ $url }}" target="_blank" rel="noopener" style="display:inline-block;padding:13px 24px;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:14px;font-weight:600;line-height:1;color:#ffffff;text-decoration:none;border-radius:999px;">{{ $slot }} &rarr;</a>
    </td>
  </tr>
</table>
<p style="margin:14px 0 0;font-size:12px;line-height:1.5;color:#a1a1aa;">Button not working? Paste this into your browser:<br><a href="{{ $url }}" style="color:#71717a;word-break:break-all;">{{ $url }}</a></p>
