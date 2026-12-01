<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Models\SiteSetting;
use App\Models\Trainer;
use App\Services\PublicPosts\TrainerCreator;
use App\Support\Seo;
use App\Support\ViewCounter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use MarcoGermani87\FilamentCaptcha\Rules\Captcha;

/** The trainers board, a trainer's page and the "add yourself" form (captcha like the farriers' one). */
class TrainerController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(Trainer::TYPES)],
            'region_id' => ['nullable', 'integer'],
            'city_id' => ['nullable', 'integer'],
        ]);

        $countries = Country::query()->public()->with('region.city')->orderBy('en_name')->get();

        return view('site.trainers.index', Seo::forSlug('trainers', __('trainers.board_title').' — '.SiteSetting::siteName()) + [
            'trainers' => Trainer::query()->visible()->with(['city', 'country'])->filteredBy($filters)->latest('id')->paginate(9)->withQueryString(),
            'countries' => $countries,
            'regions' => $countries->flatMap->region,
            'filters' => $filters,
            'filterCity' => isset($filters['city_id']) ? City::find($filters['city_id']) : null,
        ]);
    }

    public function show(int $id): View
    {
        $trainer = Trainer::visible()->with(['city', 'country'])->findOrFail($id);

        ViewCounter::record($trainer);

        return view('site.trainers.show', [
            'trainer' => $trainer,
            'seoTitle' => $trainer->name.' — '.SiteSetting::siteName(),
            'seoDescription' => $trainer->description ? Str::limit($trainer->description, 160) : null,
            'seoImage' => $trainer->cover_photo_url,
        ]);
    }

    public function create(): View
    {
        return view('site.trainers.create', [
            'seoTitle' => __('trainers.post_page_title').' — '.SiteSetting::siteName(),
            'locationTree' => $this->locationTree(),
        ]);
    }

    /** Country → region → city for the form's three selects (like the tools and transfer forms). */
    private function locationTree(): array
    {
        return Country::query()->public()->with('region.city')->orderBy('en_name')->get()
            ->map(fn (Country $country) => [
                'id' => $country->id,
                'name' => $country->name,
                'regions' => $country->region
                    ->map(fn (Region $region) => [
                        'id' => $region->id,
                        'name' => $region->name,
                        'cities' => $region->city->map(fn (City $city) => ['id' => $city->id, 'name' => $city->name])->values(),
                    ])
                    ->filter(fn (array $region) => $region['cities']->isNotEmpty())
                    ->values(),
            ])
            ->filter(fn (array $country) => $country['regions']->isNotEmpty())
            ->values()
            ->toArray();
    }

    public function store(Request $request, TrainerCreator $creator): RedirectResponse
    {
        // the racing profile link is set by an admin for website posts (the app has the search for it)
        $validated = $request->validate(collect($creator->rules())->except('racing_trainer_id')->all() + [
            'contact_number' => ['required', 'string', 'max:30'],
            'captcha' => ['required', new Captcha],
        ], [], $creator->attributes() + [
            'contact_number' => __('trainers.contact_number'),
            'captcha' => __('farriers.captcha_label'),
        ]);

        $creator->create($validated, ['cover_photo' => $request->file('cover_photo')], $validated['contact_number']);

        return redirect()->route('trainers.index')->with('status', __('trainers.posted_success_title'));
    }
}
