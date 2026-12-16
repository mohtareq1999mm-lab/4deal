@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0; font-size: 15px;">{{ __('mail.subscription_gift_received.body', ['package' => $packageName, 'starts' => $startDate, 'ends' => $endDate], $locale) }}</p>
@endsection
