@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0; font-size: 15px;">{{ __('mail.subscription_ending.body', ['package' => $packageName, 'ends' => $endDate, 'days' => $days], $locale) }}</p>
@endsection
