@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0; font-size: 15px;">{{ __('mail.revision_approved.body.'.$type, ['title' => $adTitle], $locale) }}</p>
@endsection
