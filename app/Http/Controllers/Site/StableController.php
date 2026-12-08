<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\ContentReport;
use App\Models\SiteSetting;
use App\Models\Stable;
use App\Support\Seo;
use App\Support\ViewCounter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use MarcoGermani87\FilamentCaptcha\Rules\Captcha;

class StableController extends Controller
{
    public function index(): View
    {
        return view('site.stables.index', Seo::forSlug(
            'stables',
            __('stables.board_title').' — '.SiteSetting::siteName(),
        ));
    }

    public function show(string $slug): View
    {
        $stable = Stable::active()
            ->with(['country', 'region', 'city', 'services'])
            ->where('slug', $slug)
            ->firstOrFail();

        ViewCounter::record($stable);

        return view('site.stables.show', [
            'stable' => $stable,
            'seoTitle' => $stable->name.' — '.SiteSetting::siteName(),
            'seoDescription' => ($text = $stable->descriptionText()) ? Str::limit(Str::squish($text), 160) : null,
            'seoImage' => $stable->cover_photo_url,
        ]);
    }

    /** "Report or correct this information": for an admin to read, the stable itself is not changed. */
    public function report(Request $request, string $slug): RedirectResponse
    {
        $stable = Stable::active()->where('slug', $slug)->firstOrFail();
        $page = route('stables.show', $stable->slug).'#report';

        try {
            $data = $request->validate([
                'reason' => ['required', 'string', Rule::in(ContentReport::STABLE_REASONS)],
                'details' => ['required', 'string', 'max:1000'],
                'phone' => ['nullable', 'string', 'max:30'],
                'captcha' => ['bail', 'required', 'string', new Captcha],
            ], [], [
                'reason' => __('stables.report.reason'),
                'details' => __('stables.report.details'),
                'phone' => __('stables.report.phone'),
                'captcha' => __('farriers.captcha_label'),
            ]);
        } catch (ValidationException $exception) {
            // back to the form, not the top of the page
            throw $exception->redirectTo($page);
        }

        ContentReport::submit($request, 'stables', $stable->id, $data);

        return redirect()->to($page)->with('report_sent', __('stables.report.sent'));
    }
}
