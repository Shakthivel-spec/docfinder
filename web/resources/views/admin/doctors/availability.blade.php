@extends('layouts.app')
@section('title', 'Availability · '.$doctor->name)

@section('content')
    <x-page-header :title="'Availability · '.$doctor->name" :subtitle="'Times in '.$timezone" />

    @php($canManage = true)
    @include('partials.availability', [
        'updateUrl' => route('admin.doctors.availability.update', $doctor),
        'timeOffStoreUrl' => route('admin.doctors.time-off.store', $doctor),
        'timeOffDestroyUrl' => fn ($id) => route('admin.doctors.time-off.destroy', [$doctor, $id]),
    ])
@endsection
