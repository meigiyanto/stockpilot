@extends('layouts.app')

@section('title', 'Edit unit')

@section('content')
    <div class="mx-auto px-5 py-10">
        <a href="{{ route('workspaces.units.index', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
            >← Back to units</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Edit unit</h1>
        <form method="POST" action="{{ route('workspaces.units.update', [$tenant->slug, $unit->id]) }}" class="mt-6">
            @csrf
            @method('PUT')
            @include('workspaces.units.form', ['unit' => $unit])
        </form>
    </div>
@endsection
