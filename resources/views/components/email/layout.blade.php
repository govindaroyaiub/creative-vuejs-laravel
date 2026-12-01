{{--
  The look every Planet Nine email shares: logo, one white card on soft grey,
  a short footer saying why you got it. Plain tables and inline styles, which
  is what email clients (Outlook, Gmail, Apple Mail) render reliably.

  Props:
    preheader  the grey preview line inboxes show next to the subject
    reason     footer line: why this person got this email
--}}
@props(['preheader' => '', 'reason' => null])
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>{{ $preheader ?: 'Planet Nine' }}</title>
<style>
  body { margin: 0; padding: 0; background: #f4f4f5; }
  a { color: #111113; }
  @media (max-width: 600px) {
    .p9-card { padding: 28px 22px !important; border-radius: 0 !important; }
    .p9-outer { padding: 0 !important; }
  }
</style>
</head>
<body style="margin:0;padding:0;background:#f4f4f5;-webkit-text-size-adjust:100%;">
{{-- Inbox preview text (hidden in the email itself). --}}
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;mso-hide:all;">{{ $preheader }}&#8203;&#847;&#8203;&#847;&#8203;&#847;&#8203;&#847;&#8203;&#847;&#8203;&#847;</div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;">
  <tr>
    <td class="p9-outer" align="center" style="padding:40px 16px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">
        {{-- Logo --}}
        <tr>
          <td style="padding:0 4px 20px;">
            <a href="{{ config('app.url') }}" style="text-decoration:none;">
              <img src="{{ url('logos/planetnine.png') }}" width="122" height="39" alt="Planet Nine" style="display:block;border:0;height:39px;width:auto;">
            </a>
          </td>
        </tr>
        {{-- Card --}}
        <tr>
          <td class="p9-card" style="background:#ffffff;border:1px solid #e4e4e7;border-radius:16px;padding:36px 36px 32px;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#18181b;font-size:15px;line-height:1.6;">
            {{ $slot }}
          </td>
        </tr>
        {{-- Footer --}}
        <tr>
          <td style="padding:20px 8px 0;font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:12px;line-height:1.6;color:#a1a1aa;text-align:center;">
            @if ($reason)
              {{ $reason }}<br>
            @endif
            Planet Nine · Creative previews<br>
            © {{ date('Y') }} Planet Nine. All rights reserved.
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
