<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>@yield('title', 'UG Admissions 2027') | St. Stephen's College</title>
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <meta name="description" content="St. Stephen's College, University of Delhi – Undergraduate Admissions 2027">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="{{ asset('favicon.ico') }}" rel="icon">
    <link href="{{ asset('images/apple-touch-icon.png') }}" rel="apple-touch-icon">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&family=Roboto:wght@700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('admin-assets/css/fonts.min.css') }}" rel="stylesheet">
    <link href="{{ asset('frontend/lib/animate/animate.min.css') }}" rel="stylesheet">
    <link href="{{ asset('frontend/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('frontend/css/style.css') }}" rel="stylesheet">
    <link href="{{ asset('frontend/css/ssc.css') }}" rel="stylesheet">
</head>
<body>
    <div id="spinner" class="show bg-white position-fixed translate-middle w-100 vh-100 top-50 start-50 d-flex align-items-center justify-content-center">
        <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;"></div>
    </div>

    <div class="container-fluid bg-primary text-white d-none d-lg-flex">
        <div class="container py-2">
            <div class="d-flex align-items-center">
                <small><i class="fa fa-graduation-cap me-2"></i>Undergraduate Admissions 2027</small>
                <div class="ms-auto d-flex align-items-center">
                    <small class="ms-4"><i class="fa fa-envelope me-2"></i>{{ config('admissions.contact.email') }}</small>
                    <small class="ms-4"><i class="fa fa-phone-alt me-2"></i>{{ config('admissions.contact.phone') }}</small>
                </div>
            </div>
        </div>
    </div>

    <div class="container-fluid bg-white sticky-top">
        <div class="container">
            <nav class="navbar navbar-expand-lg bg-white navbar-light p-lg-0">
                <a href="{{ route('home') }}" class="navbar-brand ssc-brand py-2">
                    <img src="{{ asset('images/logo.png') }}" alt="St. Stephen's College, University of Delhi">
                </a>
                <button type="button" class="navbar-toggler me-0" data-bs-toggle="collapse" data-bs-target="#navbarCollapse" aria-label="Menu">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="navbarCollapse">
                    <div class="navbar-nav ms-auto">
                        <a href="{{ route('home') }}" class="nav-item nav-link {{ request()->routeIs('home') ? 'active' : '' }}">Home</a>
                        <a href="{{ route('about') }}" class="nav-item nav-link {{ request()->routeIs('about') ? 'active' : '' }}">About</a>
                        <a href="{{ route('documents') }}" class="nav-item nav-link {{ request()->routeIs('documents') ? 'active' : '' }}">Documents</a>
                        <a href="{{ route('christian') }}" class="nav-item nav-link {{ request()->routeIs('christian') ? 'active' : '' }}">Christian Students</a>
                        <a href="{{ route('notices') }}" class="nav-item nav-link {{ request()->routeIs('notices') ? 'active' : '' }}">Notices</a>
                        <a href="{{ route('cuet') }}" class="nav-item nav-link {{ request()->routeIs('cuet') ? 'active' : '' }}">CUET</a>
                        @if (\App\Support\Prospectus::exists())
                            <a href="{{ route('prospectus') }}" class="nav-item nav-link {{ request()->routeIs('prospectus*') ? 'active' : '' }}">Prospectus</a>
                        @endif
                        <a href="{{ route('faq') }}" class="nav-item nav-link {{ request()->routeIs('faq') ? 'active' : '' }}">FAQ</a>
                        <a href="{{ route('contact') }}" class="nav-item nav-link {{ request()->routeIs('contact') ? 'active' : '' }}">Contact</a>
                    </div>
                    <div class="ms-lg-4 py-2">
                        @auth('web')
                            @php
                                $me = auth('web')->user();
                                $myApp = \App\Models\Application::where('user_id', $me->id)->first(); // fresh: the relation may be cached on the logged-in user
                                $myLetter = $myApp ? \App\Models\CallLetter::where('application_id', $myApp->id)->with('course')->orderByRaw('interview_date < ? asc', [today()->toDateString()])->orderBy('interview_date')->first() : null;
                                $myReplies = \App\Models\Ticket::where('channel', 'query')->where('unread_for_user', true)->where(fn ($w) => $w->where('user_id', $me->id)->orWhere('email', strtolower($me->email)))->count();
                            @endphp
                            <div class="d-flex align-items-center gap-2 ssc-user-icons">
                                @if ($myLetter)
                                    <a href="{{ route('applicant.call-letter', $myLetter) }}" class="btn btn-outline-primary btn-icon position-relative" title="Call letter: {{ $myLetter->course->name }}, {{ $myLetter->interview_date->format('d M Y') }}" aria-label="Call letter">
                                        <i class="fa fa-id-card"></i><span class="position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-light rounded-circle"><span class="visually-hidden">Call letter issued</span></span>
                                    </a>
                                @endif
                                <div class="dropdown">
                                    <button class="btn btn-primary btn-icon position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="My account" title="{{ $me->name }}">
                                        <i class="fa fa-user"></i>@if ($myReplies)<span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-success">{{ $myReplies }}</span>@endif
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                        <li><h6 class="dropdown-header">{{ $me->name }}<br><span class="small fw-normal">CUET {{ $me->cuet_no }}</span></h6></li>
                                        <li><a class="dropdown-item" href="{{ route('applicant.dashboard') }}"><i class="fa fa-home me-2"></i>Dashboard</a></li>
                                        @if ($myApp?->isSubmitted())
                                            <li><a class="dropdown-item" href="{{ route('application.step', 'preview') }}"><i class="fa fa-file-alt me-2"></i>My application</a></li>
                                            <li><a class="dropdown-item" href="{{ route('applicant.dashboard') }}#payments"><i class="fa fa-rupee-sign me-2"></i>Track payments</a></li>
                                        @else
                                            <li><a class="dropdown-item" href="{{ route('application.start') }}"><i class="fa fa-edit me-2"></i>{{ $myApp ? 'Continue application' : 'Apply now' }}</a></li>
                                        @endif
                                        @if ($myLetter)<li><a class="dropdown-item" href="{{ route('applicant.call-letter', $myLetter) }}"><i class="fa fa-id-card me-2"></i>Call letter</a></li>@endif
                                        <li><a class="dropdown-item" href="{{ route('help.mine') }}"><i class="fa fa-question-circle me-2"></i>My queries @if ($myReplies)<span class="badge bg-success">{{ $myReplies }} new</span>@endif</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><form method="POST" action="{{ route('logout') }}">@csrf<button class="dropdown-item" type="submit"><i class="fa fa-sign-out-alt me-2"></i>Log out</button></form></li>
                                    </ul>
                                </div>
                            </div>
                        @else
                            <a href="{{ route('login') }}" class="btn btn-outline-primary py-2 px-3 me-2">Login</a>
                            <a href="{{ route('register') }}" class="btn btn-primary py-2 px-3">Register</a>
                        @endauth
                    </div>
                </div>
            </nav>
        </div>
    </div>

    @php $tickerNotices = \App\Models\Notice::ticker(); @endphp
    @if ($tickerNotices->isNotEmpty())
        <div class="ssc-ticker" role="region" aria-label="Latest notices">
            <a href="{{ route('notices') }}" class="ssc-ticker-label"><i class="fa fa-bullhorn me-2"></i>Notices</a>
            <div class="ssc-ticker-track">
                <div class="ssc-ticker-move">
                    @foreach ([0, 1] as $copy)
                        <span class="ssc-ticker-set" @if ($copy) aria-hidden="true" @endif>
                            @foreach ($tickerNotices as $t)
                                <a href="{{ route('notices') }}#notice-{{ $t['id'] }}" @if ($copy) tabindex="-1" @endif>@if ($t['new'])<span class="ssc-new">New</span>@endif{{ $t['title'] }}</a>
                            @endforeach
                        </span>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    @hasSection('page_title')
        <div class="container-fluid page-header py-5 mb-5">
            <div class="container text-center py-4">
                <h1 class="display-6 text-white text-uppercase mb-2">@yield('page_title')</h1>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb justify-content-center mb-0">
                        <li class="breadcrumb-item"><a class="text-white" href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item text-white-50" aria-current="page">@yield('page_title')</li>
                    </ol>
                </nav>
            </div>
        </div>
    @endif

    <main>
        @include('partials.flash')
        @yield('content')
    </main>

    <div class="container-fluid bg-dark footer mt-5 py-5">
        <div class="container py-4">
            <div class="row g-5">
                <div class="col-lg-3 col-md-6">
                    <h5 class="text-uppercase text-light mb-4">Admissions Office</h5>
                    <p class="mb-2 text-white-50"><i class="fa fa-map-marker-alt text-white me-3"></i>{{ config('admissions.contact.address') }}</p>
                    <p class="mb-2 text-white-50"><i class="fa fa-phone-alt text-white me-3"></i>{{ config('admissions.contact.phone') }}</p>
                    <p class="mb-2 text-white-50"><i class="fa fa-envelope text-white me-3"></i>{{ config('admissions.contact.email') }}</p>
                </div>
                <div class="col-lg-3 col-md-6">
                    <h5 class="text-uppercase text-light mb-4">Quick Links</h5>
                    <a class="btn btn-link" href="{{ route('about') }}">About</a>
                    <a class="btn btn-link" href="{{ route('documents') }}">Documents Required</a>
                    <a class="btn btn-link" href="{{ route('christian') }}">Christian Students</a>
                    <a class="btn btn-link" href="{{ route('notices') }}">Notices</a>
                    <a class="btn btn-link" href="{{ route('faq') }}">FAQ</a>
                    <a class="btn btn-link" href="{{ route('help') }}">Help &amp; Queries</a>
                    <a class="btn btn-link" href="{{ route('contact') }}">Contact</a>
                </div>
                <div class="col-lg-3 col-md-6">
                    <h5 class="text-uppercase text-light mb-4">Legal</h5>
                    <a class="btn btn-link" href="{{ route('legal', 'privacy-policy') }}">Privacy Policy</a>
                    <a class="btn btn-link" href="{{ route('legal', 'terms-and-conditions') }}">Terms &amp; Conditions</a>
                    <a class="btn btn-link" href="{{ route('legal', 'refund-policy') }}">Refund &amp; Cancellation Policy</a>
                    <a class="btn btn-link" href="{{ route('legal', 'disclaimer') }}">Disclaimer</a>
                </div>
                <div class="col-lg-3 col-md-6">
                    <h5 class="text-uppercase text-light mb-4">Applicants</h5>
                    <a class="btn btn-link" href="{{ route('register') }}">Create Account</a>
                    <a class="btn btn-link" href="{{ route('login') }}">Login</a>
                    <a class="btn btn-link" href="{{ route('password.request') }}">Forgot Password</a>
                </div>
            </div>
        </div>
    </div>
    <div class="container-fluid text-body copyright py-3">
        <div class="container">
            <div class="row">
                <div class="col-md-6 text-center text-md-start mb-2 mb-md-0">
                    &copy; {{ date('Y') }} St. Stephen's College, University of Delhi. All rights reserved.
                </div>
                <div class="col-md-6 text-center text-md-end small">
                    Designed &amp; Developed by <strong>IT Department, St. Stephen's College</strong><br>
                    {{-- Required by the free Weldork template licence (CC BY 4.0). --}}
                    <span class="text-muted">Template by <a href="https://htmlcodex.com" rel="noopener">HTML Codex</a></span>
                </div>
            </div>
        </div>
    </div>

    <a href="{{ route('help') }}" class="btn btn-primary help-fab py-2 px-3"><i class="fa fa-comments me-2"></i>Help</a>
    <a href="#" class="btn btn-lg btn-primary btn-lg-square back-to-top" aria-label="Back to top"><i class="fa fa-arrow-up"></i></a>

    <script src="{{ asset('admin-assets/js/core/jquery-3.7.1.min.js') }}"></script>
    <script src="{{ asset('admin-assets/js/core/popper.min.js') }}"></script>
    <script src="{{ asset('admin-assets/js/core/bootstrap.min.js') }}"></script>
    <script src="{{ asset('frontend/lib/wow/wow.min.js') }}"></script>
    <script src="{{ asset('frontend/lib/easing/easing.min.js') }}"></script>
    <script src="{{ asset('frontend/lib/waypoints/waypoints.min.js') }}"></script>
    <script src="{{ asset('frontend/lib/counterup/counterup.min.js') }}"></script>
    <script src="{{ asset('frontend/lib/owlcarousel/owl.carousel.min.js') }}"></script>
    <script src="{{ asset('frontend/js/main.js') }}"></script>
    <script src="{{ asset('frontend/js/ssc.js') }}"></script>
    @stack('scripts')
</body>
</html>
