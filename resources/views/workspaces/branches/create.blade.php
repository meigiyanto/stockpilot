@extends('layouts.app')

@section('title', 'Create branch')

@section('content')
    <div class="mx-auto px-5 py-10">
        <a href="{{ route('workspaces.branches.index', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
            >← Back to branches</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Create branch</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $tenant->name }}</p>
        <form method="POST" action="{{ route('workspaces.branches.store', $tenant->slug) }}" class="mt-6">
            @csrf
            @include('workspaces.branches.form', ['branch' => null])
        </form>
    </div>
@endsection
