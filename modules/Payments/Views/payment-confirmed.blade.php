@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0; font-size: 15px;">{{ __('mail.payment_confirmed.body', ['package' => $packageName, 'total' => $total, 'number' => $number], $locale) }}</p>
@endsection
