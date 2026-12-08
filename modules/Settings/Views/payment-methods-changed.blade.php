@extends('emails.layout', ['locale' => $locale])

@section('content')
    <div style="background-color: #fffbeb; border-{{ $locale === 'ar' ? 'right' : 'left' }}: 4px solid #ff8a27; border-radius: 6px; padding: 16px 20px;">
        <p style="margin: 0; font-size: 15px; color: #92400e; font-weight: 500;">
            {{ __('mail.payment_methods_changed.body', ['name' => $actorName], $locale) }}
        </p>
    </div>
@endsection
