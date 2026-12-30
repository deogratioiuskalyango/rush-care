<?php

namespace Botble\RushCare\Http\Controllers\Admin;

use Botble\Base\Http\Controllers\BaseController;
use Botble\RushCare\Database\Seeders\SearchSynonymSeeder;
use Botble\RushCare\Models\SearchSynonym;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Brand → generic names for website search. A pharmacist ticks each pair before the website uses it. */
class SynonymController extends BaseController
{
    public function index(): View
    {
        $this->pageTitle(__('Search names'));

        $synonyms = SearchSynonym::query()->orderByRaw('reviewed_at is not null')->orderBy('term')->get();

        return view('plugins/rush-care::admin.synonyms.index', compact('synonyms'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['term' => mb_strtolower(trim((string) $request->input('term')))]);
        $data = $request->validate([
            'term' => ['required', 'string', 'max:80', Rule::unique('rc_search_synonyms', 'term')],
            'generic' => ['required', 'string', 'max:120'],
            'reviewed' => ['nullable', 'boolean'],
        ]);

        SearchSynonym::query()->create([
            'term' => $data['term'], 'generic' => trim($data['generic']),
            'reviewed_by' => $request->boolean('reviewed') ? auth()->id() : null,
            'reviewed_at' => $request->boolean('reviewed') ? now() : null,
        ]);

        return back()->with('rc_ok', __('Search name added.'));
    }

    public function review(SearchSynonym $synonym): RedirectResponse
    {
        $synonym->forceFill(['reviewed_by' => auth()->id(), 'reviewed_at' => now()])->save();

        return back()->with('rc_ok', __(':term now finds :generic on the website.', ['term' => $synonym->term, 'generic' => $synonym->generic]));
    }

    public function destroy(SearchSynonym $synonym): RedirectResponse
    {
        $synonym->delete();

        return back()->with('rc_ok', __('Search name removed.'));
    }

    public function seed(): RedirectResponse
    {
        app(SearchSynonymSeeder::class)->run();

        return back()->with('rc_ok', __('Common brand names added. Each one needs a pharmacist\'s tick before the website uses it.'));
    }
}
