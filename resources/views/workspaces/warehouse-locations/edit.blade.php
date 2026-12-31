@extends('layouts.app')

@section('title', 'Edit storage location')

@section('content')
    <div class="mx-auto max-w-2xl px-5 py-10">
        <a
            href="{{ route('workspaces.branches.warehouses.locations.index', [$tenant->slug, $branch->id, $warehouse->id]) }}"
            class="text-sm font-medium text-blue-600"
        >← Back to locations</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Edit storage location</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $warehouse->name }}</p>
        <form
            method="POST"
            action="{{ route('workspaces.branches.warehouses.locations.update', [$tenant->slug, $branch->id, $warehouse->id, $location->id]) }}"
            class="mt-6"
        >
            @csrf
            @method('PUT')
            @include('workspaces.warehouse-locations.form', ['location' => $location])
        </form>
    </div>
@endsection
