<div dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}" style="font-family: sans-serif">
    <p>{{ __('mail.verification_code.body', ['minutes' => config('identity.codes.ttl_minutes')], $locale) }}</p>
    <p style="font-size: 28px; letter-spacing: 6px"><strong>{{ $code }}</strong></p>
</div>
