@extends('layouts.app')
@section('title', 'My availability')

@section('content')
    <x-page-header title="My availability" :subtitle="'Times in '.$timezone" />

    @php($canManage = true)
    @include('partials.availability', [
        'updateUrl' => route('doctor.availability.update'),
        'timeOffStoreUrl' => route('doctor.availability.time-off.store'),
        'timeOffDestroyUrl' => fn ($id) => route('doctor.availability.time-off.destroy', $id),
    ])
@endsection
