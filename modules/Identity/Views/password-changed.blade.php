@extends('emails.layout', ['locale' => $locale])

@section('content')
    <div style="background-color: #f0f9ff; border-{{ $locale === 'ar' ? 'right' : 'left' }}: 4px solid #142d4e; border-radius: 6px; padding: 16px 20px;">
        <p style="margin: 0; font-size: 15px; color: #142d4e; font-weight: 500;">
            {{ __('mail.password_changed.body', [], $locale) }}
        </p>
    </div>
@endsection
