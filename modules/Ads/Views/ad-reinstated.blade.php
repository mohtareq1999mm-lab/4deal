@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0; font-size: 15px;">{{ __('mail.ad_reinstated.body', ['title' => $adTitle], $locale) }}</p>
@endsection
