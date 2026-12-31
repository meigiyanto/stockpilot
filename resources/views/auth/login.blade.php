@extends('layouts.app')

@section('title', 'Sign in')

@section('content')
    <div class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-5 py-12">
        <a href="/" class="text-2xl font-bold text-slate-900">StockPilot</a>
        <div class="mt-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h1 class="text-xl font-semibold text-slate-900">Sign in to your account</h1>
            @if (session('status'))
                <div class="mt-4 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label for="email" class="mb-1 block text-sm font-medium">Email</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        value="{{ old('email') }}"
                        required
                        autofocus
                        autocomplete="username"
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
                        autocomplete="current-password"
                        class="w-full rounded-lg border-slate-300 text-sm"
                    />
                </div>
                <div class="flex items-center justify-between gap-3">
                    <label class="flex items-center gap-2 text-sm"
                        ><input type="checkbox" name="remember" value="1" class="rounded border-slate-300" /> Remember
                        me</label
                    ><a href="{{ route('password.request') }}" class="text-sm font-medium text-blue-600"
                        >Forgot password?</a>
                </div>
                <button class="w-full rounded-lg bg-blue-600 px-4 py-3 text-sm font-semibold text-white hover:bg-blue-700">
                    Sign in
                </button>
            </form>
            <p class="mt-5 text-center text-sm text-slate-600">
                Don't have an account?
                <a href="{{ route('register') }}" class="font-medium text-blue-600">Create one</a>
            </p>
        </div>
    </div>
@endsection
