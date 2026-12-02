@extends('layouts.app')
@section('title', 'Profile settings')
@section('content')
    <div class="mx-auto max-w-7xl space-y-6">
        <section class="rounded-2xl bg-gradient-to-r from-slate-950 via-blue-950 to-indigo-900 p-6 text-white shadow md:p-8">
            <p class="text-sm font-semibold uppercase tracking-wide text-blue-200">Account</p>
            <h1 class="mt-2 text-2xl font-bold md:text-3xl">Profile settings</h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-300">
                Manage your profile information, password, and account access.
            </p>
        </section>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
                @include('profile.partials.update-profile-information-form')
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
                @include('profile.partials.update-password-form')
            </section>
        </div>

        <section class="rounded-xl border border-red-200 bg-white p-5 shadow-sm md:p-6">
            @include('profile.partials.delete-user-form')
        </section>
    </div>
@endsection
