@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0; font-size: 15px;">{{ __('mail.ad_moved.body', ['title' => $adTitle, 'category' => $categoryName], $locale) }}</p>
@endsection