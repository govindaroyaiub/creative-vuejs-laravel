<x-email.layout :preheader="'Your code is '.$code.' (valid '.\App\Services\GuestAuth::CODE_MINUTES.' minutes)'" reason="You asked for this code on a Planet Nine preview.">
  <h1 style="margin:0 0 8px;font-size:22px;line-height:1.3;font-weight:700;color:#111113;">Your code</h1>
  <p style="margin:0 0 24px;color:#52525b;">
    Hi {{ $name }}, use this code to comment and approve{{ $previewName ? ' on '.$previewName : '' }}.
  </p>

  <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
    <tr>
      <td align="center" style="background:#f4f4f5;border-radius:12px;padding:22px 12px;">
        <span style="font-family:'SFMono-Regular',Menlo,Consolas,monospace;font-size:34px;font-weight:700;letter-spacing:10px;color:#111113;">{{ $code }}</span>
      </td>
    </tr>
  </table>

  <p style="margin:20px 0 0;font-size:13px;color:#71717a;">
    It works for {{ \App\Services\GuestAuth::CODE_MINUTES }} minutes. Once you're in, this device is remembered for 30 days.
  </p>
  <p style="margin:12px 0 0;font-size:13px;color:#a1a1aa;">Didn't ask for this? You can ignore this email; nobody can use the code without it.</p>
</x-email.layout>
