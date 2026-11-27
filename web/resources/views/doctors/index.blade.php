@extends('layouts.site')
@section('title', 'Find Doctors')
@section('description', 'Search verified doctors by name or speciality and book a free appointment slot.')

@section('content')
<section class="bg-tint">
    <div class="mx-auto max-w-[1840px] px-5 py-10 sm:px-8">
        <h1 class="text-3xl font-bold tracking-tight text-navy sm:text-4xl">Find a doctor</h1>
        <p class="mt-2 text-ink-soft">Search by name or speciality, then pick a free slot on the doctor’s profile.</p>

        <form method="GET" action="{{ route('doctors.index') }}#results" class="mt-6 grid gap-3 rounded-2xl bg-white p-4 shadow-clay-sm md:grid-cols-[1.4fr_1fr_1fr_1fr_auto]">
            <div class="relative">
                <label for="q" class="sr-only">Doctor name</label>
                <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-ink-muted" />
                <input id="q" name="q" type="search" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Search by doctor name" class="input !pl-11">
            </div>
            <div>
                <label for="specialty_id" class="sr-only">Speciality</label>
                <select id="specialty_id" name="specialty_id" class="input">
                    <option value="">All specialities</option>
                    @foreach ($specialties as $s)<option value="{{ $s->id }}" @selected(($filters['specialty_id'] ?? null) == $s->id)>{{ $s->name }}</option>@endforeach
                </select>
            </div>
            @if ($hospitals->count() > 1)
                <div>
                    <label for="hospital_id" class="sr-only">Hospital</label>
                    <select id="hospital_id" name="hospital_id" class="input">
                        <option value="">All hospitals</option>
                        @foreach ($hospitals as $h)<option value="{{ $h->id }}" @selected(($filters['hospital_id'] ?? null) == $h->id)>{{ $h->name }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div>
                <label for="sort" class="sr-only">Sort by</label>
                <select id="sort" name="sort" class="input">
                    @foreach (['name' => 'Name', 'experience' => 'Most experienced', 'fee_asc' => 'Fee: low to high', 'fee_desc' => 'Fee: high to low'] as $v => $l)
                        <option value="{{ $v }}" @selected(($filters['sort'] ?? 'name') === $v)>{{ $l }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn-primary min-h-[44px] px-8" type="submit">Search</button>
        </form>
    </div>
</section>

<section id="results" class="mx-auto max-w-[1840px] scroll-mt-24 px-5 py-10 sm:px-8">
    @if ($doctors->count())
        <p class="mb-5 text-sm text-ink-soft tnum">{{ $doctors->total() }} {{ \Illuminate\Support\Str::plural('doctor', $doctors->total()) }} found</p>
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($doctors as $d)
                <x-doctor-card :doctor="$d" :currency="$currency" />
            @endforeach
        </div>
        <div class="mt-8">{{ $doctors->onEachSide(1)->links() }}</div>
    @else
        <x-empty-state icon="search" title="No doctors match your search" text="Try a different name or choose all specialities.">
            <a href="{{ route('doctors.index') }}" class="btn-outline">Clear filters</a>
        </x-empty-state>
    @endif
</section>
@endsection
