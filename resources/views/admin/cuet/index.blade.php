@extends('layouts.admin')
@section('title', 'CUET Page')
@section('content')
@php $ist = fn ($d) => $d?->timezone('Asia/Kolkata')->format('d M Y, h:i A'); @endphp
<div class="card"><div class="card-body">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <p class="small text-muted mb-0">Everything here appears on the public <a href="{{ route('cuet') }}" target="_blank" rel="noopener">CUET page</a>. Add NTA and DU announcements as they come out. Items stay marked “New” for 7 days.</p>
        <a href="{{ route('admin.cuet.create', ['category' => $category]) }}" class="btn btn-primary btn-sm text-nowrap"><i class="fas fa-plus me-1"></i>Add item</a>
    </div>
    <ul class="nav nav-pills mb-3 small">
        <li class="nav-item"><a class="nav-link py-1 {{ $category ? '' : 'active' }}" href="{{ route('admin.cuet.index') }}">All ({{ $counts->sum() }})</a></li>
        @foreach (\App\Models\CuetUpdate::CATEGORIES as $k => $label)
            <li class="nav-item"><a class="nav-link py-1 {{ $category === $k ? 'active' : '' }}" href="{{ route('admin.cuet.index', ['category' => $k]) }}">{{ $label }} ({{ $counts[$k] ?? 0 }})</a></li>
        @endforeach
    </ul>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Item</th><th>Type</th><th>Source</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse ($items as $i)
                <tr>
                    <td>
                        @if ($i->is_pinned)<i class="fas fa-thumbtack text-warning me-1" title="Pinned"></i>@endif<strong>{{ $i->title }}</strong>
                        @if ($i->category === \App\Models\CuetUpdate::DATE)<br><span class="small"><i class="fas fa-calendar-alt me-1"></i>{{ $i->dateText() }}</span>@endif
                        @if ($i->link_url)<br><a class="small" href="{{ $i->link_url }}" target="_blank" rel="noopener nofollow">{{ \Illuminate\Support\Str::limit($i->link_url, 60) }}</a>@endif
                        <br><span class="small text-muted">{{ $i->author?->name }} · {{ $ist($i->created_at) }}</span>
                    </td>
                    <td class="small">{{ \App\Models\CuetUpdate::CATEGORIES[$i->category] ?? $i->category }}</td>
                    <td class="small">{{ \App\Models\CuetUpdate::SOURCES[$i->source] ?? $i->source }}</td>
                    <td>@if ($i->is_published)<span class="badge bg-success">Published</span>@if ($i->isNew())<br><span class="badge bg-danger">New</span>@endif @else<span class="badge bg-secondary">Draft</span>@endif</td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('admin.cuet.edit', $i) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                        <form method="POST" action="{{ route('admin.cuet.destroy', $i) }}" class="d-inline" data-confirm="Delete this item?">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm" type="submit">Delete</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">Nothing yet. Add the CUET-UG 2027 dates and the latest NTA news.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $items->links() }}
</div></div>
@endsection
