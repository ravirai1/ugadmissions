@extends('layouts.admin')
@section('title', $item->exists ? 'Edit CUET Item' : 'New CUET Item')
@section('content')
<div class="card" style="max-width: 820px"><div class="card-body">
    <form method="POST" action="{{ $item->exists ? route('admin.cuet.update', $item) : route('admin.cuet.store') }}">
        @csrf
        @if ($item->exists) @method('PUT') @endif
        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label class="form-label" for="category">Type</label>
                <select class="form-select @error('category') is-invalid @enderror" id="category" name="category">
                    @foreach (\App\Models\CuetUpdate::CATEGORIES as $k => $label)<option value="{{ $k }}" @selected(old('category', $item->category) === $k)>{{ $label }}</option>@endforeach
                </select>
                <div class="form-text">Important dates show on the timeline. Useful links show as buttons.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="source">Announced by</label>
                <select class="form-select @error('source') is-invalid @enderror" id="source" name="source">
                    @foreach (\App\Models\CuetUpdate::SOURCES as $k => $label)<option value="{{ $k }}" @selected(old('source', $item->source) === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="title">Title</label>
            <input class="form-control @error('title') is-invalid @enderror" id="title" name="title" value="{{ old('title', $item->title) }}" maxlength="200" required>
            @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label class="form-label" for="body">Details <span class="text-muted small">(optional)</span></label>
            <textarea class="form-control @error('body') is-invalid @enderror" id="body" name="body" rows="6" maxlength="5000">{{ old('body', $item->body) }}</textarea>
            <div class="form-text">Plain text. Leave a blank line between paragraphs.</div>
            @error('body')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label class="form-label" for="event_date">Date of the event</label>
                <input type="date" class="form-control @error('event_date') is-invalid @enderror" id="event_date" name="event_date" value="{{ old('event_date', $item->event_date?->format('Y-m-d')) }}">
                <div class="form-text">Needed for an important date. Also sorts the timeline.</div>
                @error('event_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="event_date_label">Date wording <span class="text-muted small">(optional)</span></label>
                <input class="form-control @error('event_date_label') is-invalid @enderror" id="event_date_label" name="event_date_label" value="{{ old('event_date_label', $item->event_date_label) }}" maxlength="60" placeholder="e.g. 11 May to 31 May 2027">
                <div class="form-text">Shown in place of the date, for ranges or “to be announced”.</div>
            </div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-md-8">
                <label class="form-label" for="link_url">Link <span class="text-muted small">(official page or PDF)</span></label>
                <input type="url" class="form-control @error('link_url') is-invalid @enderror" id="link_url" name="link_url" value="{{ old('link_url', $item->link_url) }}" maxlength="500" placeholder="https://cuet.nta.nic.in/...">
                @error('link_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-4">
                <label class="form-label" for="link_label">Link text</label>
                <input class="form-control" id="link_label" name="link_label" value="{{ old('link_label', $item->link_label) }}" maxlength="60" placeholder="Read the notice">
            </div>
        </div>
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" id="is_published" name="is_published" value="1" @checked(old('is_published', $item->is_published))>
            <label class="form-check-label" for="is_published">Published</label>
        </div>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="is_pinned" name="is_pinned" value="1" @checked(old('is_pinned', $item->is_pinned))>
            <label class="form-check-label" for="is_pinned">Pin to the top (shown as the headline on the CUET page)</label>
        </div>
        <button class="btn btn-primary" type="submit">Save</button>
        <a href="{{ route('admin.cuet.index') }}" class="btn btn-link">Cancel</a>
    </form>
</div></div>
@endsection
