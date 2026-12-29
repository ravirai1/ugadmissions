<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CuetUpdate;
use App\Models\Notice;
use App\Models\Subject;
use App\Support\Prospectus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PageController extends Controller
{
    public function home()
    {
        return view('pages.home', ['notices' => Notice::forUser(null)->limit(5)->get()]);
    }

    /** Public notices, plus the applicant's own when logged in. */
    public function notices(Request $request)
    {
        return view('pages.notices', ['notices' => Notice::forUser($request->user()?->hasVerifiedEmail() ? $request->user() : null)->paginate(20)]);
    }

    /** CUET-UG news, important dates and course-wise CUET subjects, kept up to date by admin. */
    public function cuet(Request $request)
    {
        $items = CuetUpdate::published()->get();
        $type = $request->query('type');
        $feedTypes = [CuetUpdate::NEWS, CuetUpdate::ADVISORY, CuetUpdate::RESULT];
        $feed = $items->whereIn('category', $feedTypes)
            ->when(in_array($type, $feedTypes, true), fn ($c) => $c->where('category', $type))
            ->sortByDesc(fn ($i) => [$i->is_pinned, $i->published_at?->timestamp ?? 0])->values();

        $names = Subject::pluck('name', 'code');
        $courses = Course::where('is_active', true)->orderBy('sort')->get(['id', 'code', 'name', 'eligibility'])
            ->map(fn ($c) => ['name' => $c->name, 'rules' => $this->cuetRules($c->eligibility ?? [], $names)]);

        return view('pages.cuet', [
            'headline' => $items->where('is_pinned', true)->sortByDesc('published_at')->first(),
            'feed' => $feed,
            'type' => in_array($type, $feedTypes, true) ? $type : null,
            'dates' => $items->where('category', CuetUpdate::DATE)->sortBy(fn ($i) => $i->event_date?->timestamp ?? PHP_INT_MAX)->values(),
            'links' => $items->where('category', CuetUpdate::LINK)->sortByDesc('is_pinned')->values(),
            'courses' => $courses,
        ]);
    }

    /** Course eligibility rules in plain words, for the public CUET page. */
    private function cuetRules(array $r, $names): array
    {
        $list = fn (?array $codes) => collect($codes ?? [])->map(fn ($c) => $names[$c] ?? $c)->join(', ', ' or ');
        $out = [];
        if ($n = (int) ($r['languages']['count'] ?? 0)) {
            $out[] = $n.' language paper'.($n > 1 ? 's' : '').(empty($r['languages']['allowed']) ? ' (any)' : ': '.$list($r['languages']['allowed']));
        }
        if (! empty($r['combinations'])) {
            $out[] = 'One combination: '.collect($r['combinations'])->pluck('label')->join('; ');
        } elseif ($n = (int) ($r['domains']['count'] ?? 0)) {
            $line = $n.' domain paper'.($n > 1 ? 's' : '');
            if (! empty($r['domains']['allowed'])) {
                $line .= ' from: '.$list($r['domains']['allowed']);
            }
            if (! empty($r['domains']['must_include'])) {
                $line .= ', including '.collect($r['domains']['must_include'])->map(fn ($c) => $names[$c] ?? $c)->join(' and ');
            }
            $out[] = $line.(! empty($r['general_test']) ? ' (the General Test may replace one)' : '');
        }
        if (! empty($r['class12_required'])) {
            $out[] = 'Class 12 must include '.collect($r['class12_required'])->map(fn ($c) => $names[$c] ?? $c)->join(' and ');
        }
        if (! empty($r['min_class12_percent'])) {
            $out[] = 'At least '.rtrim(rtrim(number_format((float) $r['min_class12_percent'], 2, '.', ''), '0'), '.').'% in Class 12';
        }

        return $out;
    }

    /** The prospectus as a page-turning book, with a download link. */
    public function prospectus()
    {
        abort_unless($p = Prospectus::current(), 404);

        return view('pages.prospectus', ['prospectus' => $p]);
    }

    /** The prospectus PDF itself (shown inline, or downloaded with ?download=1). */
    public function prospectusFile(Request $request)
    {
        $p = Prospectus::current();
        abort_unless($p && Storage::disk('documents')->exists($p['path']), 404);
        $name = 'SSC-UG-Prospectus-2027.pdf';
        $res = Storage::disk('documents')->response($p['path'], $name, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('download') ? 'attachment' : 'inline');

        return $res;
    }

    public function about()
    {
        return view('pages.about');
    }

    public function faq()
    {
        return view('pages.faq');
    }

    public function contact()
    {
        return view('pages.contact');
    }

    public function documents()
    {
        return view('pages.documents');
    }

    public function christianGuidelines()
    {
        return view('pages.christian-guidelines');
    }

    public function legal(string $page)
    {
        abort_unless(in_array($page, ['privacy-policy', 'terms-and-conditions', 'refund-policy', 'disclaimer'], true), 404);

        return view('pages.legal.'.$page);
    }
}
