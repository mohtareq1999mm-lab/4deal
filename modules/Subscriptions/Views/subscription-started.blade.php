@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0; font-size: 15px;">{{ __('mail.subscription_started.body', ['package' => $packageName, 'ends' => $endDate], $locale) }}</p>
@endsection
