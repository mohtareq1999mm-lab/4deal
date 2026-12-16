@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0 0 12px; font-size: 15px;">{{ __('mail.ad_rejected.body', ['title' => $adTitle], $locale) }}</p>
    <p style="margin: 0; font-size: 15px; font-weight: 500;">{{ $reason }}</p>
    @if ($packageName !== null)
        <p style="margin: 12px 0 0; font-size: 15px;">{{ __('mail.ad_rejected.paid_note', ['package' => $packageName, 'left' => $placesLeft], $locale) }}</p>
    @endif
@endsection

