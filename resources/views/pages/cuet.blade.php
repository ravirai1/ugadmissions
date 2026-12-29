@extends('layouts.frontend')
@section('title', 'CUET-UG 2027')
@section('page_title', 'CUET-UG 2027')
@section('content')
@php
    $ist = fn ($d) => $d?->timezone('Asia/Kolkata')->format('d M Y');
    $sources = \App\Models\CuetUpdate::SOURCES;
    $cats = \App\Models\CuetUpdate::CATEGORIES;
    $tabs = ['' => 'All updates', 'news' => 'News', 'advisory' => 'Advisories', 'result' => 'Results & scores'];
@endphp
<div class="container ssc-cuet">
    {{-- Headline: the latest pinned item --}}
    @if ($headline)
        <div class="ssc-cuet-headline p-4 mb-4">
            <span class="badge bg-light text-primary mb-2">{{ $sources[$headline->source] ?? '' }}</span>
            @if ($headline->isNew())<span class="ssc-new ms-1">New</span>@endif
            <h4 class="text-white mb-2">{{ $headline->title }}</h4>
            @if ($headline->body)<p class="text-white-50 mb-3">{{ \Illuminate\Support\Str::limit($headline->body, 260) }}</p>@endif
            @if ($headline->link_url)<a href="{{ $headline->link_url }}" class="btn btn-light btn-sm" target="_blank" rel="noopener nofollow">{{ $headline->link_label ?: 'Read more' }} <i class="fa fa-external-link-alt ms-1"></i></a>@endif
        </div>
    @endif

    {{-- Quick links --}}
    <div class="row g-3 mb-5">
        <div class="col-6 col-lg-3"><a class="ssc-cuet-tile" href="#dates"><i class="fa fa-calendar-alt"></i><span>Important dates</span></a></div>
        <div class="col-6 col-lg-3"><a class="ssc-cuet-tile" href="#updates"><i class="fa fa-newspaper"></i><span>Latest updates</span></a></div>
        <div class="col-6 col-lg-3"><a class="ssc-cuet-tile" href="#subjects"><i class="fa fa-book"></i><span>Course-wise CUET subjects</span></a></div>
        <div class="col-6 col-lg-3">
            @auth('web')
                <a class="ssc-cuet-tile" href="{{ route('applicant.dashboard') }}"><i class="fa fa-user-graduate"></i><span>My application</span></a>
            @else
                <a class="ssc-cuet-tile" href="{{ route('register') }}"><i class="fa fa-user-plus"></i><span>Apply to St. Stephen's</span></a>
            @endauth
        </div>
    </div>

    <div class="row g-5">
        {{-- Latest updates --}}
        <div class="col-lg-7" id="updates">
            <h4 class="mb-3">Latest updates</h4>
            <ul class="nav nav-pills mb-3 small">
                @foreach ($tabs as $k => $label)
                    <li class="nav-item"><a class="nav-link py-1 px-3 {{ ($type ?? '') === $k ? 'active' : '' }}" href="{{ route('cuet', $k ? ['type' => $k] : []) }}#updates">{{ $label }}</a></li>
                @endforeach
            </ul>
            @forelse ($feed as $u)
                <article class="ssc-cuet-item border-start border-4 ps-3 py-2 mb-4" id="cuet-{{ $u->id }}">
                    <div class="small text-muted mb-1">
                        @if ($u->is_pinned)<i class="fa fa-thumbtack text-primary me-1"></i>@endif
                        {{ $ist($u->published_at) }} · {{ $cats[$u->category] ?? '' }} · {{ $sources[$u->source] ?? '' }}
                        @if ($u->isNew())<span class="ssc-new ms-1">New</span>@endif
                    </div>
                    <h6 class="mb-1">{{ $u->title }}</h6>
                    @if ($u->body)<div class="small" style="white-space: pre-line">{{ $u->body }}</div>@endif
                    @if ($u->link_url)<a class="small" href="{{ $u->link_url }}" target="_blank" rel="noopener nofollow">@if (str_ends_with(strtolower(parse_url($u->link_url, PHP_URL_PATH) ?? ''), '.pdf'))<i class="fa fa-file-pdf text-danger me-1"></i>@endif{{ $u->link_label ?: 'Read the notice' }} <i class="fa fa-external-link-alt ms-1"></i></a>@endif
                </article>
            @empty
                <p class="text-muted">No updates yet. Announcements from NTA and the University of Delhi will appear here.</p>
            @endforelse
        </div>

        <div class="col-lg-5">
            {{-- Important dates --}}
            <div id="dates" class="mb-5">
                <h4 class="mb-3">Important dates</h4>
                @if ($dates->isEmpty())
                    <p class="text-muted">Dates will be posted once NTA announces the CUET-UG 2027 schedule.</p>
                @else
                    <ol class="ssc-cuet-timeline list-unstyled mb-0">
                        @foreach ($dates as $d)
                            @php $state = $d->dateState(); @endphp
                            <li class="ssc-cuet-step ssc-cuet-{{ $state ?? 'tba' }}">
                                <div class="small fw-bold">{{ $d->dateText() }}
                                    @if ($state === 'done')<span class="badge bg-secondary ms-1">Over</span>@elseif ($state === 'today')<span class="badge bg-danger ms-1">Today</span>@elseif ($state === 'upcoming')<span class="badge bg-success ms-1">Upcoming</span>@endif
                                </div>
                                <div>{{ $d->title }}</div>
                                @if ($d->body)<div class="small text-muted">{{ $d->body }}</div>@endif
                                @if ($d->link_url)<a class="small" href="{{ $d->link_url }}" target="_blank" rel="noopener nofollow">{{ $d->link_label ?: 'Details' }}</a>@endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>

            {{-- Useful links --}}
            <div class="mb-5">
                <h4 class="mb-3">Useful links</h4>
                <div class="list-group">
                    @foreach ($links as $l)
                        <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" href="{{ $l->link_url }}" target="_blank" rel="noopener nofollow">
                            <span>{{ $l->link_label ?: $l->title }}<br><span class="small text-muted">{{ $sources[$l->source] ?? '' }}</span></span><i class="fa fa-external-link-alt"></i>
                        </a>
                    @endforeach
                    <a class="list-group-item list-group-item-action" href="{{ route('documents') }}">Documents you will need</a>
                    @if (\App\Support\Prospectus::exists())<a class="list-group-item list-group-item-action" href="{{ route('prospectus') }}">St. Stephen's prospectus</a>@endif
                    <a class="list-group-item list-group-item-action" href="{{ route('faq') }}">Admissions FAQ</a>
                </div>
            </div>
        </div>
    </div>

    {{-- How CUET is used here --}}
    <div class="bg-light p-4 mb-5">
        <h4 class="mb-3">How St. Stephen's uses your CUET score</h4>
        <ol class="mb-0">
            <li>Take CUET-UG 2027 (NTA) in the subjects your course needs, listed below.</li>
            <li>Register on the University of Delhi CSAS (UG) 2027 portal and choose St. Stephen's College.</li>
            <li>Apply separately on this portal, enter your CUET roll number and scores, and pay the application fee.</li>
            <li>Shortlisted candidates are called for an interview. The merit list counts your CUET score for {{ config('admissions.merit.cuet_weight', 85) }} marks and the interview for {{ config('admissions.merit.interview_weight', 15) }}, out of 100.</li>
        </ol>
    </div>

    {{-- Course-wise subjects, from the eligibility rules in Master Data --}}
    <div id="subjects" class="mb-5">
        <h4 class="mb-1">Course-wise CUET subjects</h4>
        <p class="small text-muted">Check the final rules in the DU CSAS (UG) 2027 bulletin. The portal checks your papers against these rules when you choose courses.</p>
        <div class="table-responsive">
            <table class="table table-bordered align-middle small">
                <thead class="table-light"><tr><th style="width: 32%">Course</th><th>CUET papers and other conditions</th></tr></thead>
                <tbody>
                @forelse ($courses as $c)
                    <tr><td class="fw-bold">{{ $c['name'] }}</td><td>@if ($c['rules'])<ul class="mb-0 ps-3">@foreach ($c['rules'] as $r)<li>{{ $r }}</li>@endforeach</ul>@else<span class="text-muted">See the DU bulletin.</span>@endif</td></tr>
                @empty
                    <tr><td colspan="2" class="text-muted">Courses will be listed soon.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
