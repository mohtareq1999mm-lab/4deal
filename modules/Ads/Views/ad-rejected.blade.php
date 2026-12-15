@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0 0 12px; font-size: 15px;">{{ __('mail.ad_rejected.body', ['title' => $adTitle], $locale) }}</p>
    <p style="margin: 0; font-size: 15px; font-weight: 500;">{{ $reason }}</p>
    @if ($suspensionFinal)
        <p style="margin: 12px 0 0; font-size: 15px;">{{ __('mail.ad_rejected.suspension_final', [], $locale) }}</p>
    @endif
@endsection
