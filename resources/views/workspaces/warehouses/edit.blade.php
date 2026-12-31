@extends('layouts.app')

@section('title', 'Edit warehouse')

@section('content')
    <div class="mx-auto max-w-2xl px-5 py-10">
        <a
            href="{{ route('workspaces.branches.warehouses.index', [$tenant->slug, $branch->id]) }}"
            class="text-sm font-medium text-blue-600"
        >← Back to warehouses</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Edit warehouse</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $branch->name }}</p>
        <form
            method="POST"
            action="{{ route('workspaces.branches.warehouses.update', [$tenant->slug, $branch->id, $warehouse->id]) }}"
            class="mt-6"
        >
            @csrf
            @method('PUT')
            @include('workspaces.warehouses.form', ['warehouse' => $warehouse])
        </form>
    </div>
@endsection
