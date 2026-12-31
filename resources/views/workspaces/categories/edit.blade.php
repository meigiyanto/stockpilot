@extends('layouts.app')

@section('title', 'Edit category')

@section('content')
    <div class="mx-auto px-5 py-10">
        <a href="{{ route('workspaces.categories.index', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
            >← Back to categories</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Edit category</h1>
        <form
            method="POST"
            action="{{ route('workspaces.categories.update', [$tenant->slug, $category->id]) }}"
            class="mt-6"
        >
            @csrf
            @method('PUT')
            @include('workspaces.categories.form', ['category' => $category])
        </form>
    </div>
@endsection
