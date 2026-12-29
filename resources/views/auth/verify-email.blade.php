@extends('layouts.app')

@section('title', 'Verify email')

@section('content')
    <div class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-5 py-12">
        <a href="/" class="text-2xl font-bold text-slate-900">StockPilot</a>
        <div class="mt-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h1 class="text-xl font-semibold text-slate-900">Verify your email address</h1>
            <p class="mt-3 text-sm text-slate-600">
                Before continuing, open the verification link sent to your email address.
            </p>
            @if (session('status'))
                <div class="mt-4 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
                @csrf
                <button class="w-full rounded-lg bg-blue-600 px-4 py-3 text-sm font-semibold text-white">
                    Resend verification email
                </button>
            </form>
            <form method="POST" action="{{ route('logout') }}" class="mt-3">
                @csrf
                <button class="w-full rounded-lg border border-slate-300 px-4 py-3 text-sm">Sign out</button>
            </form>
        </div>
    </div>
@endsection
