<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CuetUpdate;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin screens for the public CUET page: news, important dates, advisories and links. */
class CuetUpdateController extends Controller
{
    public function index(Request $request)
    {
        $cat = $request->query('category');

        return view('admin.cuet.index', [
            'items' => CuetUpdate::with('author')
                ->when(isset(CuetUpdate::CATEGORIES[$cat]), fn ($q) => $q->where('category', $cat))
                ->orderByDesc('is_pinned')->latest('id')->paginate(30)->withQueryString(),
            'category' => $cat,
            'counts' => CuetUpdate::selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category'),
        ]);
    }

    public function create(Request $request)
    {
        $cat = isset(CuetUpdate::CATEGORIES[$request->query('category')]) ? $request->query('category') : CuetUpdate::NEWS;

        return view('admin.cuet.form', ['item' => new CuetUpdate(['category' => $cat, 'source' => 'nta', 'is_published' => true])]);
    }

    public function store(Request $request)
    {
        $item = new CuetUpdate($this->validated($request) + ['created_by' => $request->user('admin')->id]);
        $item->published_at = $item->is_published ? now() : null;
        $item->save();
        AuditLog::record('cuet.create', $item);

        return redirect()->route('admin.cuet.index')->with('status', 'CUET update saved.');
    }

    public function edit(CuetUpdate $cuet)
    {
        return view('admin.cuet.form', ['item' => $cuet]);
    }

    public function update(Request $request, CuetUpdate $cuet)
    {
        $cuet->fill($this->validated($request));
        if ($cuet->is_published && ! $cuet->published_at) {
            $cuet->published_at = now();
        }
        $cuet->save();
        AuditLog::record('cuet.update', $cuet);

        return redirect()->route('admin.cuet.index')->with('status', 'CUET update saved.');
    }

    public function destroy(CuetUpdate $cuet)
    {
        AuditLog::record('cuet.delete', $cuet, ['title' => $cuet->title]);
        $cuet->delete();

        return redirect()->route('admin.cuet.index')->with('status', 'CUET update deleted.');
    }

    private function validated(Request $request): array
    {
        $isDate = $request->input('category') === CuetUpdate::DATE;
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(CuetUpdate::CATEGORIES))],
            'source' => ['required', Rule::in(array_keys(CuetUpdate::SOURCES))],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:5000'],
            'event_date' => [Rule::requiredIf($isDate && ! $request->filled('event_date_label')), 'nullable', 'date'],
            'event_date_label' => ['nullable', 'string', 'max:60'],
            'link_url' => [Rule::requiredIf($request->input('category') === CuetUpdate::LINK), 'nullable', 'url:https', 'max:500'],
            'link_label' => ['nullable', 'string', 'max:60'],
        ], [
            'event_date.required' => 'Give the date, or a wording such as "Second week of May".',
            'link_url.url' => 'The link must start with https://',
        ]);

        return $data + ['is_published' => $request->boolean('is_published'), 'is_pinned' => $request->boolean('is_pinned')];
    }
}
