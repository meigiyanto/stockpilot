@extends('layouts.app')

@section('title', 'Audit logs')

@section('content')
    <div class="mx-auto max-w-7xl px-5 py-10">
        <header class="mb-8">
            <a href="{{ route('workspaces.show', $tenant->slug) }}" class="text-sm font-medium text-blue-600"
                >← Back to workspace</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-900">Audit logs</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $tenant->name }} · Recorded workspace changes</p>
        </header>
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <form method="GET" class="mb-5 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
                <label class="text-sm font-medium text-slate-700"
                    >Event<input
                        name="event"
                        value="{{ request('event') }}"
                        placeholder="e.g. workspaces.products.store"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                /></label>
                <label class="text-sm font-medium text-slate-700"
                    >User<select name="user_id" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <option value="">All users</option>
                        @foreach ($users as $user)
                            <option
                                value="{{ $user->id }}"
                                @selected((string) request('user_id') === (string) $user->id)
                            >
                                {{ $user->name }}
                            </option>
                        @endforeach</select
                ></label>
                <label class="text-sm font-medium text-slate-700"
                    >From<input
                        type="date"
                        name="date_from"
                        value="{{ request('date_from') }}"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                /></label>
                <label class="text-sm font-medium text-slate-700"
                    >To<input
                        type="date"
                        name="date_to"
                        value="{{ request('date_to') }}"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                /></label>
                <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white">Apply filters</button
                    ><a
                        href="{{ route('workspaces.audit-logs.index', $tenant->slug) }}"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
                        >Reset</a>
                </div>
            </form>
            <div class="responsive-list">
                @forelse ($logs as $log)
                    <article class="border-b border-slate-100 px-5 py-4 last:border-0">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="font-semibold text-slate-900">{{ $log->event }}</h2>
                                <p class="mt-1 text-sm text-slate-500">
                                    {{ $log->user?->name ?: 'Deleted user' }} · {{ $log->created_at->timezone(config('app.business_timezone'))->format('d M Y H:i:s') }}
                                </p>
                            </div>
                            <span class="rounded-full bg-slate-100 px-2 py-1 text-xs">HTTP {{ $log->properties['status_code'] ?? '—' }}</span>
                        </div>
                        @if ($log->subject_type)
                            <p class="mt-2 text-xs text-slate-500">
                                {{ class_basename($log->subject_type) }} #{{ $log->subject_id }}
                            </p>
                        @endif
                        <details class="mt-3">
                            <summary class="cursor-pointer text-xs font-medium text-blue-700">
                                Technical details
                            </summary>
                            <dl class="mt-2 grid gap-2 rounded-lg bg-slate-50 p-3 text-xs sm:grid-cols-2">
                                <div>
                                    <dt class="text-slate-500">IP address</dt>
                                    <dd class="mt-1 font-mono">{{ $log->ip_address ?: '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-slate-500">User agent</dt>
                                    <dd class="mt-1 break-all">{{ $log->user_agent ?: '—' }}</dd>
                                </div>
                                <div class="sm:col-span-2">
                                    <dt class="text-slate-500">Request metadata</dt>
                                    <dd class="mt-1 whitespace-pre-wrap break-all font-mono">
                                        {{ json_encode($log->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}
                                    </dd>
                                </div>
                            </dl>
                        </details>
                    </article>
                @empty
                    <p class="p-10 text-center text-sm text-slate-500">No audit events match these filters.</p>
                @endforelse
            </div>
            <div class="mt-4">@include('components.table-pagination', ['paginator' => $logs])</div>
        </section>
    </div>
@endsection
