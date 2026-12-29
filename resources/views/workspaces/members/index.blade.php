@extends('layouts.app')

@section('title', 'Workspace members')

@section('content')
    <div class="mx-auto max-w-5xl px-5 py-10">
        <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
                    >← Back to workspace</a>
                <h1 class="mt-2 text-2xl font-bold text-slate-900">Workspace members</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $tenant->name }}</p>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium">Sign out</button>
            </form>
        </header>

        @if (session('status'))
            <div class="mb-5 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif

        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-slate-900">Add an existing StockPilot user</h2>
            <form
                method="POST"
                action="{{ route('workspaces.members.store', $tenant->slug) }}"
                class="mt-4 flex flex-wrap gap-3"
            >
                @csrf
                <input
                    type="email"
                    name="email"
                    value="{{ old('email') }}"
                    placeholder="user@example.com"
                    required
                    class="min-w-0 flex-1 rounded-lg border-slate-300 text-sm"
                />
                <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Add member</button>
            </form>
        </section>

        <section class="responsive-list mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-6 py-4">
                <h2 class="font-semibold text-slate-900">Members ({{ $members->count() }})</h2>
            </div>
            <div class="divide-y divide-slate-100">
                @foreach ($members as $member)
                    <div class="flex flex-wrap items-center justify-between gap-4 px-6 py-4">
                        <span class="inline-flex h-8 min-w-8 shrink-0 items-center justify-center rounded-md bg-slate-100 px-2 text-xs font-semibold tabular-nums text-slate-600">{{ $loop->iteration + $members->firstItem() - 1 }}</span>
                        <div class="min-w-0">
                            <p class="font-medium text-slate-900">{{ $member->name }}</p>
                            <p class="text-sm text-slate-500">{{ $member->email }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <form
                                method="POST"
                                action="{{ route('workspaces.members.update', [$tenant->slug, $member->id]) }}"
                                class="flex items-center gap-2"
                            >
                                @csrf
                                @method('PATCH')
                                <select name="role" class="rounded-lg border-slate-300 text-sm">
                                    <option value="member" @selected($member->pivot->role === 'member')>Member</option>
                                    <option value="owner" @selected($member->pivot->role === 'owner')>Owner</option>
                                </select>
                                <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Save</button>
                            </form>
                            <form
                                method="POST"
                                action="{{ route('workspaces.members.destroy', [$tenant->slug, $member->id]) }}"
                                onsubmit="return confirm('Remove this member from the workspace?');"
                            >
                                @csrf
                                @method('DELETE')
                                <button class="rounded-lg border border-red-200 px-3 py-2 text-sm text-red-600">
                                    Remove
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-4">@include('components.table-pagination', ['paginator' => $members])</div>
        </section>
    </div>
@endsection
