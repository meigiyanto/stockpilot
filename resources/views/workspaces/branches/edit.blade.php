@extends('layouts.app')

@section('title', 'Edit branch')

@section('content')
    <div class="mx-auto px-5 py-10">
        <a href="{{ route('workspaces.branches.index', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
            >← Back to branches</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Edit branch</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $branch->name }}</p>
        <form
            method="POST"
            action="{{ route('workspaces.branches.update', [$tenant->slug, $branch->id]) }}"
            class="mt-6"
        >
            @csrf
            @method('PUT')
            @include('workspaces.branches.form', ['branch' => $branch])
        </form>
    </div>
@endsection
