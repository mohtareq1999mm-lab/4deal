@extends('emails.layout', ['locale' => $locale])

@section('content')
    <p style="margin: 0; font-size: 15px;">{{ __('mail.ad_move_summary.body', ['count' => $count, 'category' => $categoryName], $locale) }}</p>
@endsection