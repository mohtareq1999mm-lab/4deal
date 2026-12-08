@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0 0 24px 0; font-size: 16px; color: #1f2937;">
        {{ __('admin::mail.invitation.body', ['minutes' => config('identity.codes.ttl_minutes')], $locale) }}
    </p>

    <div style="background-color: #f8fafc; border: 1px solid #e3e3e5; border-radius: 10px; padding: 16px 20px; margin-bottom: 16px;">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-bottom: 8px;">
            <tr>
                <td style="font-size: 13px; font-weight: 700; color: #142d4e;">
                    {{ __('admin::mail.invitation.invitation', [], $locale) }}
                </td>
                <td align="{{ $locale === 'ar' ? 'left' : 'right' }}" style="font-size: 12px; color: #6b7280;">
                    <span style="display: inline-block; background-color: #ffffff; border: 1px solid #e3e3e5; border-radius: 6px; padding: 2px 8px; color: #142d4e; font-weight: 600;">
                        &#128203; {{ $locale === 'ar' ? 'اضغط للتحديد والنسخ' : 'Click to select & copy' }}
                    </span>
                </td>
            </tr>
        </table>
        <div dir="ltr" style="background-color: #ffffff; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 12px 14px; font-family: 'Courier New', Courier, monospace; font-size: 12px; line-height: 1.6; color: #334155; word-break: break-all; user-select: all; -webkit-user-select: all;">{{ $invitation }}</div>
    </div>

    <div style="background-color: #f8fafc; border: 1px solid #e3e3e5; border-radius: 10px; padding: 16px 20px;">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-bottom: 10px;">
            <tr>
                <td style="font-size: 13px; font-weight: 700; color: #142d4e;">
                    {{ __('admin::mail.invitation.code', [], $locale) }}
                </td>
                <td align="{{ $locale === 'ar' ? 'left' : 'right' }}" style="font-size: 12px; color: #6b7280;">
                    <span style="display: inline-block; background-color: #ffffff; border: 1px solid #e3e3e5; border-radius: 6px; padding: 2px 8px; color: #142d4e; font-weight: 600;">
                        &#128203; {{ $locale === 'ar' ? 'اضغط للتحديد والنسخ' : 'Click to select & copy' }}
                    </span>
                </td>
            </tr>
        </table>
        <div style="text-align: center;">
            <div dir="ltr" style="display: inline-block; background-color: #ffffff; border: 1px dashed #142d4e; border-radius: 8px; padding: 12px 28px; font-size: 28px; font-weight: 700; letter-spacing: 8px; color: #142d4e; user-select: all; -webkit-user-select: all;"><strong>{{ $code }}</strong></div>
        </div>
    </div>
@endsection
