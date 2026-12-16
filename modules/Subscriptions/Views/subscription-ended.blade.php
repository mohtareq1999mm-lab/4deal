@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0; font-size: 15px;">{{ __('mail.subscription_ended.body', ['package' => $packageName], $locale) }}</p>
@endsection
