@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0 0 20px 0; font-size: 16px; color: #1f2937;">
        {{ __('mail.verification_code.body', ['minutes' => config('identity.codes.ttl_minutes')], $locale) }}
    </p>
    <div style="background-color: #f8fafc; border: 1px solid #e3e3e5; border-radius: 10px; padding: 16px 20px; margin: 20px 0;">
        <div style="text-align: {{ $locale === 'ar' ? 'left' : 'right' }}; margin-bottom: 10px;">
            <span style="display: inline-block; background-color: #ffffff; border: 1px solid #e3e3e5; border-radius: 6px; padding: 2px 8px; font-size: 12px; color: #142d4e; font-weight: 600;">
                &#128203; {{ $locale === 'ar' ? 'اضغط للتحديد والنسخ' : 'Click to select & copy' }}
            </span>
        </div>
        <div style="text-align: center;">
            <div dir="ltr" style="display: inline-block; background-color: #ffffff; border: 1px dashed #142d4e; border-radius: 8px; padding: 14px 28px; font-size: 32px; font-weight: 700; letter-spacing: 8px; color: #142d4e; user-select: all; -webkit-user-select: all;"><strong>{{ $code }}</strong></div>
        </div>
    </div>
@endsection
