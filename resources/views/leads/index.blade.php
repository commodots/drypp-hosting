@extends('layouts.app')
@section('title', 'Lead Generation')
@section('content')
    <div class="mx-auto max-w-7xl space-y-6">
        <section class="rounded-2xl bg-gradient-to-r from-slate-950 via-blue-950 to-indigo-900 p-6 text-white shadow md:p-8">
            <div class="flex flex-col gap-5 md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wide text-blue-200">Drypp prospecting</p>
                    <h1 class="mt-2 text-2xl font-bold md:text-3xl">Find the right prospects.</h1>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-300">
                        Build focused prospecting lists by geography, industry, company size, and role.
                    </p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('campaigns.index') }}"
                        class="rounded-lg bg-white px-4 py-3 text-sm font-semibold text-slate-900 hover:bg-blue-50">
                        Email Marketing
                    </a>
                    <a href="{{ route('my-services.index') }}"
                        class="rounded-lg border border-white/30 px-4 py-3 text-sm font-semibold text-white hover:bg-white/10">
                        My Services
                    </a>
                </div>
            </div>
        </section>

        <section class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="grid h-11 w-11 place-items-center rounded-xl bg-indigo-50 text-xl text-indigo-700" aria-hidden="true">◎</div>
                <h2 class="mt-4 text-base font-bold text-slate-900">Define your audience</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">
                    Choose target country, industry, company size, and job roles before starting a prospecting job.
                </p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="grid h-11 w-11 place-items-center rounded-xl bg-blue-50 text-xl text-blue-700" aria-hidden="true">✦</div>
                <h2 class="mt-4 text-base font-bold text-slate-900">Build a targeted list</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">
                    Organize business prospects using authorized data sources, with source and verification details.
                </p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="grid h-11 w-11 place-items-center rounded-xl bg-cyan-50 text-xl text-cyan-700" aria-hidden="true">⇩</div>
                <h2 class="mt-4 text-base font-bold text-slate-900">Export and follow up</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">
                    Download eligible results and use Drypp’s campaign tools for permission-appropriate outreach.
                </p>
            </article>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm md:p-6">
            <div class="mb-5">
                <h2 class="text-lg font-bold text-slate-900">Lead packages</h2>
                <p class="mt-1 text-sm leading-6 text-slate-600">
                    Provider pricing and automated delivery are not connected yet. This page will not submit a request or charge you.
                </p>
            </div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <article class="rounded-lg border border-slate-200 p-5">
                    <span class="inline-flex rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-blue-700">Starter</span>
                    <h3 class="mt-4 text-base font-bold text-slate-900">Targeted starter list</h3>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Smaller prospecting jobs for testing an audience.</p>
                    <span class="mt-4 inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Coming soon</span>
                </article>
                <article class="rounded-lg border border-slate-200 p-5">
                    <span class="inline-flex rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-indigo-700">Growth</span>
                    <h3 class="mt-4 text-base font-bold text-slate-900">Growth prospecting</h3>
                    <p class="mt-2 text-sm leading-6 text-slate-600">More filters, larger jobs, and structured exports.</p>
                    <span class="mt-4 inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Coming soon</span>
                </article>
                <article class="rounded-lg border border-slate-200 p-5">
                    <span class="inline-flex rounded-full bg-cyan-50 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-cyan-700">Business</span>
                    <h3 class="mt-4 text-base font-bold text-slate-900">Business prospecting</h3>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Advanced segmentation and larger research requests.</p>
                    <span class="mt-4 inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Coming soon</span>
                </article>
            </div>
        </section>
    </div>
@endsection
