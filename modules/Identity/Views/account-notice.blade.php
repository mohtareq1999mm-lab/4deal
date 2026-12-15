@extends('emails.layout', ['locale' => $locale])

@section('content')
    <div style="background-color: #f8fafc; border-{{ $locale === 'ar' ? 'right' : 'left' }}: 4px solid #142d4e; border-radius: 6px; padding: 16px 20px;">
        <p style="margin: 0; font-size: 15px; color: #1f2937;">
            {{ __('mail.account_notice.'.$notice.'.body', [], $locale) }}
        </p>
    </div>
@endsection
