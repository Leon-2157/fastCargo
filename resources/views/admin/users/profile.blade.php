@extends('layouts.dashboard')

@section('title', 'Account Security — FastCargo')

@section('content')
<div class="space-y-5">
  <x-layout.page-header title="Account Security" />
  <x-ui.active-sessions role="admin" />
</div>
@endsection
