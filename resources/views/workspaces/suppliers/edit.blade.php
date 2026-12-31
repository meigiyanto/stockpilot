@extends('layouts.app')

@section('title', 'Edit supplier')

@section('content')
    <div class="mx-auto px-5 py-10">
        <a href="{{ route('workspaces.suppliers.index', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
            >← Back to suppliers</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Edit supplier</h1>
        <form
            method="POST"
            action="{{ route('workspaces.suppliers.update', [$tenant->slug, $supplier->id]) }}"
            class="mt-6"
        >
            @csrf
            @method('PUT')
            @include('workspaces.suppliers.form', ['supplier' => $supplier])
        </form>
    </div>
@endsection
