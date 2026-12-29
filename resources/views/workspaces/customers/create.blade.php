@extends('layouts.app')

@section('title', 'Create customer')

@section('content')
    <div class="mx-auto px-5 py-10">
        <a href="{{ route('workspaces.customers.index', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
            >← Back to customers</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Create customer</h1>
        <form method="POST" action="{{ route('workspaces.customers.store', $tenant->slug) }}" class="mt-6">
            @csrf
            @include('workspaces.customers.form', ['customer' => null])
        </form>
    </div>
@endsection
