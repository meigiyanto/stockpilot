@extends('layouts.app')

@section('title', 'Create account')

@section('content')
    <div class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-5 py-12">
        <a href="/" class="text-2xl font-bold text-slate-900">StockPilot</a>
        <div class="mt-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h1 class="text-xl font-semibold text-slate-900">Create your account</h1>
            @if ($errors->any())
                <div class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('register') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label for="name" class="mb-1 block text-sm font-medium">Full name</label>
                    <input
                        id="name"
                        name="name"
                        type="text"
                        value="{{ old('name') }}"
                        required
                        autocomplete="name"
                        class="w-full rounded-lg border-slate-300 text-sm"
                    />
                </div>
                <div>
                    <label for="email" class="mb-1 block text-sm font-medium">Email</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        value="{{ old('email') }}"
                        required
                        autocomplete="email"
                        class="w-full rounded-lg border-slate-300 text-sm"
                    />
                </div>
                <div>
                    <label for="password" class="mb-1 block text-sm font-medium">Password</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        required
                        autocomplete="new-password"
                        class="w-full rounded-lg border-slate-300 text-sm"
                    />
                </div>
                <p class="text-xs text-slate-500">
                    Use at least 12 characters with uppercase, lowercase, numbers, and symbols.
                </p>
                <div>
                    <label for="password_confirmation" class="mb-1 block text-sm font-medium">Confirm password</label>
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                        class="w-full rounded-lg border-slate-300 text-sm"
                    />
                </div>
                <button class="w-full rounded-lg bg-blue-600 px-4 py-3 text-sm font-semibold text-white hover:bg-blue-700">
                    Create account
                </button>
            </form>
            <p class="mt-5 text-center text-sm text-slate-600">
                Already registered? <a href="{{ route('login') }}" class="font-medium text-blue-600">Sign in</a>
            </p>
        </div>
    </div>
@endsection
