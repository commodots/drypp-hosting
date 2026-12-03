@extends('public.layout')
@section('title', 'Choose Domain & Hosting — Drypp')
@section('body')
    <header class="site-header">
        <div class="wrap nav">
            <a class="brand" href="{{ route('home') }}"><span class="drop">◒</span>drypp<span
                    style="color:var(--blue)">.</span></a>
            <div class="actions">
                <a class="btn btn-light" href="{{ route('cart.index') }}">Cart</a>
                @auth
                    <a class="btn btn-light" href="{{ route('my-services.index') }}">My Services</a>
                @else
                    <a class="btn btn-light" href="{{ route('login') }}">Log in</a>
                    <a class="btn btn-primary" href="{{ route('register') }}">Create account ↗</a>
                @endauth
            </div>
        </div>
    </header>

    <main class="wrap domain-page">
        <div class="domain-page-heading">
            <div class="domain-page-intro">
                <span class="eyebrow">Domains · Hosting · Simple</span>
                <h1>Find your place online.</h1>
                <p>Search verified domain options and add the right name to your Drypp cart.</p>
            </div>
            <ol class="domain-checkout-steps" aria-label="Checkout progress">
                <li class="is-current"><span>01</span><div><strong>Search</strong><small>Find a domain</small></div></li>
                <li><span>02</span><div><strong>Build your cart</strong><small>Choose services</small></div></li>
                <li><span>03</span><div><strong>Checkout</strong><small>Review your order</small></div></li>
            </ol>
        </div>

        <section class="domain-search-panel" aria-label="Search domains">
            <form action="{{ route('domains.search') }}" method="get" class="domain-results-search">
                <label class="sr-only" for="domain-search">Domain name</label>
                <div class="domain-search-field">
                    <span aria-hidden="true">www.</span>
                    <input id="domain-search" name="domain" value="{{ $domain }}" placeholder="yourbusiness.com"
                        autocomplete="off" required>
                </div>
                <button class="btn btn-primary" type="submit" data-loading-text="Checking...">Check availability <span aria-hidden="true">↗</span></button>
            </form>
            <p class="domain-search-caption">Clear first-year pricing · Availability confirmed with our registrar</p>
        </section>

        @if ($errors->any())
            <div class="notice" role="alert">{{ $errors->first() }}</div>
        @endif

        <section class="domain-results-panel">
            <div class="domain-results-heading">
                <div>
                    <span class="domain-results-kicker">Search results</span>
                    <h2>{{ $domain !== '' ? 'Options for “'.$domain.'”' : 'Your domain options' }}</h2>
                    <p>Prices include configured Drypp markup. Availability and pricing are checked again before an order is created.</p>
                </div>
                @if (count($results) > 0)
                    <span class="domain-result-count">{{ count($results) }} verified {{ count($results) === 1 ? 'option' : 'options' }}</span>
                @endif
            </div>
            @forelse($results as $result)
                <article class="domain-result-row">
                    <div class="domain-result-info">
                        <strong class="domain-result-name">{{ $result['domain'] }}</strong>
                        <div class="domain-result-meta">
                            @if ($result['available'])
                                <span class="domain-status is-available">Available</span>
                            @else
                                <span class="domain-status is-taken">Taken</span>
                            @endif
                            @if ($result['premium'])
                                <span class="domain-result-note">Premium domain</span>
                            @endif
                            @if ($result['sandbox'])
                                <span class="domain-result-note">Porkbun sandbox · test registration only</span>
                            @endif
                        </div>
                        @if ($result['renewal_usd'] !== null)
                            <small class="domain-renewal">Estimated renewal: ${{ number_format($result['renewal_usd'], 2) }}/year</small>
                        @endif
                    </div>
                    <div class="domain-result-actions">
                        @if ($result['drypp_price_usd'] !== null && (float) $result['drypp_price_usd'] > 0)
                            <strong class="domain-result-price">${{ number_format((float) $result['drypp_price_usd'], 2) }}
                                <small>first year · USD</small></strong>
                        @else
                            <strong class="domain-result-price is-unavailable">Price unavailable</strong>
                        @endif
                        @if (
                            $result['available'] &&
                                $result['drypp_price_usd'] !== null &&
                                (float) $result['drypp_price_usd'] > 0)
                            <form method="POST" action="{{ route('cart.domains.store') }}" class="domain-add-form">
                                @csrf
                                <input type="hidden" name="domain" value="{{ $result['domain'] }}">
                                <button class="btn btn-primary" type="submit" data-loading-text="Adding...">{{ $result['sandbox'] ? 'Add test domain to cart' : 'Add to cart' }} <span aria-hidden="true">+</span></button>
                            </form>
                        @elseif($result['available'])
                            <button class="btn btn-light" type="button" disabled>Pricing unavailable</button>
                        @else
                            <button class="btn btn-light" type="button" disabled>Unavailable</button>
                        @endif
                    </div>
                </article>
            @empty
                <div class="domain-empty-state">
                    <span class="domain-empty-icon" aria-hidden="true">◎</span>
                    @if ($domain === '')
                        <h3>Start with a domain search</h3>
                        <p>Enter a name above to see verified availability and pricing.</p>
                    @else
                        <h3>No verified options found</h3>
                        <p>The registrar did not confirm availability. Try another name or check again later.</p>
                    @endif
                </div>
            @endforelse
        </section>
        <p class="domain-page-footnote">You can add several domains, then select a supported hosting package for each one in your cart. Hosting for an existing domain can also be added from the Marketplace.</p>
    </main>

    <style>
        .domain-page {
            max-width: 1160px;
            padding: 48px 20px 80px;
            color: #eaf0ff
        }

        .domain-page-heading {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 28px;
            margin-bottom: 28px
        }

        .domain-page-intro {
            min-width: 0
        }

        .domain-page-intro .eyebrow {
            background: #1c315d;
            color: #93aaff
        }

        .domain-page-intro h1 {
            margin: 18px 0 8px;
            color: #f5f7ff;
            font-size: clamp(34px, 4vw, 48px);
            line-height: 1.1
        }

        .domain-page-intro p,
        .domain-results-heading p {
            color: #aebbd5;
            line-height: 1.65;
            margin: 0
        }

        .domain-checkout-steps {
            display: grid;
            grid-template-columns: repeat(3, minmax(110px, 1fr));
            gap: 8px;
            min-width: min(440px, 48%);
            margin: 0;
            padding: 0;
            list-style: none
        }

        .domain-checkout-steps li {
            display: flex;
            align-items: center;
            gap: 9px;
            min-width: 0;
            padding: 11px 12px;
            border: 1px solid #293754;
            border-radius: 12px;
            background: #101d39
        }

        .domain-checkout-steps li > span {
            display: grid;
            place-items: center;
            width: 30px;
            height: 30px;
            flex: 0 0 30px;
            border-radius: 9px;
            background: #1b2d56;
            color: #aebbd5;
            font-size: 11px;
            font-weight: 800
        }

        .domain-checkout-steps li.is-current {
            border-color: #4169f5;
            background: linear-gradient(135deg, #162c58, #10203f)
        }

        .domain-checkout-steps li.is-current > span {
            background: linear-gradient(135deg, #4bd5e8, #4b70ff);
            color: #07132d
        }

        .domain-checkout-steps strong,
        .domain-checkout-steps small {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap
        }

        .domain-checkout-steps strong {
            color: #f0f5ff;
            font-size: 11px
        }

        .domain-checkout-steps small {
            margin-top: 3px;
            color: #9eafd0;
            font-size: 10px
        }

        .domain-search-panel,
        .domain-results-panel {
            overflow: hidden;
            border: 1px solid #344568;
            border-radius: 18px;
            background: linear-gradient(135deg, #13264a 0%, #0d1a35 75%);
            box-shadow: 0 18px 42px #0002
        }

        .domain-search-panel {
            padding: 20px 22px;
            margin-bottom: 24px
        }

        .domain-results-search {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 10px;
            margin: 0
        }

        .domain-search-field {
            display: flex;
            align-items: center;
            min-width: 0;
            min-height: 56px;
            padding: 0 14px;
            border: 1px solid #dce3f1;
            border-radius: 12px;
            background: #fff
        }

        .domain-search-field > span {
            color: #71809c;
            font-size: 14px
        }

        .domain-search-field:focus-within {
            border-color: #6b89ff;
            box-shadow: 0 0 0 3px rgba(75, 112, 255, .18)
        }

        .domain-search-field input {
            width: 100%;
            min-width: 0;
            border: 0;
            outline: 0;
            padding: 12px 8px;
            background: transparent;
            color: #14203b;
            font: 500 15px 'DM Sans', sans-serif
        }

        .domain-search-field input::placeholder {
            color: #8c98ad
        }

        .domain-results-search .btn {
            min-height: 56px;
            gap: 8px;
            padding: 0 22px;
            white-space: nowrap
        }

        .domain-search-caption {
            margin: 11px 0 0;
            color: #b9c7e0;
            font-size: 12px
        }

        .domain-results-panel {
            background: #0e1b36
        }

        .domain-results-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 22px 24px;
            border-bottom: 1px solid #293754
        }

        .domain-results-kicker {
            color: #8dacee;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .12em;
            text-transform: uppercase
        }

        .domain-results-heading h2 {
            margin: 7px 0 5px;
            color: #f4f7ff;
            font-size: 20px;
            letter-spacing: -.025em
        }

        .domain-results-heading p {
            max-width: 720px;
            font-size: 12px
        }

        .domain-result-count {
            flex: 0 0 auto;
            padding: 7px 10px;
            border: 1px solid #2d4268;
            border-radius: 99px;
            background: #142747;
            color: #c6d6f1;
            font-size: 11px;
            font-weight: 700
        }

        .domain-result-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: center;
            gap: 20px;
            padding: 20px 24px;
            border-bottom: 1px solid #293754
        }

        .domain-result-row:last-of-type {
            border-bottom: 0
        }

        .domain-result-info,
        .domain-result-actions {
            min-width: 0
        }

        .domain-result-name {
            color: #f2f6ff;
            font: 700 17px Manrope, sans-serif;
            letter-spacing: -.02em
        }

        .domain-result-meta {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            margin: 8px 0 5px
        }

        .domain-status {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 99px;
            font-size: 10px;
            font-weight: 800
        }

        .domain-status.is-available {
            background: #123b3a;
            color: #70e4bd
        }

        .domain-status.is-taken {
            background: #482b3a;
            color: #ff9aab
        }

        .domain-result-note,
        .domain-renewal {
            color: #aebbd5;
            font-size: 11px
        }

        .domain-result-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 18px
        }

        .domain-result-price {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            color: #f5f7ff;
            font: 800 20px Manrope, sans-serif;
            white-space: nowrap
        }

        .domain-result-price small {
            margin-top: 4px;
            color: #9eafd0;
            font: 500 10px 'DM Sans', sans-serif
        }

        .domain-result-price.is-unavailable {
            color: #aebbd5;
            font: 600 13px 'DM Sans', sans-serif
        }

        .domain-add-form {
            margin: 0
        }

        .domain-result-actions .btn {
            min-height: 40px;
            gap: 8px;
            padding: 0 15px;
            font-size: 12px;
            white-space: nowrap
        }

        .domain-result-actions .btn-light:disabled {
            opacity: .6;
            cursor: not-allowed
        }

        .domain-empty-state {
            padding: 42px 24px;
            text-align: center
        }

        .domain-empty-icon {
            display: grid;
            place-items: center;
            width: 46px;
            height: 46px;
            margin: 0 auto 13px;
            border-radius: 14px;
            background: #192e56;
            color: #70d7e8;
            font-size: 24px
        }

        .domain-empty-state h3 {
            margin: 0;
            color: #f4f7ff;
            font-size: 17px
        }

        .domain-empty-state p,
        .domain-page-footnote {
            color: #aebbd5;
            font-size: 12px;
            line-height: 1.7
        }

        .domain-empty-state p {
            margin: 7px 0 0
        }

        .domain-page-footnote {
            max-width: 820px;
            margin: 16px 0 0
        }

        .domain-page .notice {
            margin-bottom: 20px
        }

        html[data-theme="light"] .domain-page {
            color: #14203b
        }

        html[data-theme="light"] .domain-page-intro h1,
        html[data-theme="light"] .domain-results-heading h2,
        html[data-theme="light"] .domain-result-name,
        html[data-theme="light"] .domain-result-price,
        html[data-theme="light"] .domain-empty-state h3 {
            color: #17233f
        }

        html[data-theme="light"] .domain-page-intro p,
        html[data-theme="light"] .domain-results-heading p,
        html[data-theme="light"] .domain-search-caption,
        html[data-theme="light"] .domain-result-note,
        html[data-theme="light"] .domain-renewal,
        html[data-theme="light"] .domain-result-price small,
        html[data-theme="light"] .domain-empty-state p,
        html[data-theme="light"] .domain-page-footnote {
            color: #5f6d86
        }

        html[data-theme="light"] .domain-page-intro .eyebrow {
            background: #e7edff;
            color: #3155d8
        }

        html[data-theme="light"] .domain-checkout-steps li,
        html[data-theme="light"] .domain-search-panel,
        html[data-theme="light"] .domain-results-panel {
            border-color: #dce4f0;
            background: #fff;
            box-shadow: 0 8px 24px rgba(20, 35, 68, .055)
        }

        html[data-theme="light"] .domain-checkout-steps li.is-current {
            background: #f2f5ff
        }

        html[data-theme="light"] .domain-checkout-steps strong {
            color: #17233f
        }

        html[data-theme="light"] .domain-checkout-steps small,
        html[data-theme="light"] .domain-checkout-steps li > span {
            color: #5f6d86
        }

        html[data-theme="light"] .domain-results-heading,
        html[data-theme="light"] .domain-result-row {
            border-color: #e5eaf2
        }

        html[data-theme="light"] .domain-result-count {
            border-color: #dce4f0;
            background: #f2f5ff;
            color: #40506d
        }

        html[data-theme="light"] .domain-empty-icon {
            background: #e7eeff;
            color: #4169f5
        }

        @media(max-width:900px) {
            .domain-page-heading {
                align-items: flex-start;
                flex-direction: column;
                gap: 22px
            }

            .domain-checkout-steps {
                width: 100%;
                min-width: 0
            }
        }

        @media(max-width:760px) {
            .domain-page {
                padding: 32px 0 56px
            }

            .domain-page-heading {
                margin-bottom: 20px
            }

            .domain-results-search {
                grid-template-columns: 1fr
            }

            .domain-results-search .btn {
                width: 100%
            }

            .domain-result-row {
                grid-template-columns: 1fr;
                gap: 16px
            }

            .domain-result-actions {
                justify-content: space-between;
                gap: 12px
            }

            .domain-result-price {
                align-items: flex-start
            }
        }

        @media(max-width:520px) {
            .domain-page {
                padding-top: 26px
            }

            .domain-checkout-steps {
                grid-template-columns: 1fr;
                gap: 7px
            }

            .domain-checkout-steps li {
                padding: 9px 11px
            }

            .domain-search-panel {
                padding: 13px
            }

            .domain-results-heading {
                align-items: flex-start;
                flex-direction: column;
                padding: 18px
            }

            .domain-result-row {
                padding: 17px 18px
            }

            .domain-result-actions {
                align-items: flex-start;
                flex-direction: column
            }

            .domain-result-actions .btn {
                width: 100%;
                justify-content: center
            }
        }
    </style>
@endsection
