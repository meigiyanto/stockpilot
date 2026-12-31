@extends('layouts.app')

@section('title', 'Edit product')

@section('content')
    <div class="mx-auto px-5 py-10">
        <a href="{{ route('workspaces.products.index', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
            >← Back to products</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Edit product</h1>
        <form
            method="POST"
            action="{{ route('workspaces.products.update', [$tenant->slug, $product->id]) }}"
            class="mt-6"
        >
            @csrf
            @method('PUT')
            @include('workspaces.products.form', ['product' => $product])
        </form>
    </div>
@endsection
