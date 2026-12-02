<x-email.layout preheader="Set your password to start using Planet Nine (link valid 7 days)" reason="You get this because someone at Planet Nine made you an account.">
  <h1 style="margin:0 0 8px;font-size:22px;line-height:1.3;font-weight:700;color:#111113;">Welcome, {{ $name }}</h1>
  <p style="margin:0;color:#52525b;">
    {{ $invitedBy ? $invitedBy.' made' : 'We made' }} you an account on Planet Nine. Choose your role and set a password to get started.
  </p>
  <x-email.button :url="$link">Set my password</x-email.button>
  <p style="margin:18px 0 0;font-size:13px;color:#a1a1aa;">The link works for 7 days and only once. Didn't expect this? You can ignore this email.</p>
</x-email.layout>
