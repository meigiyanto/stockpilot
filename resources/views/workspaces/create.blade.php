@extends('layouts.app')

@section('title', 'Create workspace')

@section('content')
    <div class="mx-auto max-w-xl px-5 py-12">
        <a href="{{ route('workspaces.index') }}" class="text-sm font-medium text-blue-600">← Back to workspaces</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Create your workspace</h1>
        <p class="mt-2 text-sm text-slate-500">Set up a workspace for your business. You will become its owner.</p>
        @if ($errors->any())
            <div class="mt-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif
        <form
            method="POST"
            action="{{ route('workspaces.store') }}"
            class="mt-6 space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm"
        >
            @csrf
            <label class="block text-sm font-medium text-slate-700"
                >Workspace name<input
                    id="workspace-name"
                    name="name"
                    value="{{ old('name') }}"
                    required
                    maxlength="160"
                    autofocus
                    class="mt-1 w-full rounded-lg border-slate-300 text-sm"
            /></label>
            <label class="block text-sm font-medium text-slate-700"
                >Workspace URL slug<input
                    id="workspace-slug"
                    name="slug"
                    value="{{ old('slug') }}"
                    required
                    maxlength="180"
                    pattern="[A-Za-z0-9_-]+"
                    class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                /><span class="mt-1 block text-xs text-slate-500"
                    >Lowercase letters, numbers, dashes, and underscores.</span
                ></label>
            <div class="flex justify-end gap-3">
                <a href="{{ route('workspaces.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm"
                    >Cancel</a
                ><button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">
                    Create workspace
                </button>
            </div>
        </form>
    </div>
    <script>
        (() => {
            const name = document.getElementById('workspace-name');
            const slug = document.getElementById('workspace-slug');
            let manuallyEdited = slug.value.length > 0;
            slug.addEventListener('input', () => {
                manuallyEdited = true;
            });
            name.addEventListener('input', () => {
                if (!manuallyEdited)
                    slug.value = name.value
                        .toLowerCase()
                        .trim()
                        .replace(/[^a-z0-9]+/g, '-')
                        .replace(/^-|-$/g, '');
            });
        })();
    </script>
@endsection
