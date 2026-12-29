@extends('layouts.app')

@section('title', 'Branches')

@section('content')
    @php($isWorkspaceOwner = auth()->user()?->isTenantOwner($tenant) ?? false)
    <div class="mx-auto max-w-6xl px-5 py-10">
        <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div>
                <a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
                    >← Back to workspace</a>
                <h1 class="mt-2 text-2xl font-bold text-slate-900">Branches</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $tenant->name }} · Manage business locations and their warehouses.
                </p>
            </div>
            @if ($isWorkspaceOwner)
                <a
                    href="{{ route('workspaces.branches.create', $tenant->slug) }}"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white"
                >Add branch</a>
            @endif
        </header>

        @if (session('status'))
            <div class="mb-5 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="table-responsive" data-responsive-table>
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-5 py-4">#</th>
                            <th class="px-5 py-4">Category Name</th>
                            <th class="px-5 py-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($branches as $branch)
                            <tr>
                                <td class="px-5 py-4">{{ $loop->iteration + $branches->firstItem() - 1 }}</td>
                                <td class="px-5 py-4">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h2 class="font-semibold text-slate-900">{{ $branch->name }}</h2>
                                            <span class="rounded-full px-2 py-1 text-xs {{ $branch->status === 'active' ? 'bg-green-50 text-green-700' : 'bg-slate-100 text-slate-600' }}">{{ ucfirst($branch->status) }}</span>
                                        </div>
                                        <p class="mt-1 text-sm text-slate-500">
                                            {{ $branch->code }} · {{ $branch->city ?: 'No city set' }} · {{ $branch->warehouses_count }} warehouses
                                        </p>
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    <div class="flex flex-wrap gap-2">
                                        <a
                                            href="{{ route('workspaces.branches.warehouses.index', [$tenant->slug, $branch->id]) }}"
                                            class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium"
                                        >Warehouses</a>
                                        @if ($isWorkspaceOwner)
                                            <a
                                                href="{{ route('workspaces.branches.edit', [$tenant->slug, $branch->id]) }}"
                                                class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium"
                                            >Edit</a>
                                        @endif
                                        @if ($isWorkspaceOwner)
                                            <form
                                                method="POST"
                                                action="{{ route('workspaces.branches.destroy', [$tenant->slug, $branch->id]) }}"
                                                onsubmit="return confirm('Delete this branch?');"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button class="rounded-lg border border-red-200 px-3 py-2 text-sm text-red-600">
                                                    Delete
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-5 py-10 text-center text-slate-500">No categories yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">@include('components.table-pagination', ['paginator' => $branches])</div>
        </section>
    </div>
@endsection
