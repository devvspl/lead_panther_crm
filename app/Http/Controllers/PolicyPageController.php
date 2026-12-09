<?php

namespace App\Http\Controllers;

use App\Models\PolicyPage;
use Illuminate\View\View;

class PolicyPageController extends Controller
{
    public function show(string $slug): View
    {
        abort_unless(in_array($slug, PolicyPage::ALLOWED_SLUGS, true), 404);

        $page = PolicyPage::where('slug', $slug)->firstOrFail();

        if (! $page->isPubliclyVisible()) {
            abort(404);
        }

        $sections = $page->activeSections()->get();

        return view('pages.policy-page', [
            'page' => $page,
            'sections' => $sections,
            'isPreview' => false,
        ]);
    }

    public function preview(PolicyPage $policyPage): View
    {
        $sections = $policyPage->sections()->get();

        return view('pages.policy-page', [
            'page' => $policyPage,
            'sections' => $sections,
            'isPreview' => true,
        ]);
    }
}
