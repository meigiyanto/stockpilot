@extends('layouts.app')

@section('title', 'Categories')

@section('content')
    @php($isWorkspaceOwner = auth()->user()?->isTenantOwner($tenant) ?? false)
    <div class="mx-auto max-w-6xl px-5 py-10">
        <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
                    >← Back to workspace</a>
                <h1 class="mt-2 text-2xl font-bold text-slate-900">Categories</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $tenant->name }} · Organize products into categories.</p>
            </div>
            @if ($isWorkspaceOwner)
                <a
                    href="{{ route('workspaces.categories.create', $tenant->slug) }}"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white"
                >Add category</a>
            @endif
        </header>
        @if (session('status'))
            <div class="mb-5 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <div class="responsive-list overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            @forelse ($categories as $category)
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 px-6 py-5 last:border-0">
                    <span class="inline-flex h-8 min-w-8 shrink-0 items-center justify-center rounded-md bg-slate-100 px-2 text-xs font-semibold tabular-nums text-slate-600">{{ $loop->iteration + $categories->firstItem() - 1 }}</span>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-semibold text-slate-900">{{ $category->name }}</h2>
                            <span class="rounded-full px-2 py-1 text-xs {{ $category->status === 'active' ? 'bg-green-50 text-green-700' : 'bg-slate-100 text-slate-600' }}">{{ ucfirst($category->status) }}</span>
                        </div>
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $category->products_count }} products · {{ $category->description ?: 'No description' }}
                        </p>
                    </div>
                    <div class="flex gap-2">
                        @if ($isWorkspaceOwner)
                            <a
                                href="{{ route('workspaces.categories.edit', [$tenant->slug, $category->id]) }}"
                                class="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >Edit</a>
                        @endif
                        @if ($isWorkspaceOwner)
                            <form
                                method="POST"
                                action="{{ route('workspaces.categories.destroy', [$tenant->slug, $category->id]) }}"
                                onsubmit="return confirm('Delete this category?');"
                            >
                                @csrf
                                @method('DELETE')
                                <button class="rounded-lg border border-red-200 px-3 py-2 text-sm text-red-600">
                                    Delete
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <p class="p-8 text-center text-sm text-slate-500">No categories yet.</p>
            @endforelse
        </div>
        <div class="mt-4">@include('components.table-pagination', ['paginator' => $categories])</div>
    </div>
@endsection
