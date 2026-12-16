@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0; font-size: 15px;">{{ __('mail.payment_rejected.body', ['package' => $packageName, 'reason' => $reason], $locale) }}</p>
@endsection