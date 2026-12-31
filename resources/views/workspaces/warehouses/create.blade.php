@extends('layouts.app')

@section('title', 'Create warehouse')

@section('content')
    <div class="mx-auto max-w-2xl px-5 py-10">
        <a
            href="{{ route('workspaces.branches.warehouses.index', [$tenant->slug, $branch->id]) }}"
            class="text-sm font-medium text-blue-600"
        >← Back to warehouses</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Create warehouse</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $branch->name }}</p>
        <form
            method="POST"
            action="{{ route('workspaces.branches.warehouses.store', [$tenant->slug, $branch->id]) }}"
            class="mt-6"
        >
            @csrf
            @include('workspaces.warehouses.form', ['warehouse' => null])
        </form>
    </div>
@endsection
