@extends('layouts.app')

@section('title', 'Choose Workspace')

@section('content')
    <div class="mx-auto max-w-4xl px-5 py-12">
        <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <p class="text-sm font-medium text-blue-600">StockPilot</p>
            <h1 class="mt-2 text-3xl font-bold text-slate-900">Choose a workspace</h1>
            <p class="mt-2 text-slate-600">Select a workspace to manage its inventory.</p>
            <a
                href="{{ route('workspaces.create') }}"
                class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white"
            >Create workspace</a>
        </header>

        @if ($tenants->isEmpty())
            <div class="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-600">
                You are not a member of any active workspace yet.
            </div>
        @else
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($tenants as $tenant)
                    <a
                        href="{{ route('workspaces.show', $tenant->slug) }}"
                        class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm transition hover:border-blue-300 hover:shadow"
                    >
                        <h2 class="font-semibold text-slate-900">{{ $tenant->name }}</h2>
                        <p class="mt-1 text-sm text-slate-500">{{ ucfirst($tenant->pivot->role) }}</p>
                        <span class="mt-5 inline-flex text-sm font-medium text-blue-600">Open workspace &rarr;</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
@endsection
