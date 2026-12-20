@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0 0 12px; font-size: 15px;">{{ __('mail.review_rejected.body', ['title' => $adTitle], $locale) }}</p>
    <p style="margin: 0; font-size: 15px; font-weight: 500;">{{ $reason }}</p>
@endsection
