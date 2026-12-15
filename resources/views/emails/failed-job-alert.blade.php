@extends('emails.layout', ['locale' => 'en'])

@section('content')
    <p style="margin: 0;">Failed jobs since the last alert: {{ $failureCount }}. Latest: {{ $jobName }}: {{ $errorMessage }}</p>
@endsection
