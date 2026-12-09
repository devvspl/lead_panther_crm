<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PolicyPage;
use App\Models\PolicyPageSection;
use Database\Seeders\PolicyPageSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminPolicyPageController extends Controller
{
    public function index(Request $request): View
    {
        if (PolicyPage::whereIn('slug', PolicyPage::ALLOWED_SLUGS)->count() < count(PolicyPage::ALLOWED_SLUGS)) {
            (new PolicyPageSeeder())->run();
        }

        $pages = PolicyPage::whereIn('slug', PolicyPage::ALLOWED_SLUGS)
            ->orderByRaw("CASE slug WHEN 'terms-and-conditions' THEN 1 WHEN 'privacy-policy' THEN 2 WHEN 'refund-and-cancellation-policy' THEN 3 ELSE 4 END")
            ->get();

        $selectedSlug = (string) $request->query('page', $pages->first()?->slug ?? 'terms-and-conditions');
        $selectedPage = $pages->firstWhere('slug', $selectedSlug) ?? $pages->firstOrFail();
        $selectedPage->load('sections');

        return view('admin.policy-pages.index', [
            'pages' => $pages,
            'selectedPage' => $selectedPage,
        ]);
    }

    public function update(Request $request, PolicyPage $policyPage): RedirectResponse
    {
        abort_unless(in_array($policyPage->slug, PolicyPage::ALLOWED_SLUGS, true), 404);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'short_description' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'publication_status' => ['nullable', Rule::in(['draft', 'published'])],
            'seo_title' => ['nullable', 'string', 'max:255'],
            'seo_description' => ['nullable', 'string', 'max:1000'],
            'seo_keywords' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'url', 'max:500'],
            'action_type' => ['nullable', Rule::in(['save_draft', 'publish'])],
            'sections' => ['nullable', 'array'],
            'sections.*.id' => ['nullable', 'integer'],
            'sections.*.section_title' => ['required_without:sections.*._delete', 'nullable', 'string', 'max:255'],
            'sections.*.section_content' => ['nullable', 'string'],
            'sections.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'sections.*.status' => ['nullable', Rule::in(['active', 'inactive'])],
            'sections.*._delete' => ['nullable', 'boolean'],
        ]);

        $actionType = $validated['action_type'] ?? null;
        $publicationStatus = match ($actionType) {
            'save_draft' => 'draft',
            'publish' => 'published',
            default => $validated['publication_status'] ?? $policyPage->publication_status,
        };

        DB::transaction(function () use ($policyPage, $validated, $publicationStatus) {
            $policyPage->update([
                'title' => $validated['title'],
                'short_description' => $validated['short_description'] ?? null,
                'status' => $validated['status'],
                'publication_status' => $publicationStatus,
                'seo_title' => $validated['seo_title'] ?? null,
                'seo_description' => $validated['seo_description'] ?? null,
                'seo_keywords' => $validated['seo_keywords'] ?? null,
                'canonical_url' => $validated['canonical_url'] ?? null,
                'published_at' => $publicationStatus === 'published'
                    ? ($policyPage->published_at ?? now())
                    : $policyPage->published_at,
            ]);

            $incomingSections = $validated['sections'] ?? [];
            $keptIds = [];

            foreach (array_values($incomingSections) as $index => $sec) {
                $secId = ! empty($sec['id']) ? (int) $sec['id'] : null;
                $shouldDelete = ! empty($sec['_delete']);

                if ($shouldDelete) {
                    if ($secId) {
                        PolicyPageSection::where('policy_page_id', $policyPage->id)
                            ->where('id', $secId)
                            ->delete();
                    }
                    continue;
                }

                $title = trim((string) ($sec['section_title'] ?? ''));
                $content = $this->sanitizeHtml((string) ($sec['section_content'] ?? ''));
                if ($title === '' && trim(strip_tags($content)) === '') {
                    continue;
                }

                $payload = [
                    'section_title' => $title !== '' ? $title : 'Untitled Section',
                    'section_content' => $content,
                    'sort_order' => isset($sec['sort_order']) ? (int) $sec['sort_order'] : ($index + 1),
                    'status' => in_array($sec['status'] ?? 'active', ['active', 'inactive'], true) ? $sec['status'] : 'active',
                ];

                if ($secId) {
                    $existing = PolicyPageSection::where('policy_page_id', $policyPage->id)
                        ->where('id', $secId)
                        ->first();
                    if ($existing) {
                        $existing->update($payload);
                        $keptIds[] = $existing->id;
                        continue;
                    }
                }

                $created = $policyPage->sections()->create($payload);
                $keptIds[] = $created->id;
            }

            // Remove any sections omitted from the submitted form
            $policyPage->sections()->whereNotIn('id', $keptIds)->delete();
        });

        $message = $publicationStatus === 'published'
            ? "{$policyPage->title} published successfully."
            : "{$policyPage->title} saved as draft.";

        return redirect()
            ->route('admin.policy-pages.index', ['page' => $policyPage->slug])
            ->with('success', $message);
    }

    protected function sanitizeHtml(string $html): string
    {
        $clean = preg_replace('/<(script|iframe|object|embed|style)\b[^>]*>.*?<\/\1>/is', '', $html) ?? '';
        $clean = preg_replace('/\son\w+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? '';
        $clean = preg_replace('/(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/i', '$1=$2#$2', $clean) ?? '';

        return trim($clean);
    }
}
