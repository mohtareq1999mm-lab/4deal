@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0; font-size: 15px;">{{ __('mail.ad_approved.body', ['title' => $adTitle], $locale) }}</p>
@endsection
