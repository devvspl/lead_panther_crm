<x-app-layout>
    <div class="space-y-5">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-xl font-bold text-ink tracking-tight">Website Policy Pages</h1>
                <p class="text-xs text-muted mt-0.5">Manage Terms &amp; Conditions, Privacy Policy, and Refund &amp; Cancellation Policy.</p>
            </div>
        </div>

        @if(session('success'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs text-red-700 space-y-1">
                <p class="font-semibold">Please fix the following errors:</p>
                <ul class="list-disc pl-4">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- Left Side: 3 Predefined Policy Pages -->
            <div class="lg:col-span-4 bg-surface rounded-xl border border-border shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-border bg-canvas/50">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-muted">Policy Pages (3)</h2>
                </div>
                <div class="divide-y divide-border">
                    @foreach($pages as $item)
                        @php $isSelected = $item->id === $selectedPage->id; @endphp
                        <a href="{{ route('admin.policy-pages.index', ['page' => $item->slug]) }}"
                            class="block p-4 transition {{ $isSelected ? 'bg-canvas border-l-4 border-l-ink' : 'hover:bg-canvas/60' }}">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-ink truncate">{{ $item->title }}</p>
                                    <p class="text-[11px] text-muted font-mono mt-0.5">/{{ $item->slug }}</p>
                                </div>
                                <span class="text-[11px] font-semibold text-primary shrink-0">Edit</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5 mt-2.5">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $item->publication_status === 'published' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ ucfirst($item->publication_status) }}
                                </span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $item->status === 'active' ? 'bg-blue-100 text-blue-800' : 'bg-slate-100 text-slate-600' }}">
                                    {{ ucfirst($item->status) }}
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>

            <!-- Right Side: Page Editor -->
            <div class="lg:col-span-8 bg-surface rounded-xl border border-border shadow-2xs p-5 sm:p-6">
                <form method="POST" action="{{ route('admin.policy-pages.update', $selectedPage) }}" id="policy-page-form" class="space-y-6">
                    @csrf
                    @method('PUT')

                    <!-- Basic Information -->
                    <div class="space-y-4">
                        <h3 class="text-sm font-bold text-ink border-b border-border pb-2">Basic Information</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-ink mb-1">Page Title</label>
                                <input type="text" name="title" value="{{ old('title', $selectedPage->title) }}" required
                                    class="w-full px-3 py-2 text-sm rounded-lg border border-border bg-surface text-ink focus:ring-2 focus:ring-ink focus:border-ink">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-ink mb-1">Page Slug (Protected)</label>
                                <input type="text" value="{{ $selectedPage->slug }}" readonly disabled
                                    class="w-full px-3 py-2 text-sm rounded-lg border border-border bg-canvas text-muted font-mono cursor-not-allowed">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Short Description (Optional)</label>
                            <textarea name="short_description" rows="2"
                                class="w-full px-3 py-2 text-sm rounded-lg border border-border bg-surface text-ink focus:ring-2 focus:ring-ink focus:border-ink">{{ old('short_description', $selectedPage->short_description) }}</textarea>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-ink mb-1">Page Status</label>
                                <select name="status" class="w-full px-3 py-2 text-sm rounded-lg border border-border bg-surface text-ink">
                                    <option value="active" @selected(old('status', $selectedPage->status) === 'active')>Active</option>
                                    <option value="inactive" @selected(old('status', $selectedPage->status) === 'inactive')>Inactive</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-ink mb-1">Publication Status</label>
                                <select name="publication_status" class="w-full px-3 py-2 text-sm rounded-lg border border-border bg-surface text-ink">
                                    <option value="published" @selected(old('publication_status', $selectedPage->publication_status) === 'published')>Published</option>
                                    <option value="draft" @selected(old('publication_status', $selectedPage->publication_status) === 'draft')>Draft</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Dynamic Content Sections -->
                    <div class="space-y-4">
                        <div class="flex items-center justify-between border-b border-border pb-2">
                            <h3 class="text-sm font-bold text-ink">Content Sections</h3>
                            <button type="button" id="add-section-btn"
                                class="px-3 py-1.5 rounded-lg bg-ink text-white text-xs font-semibold hover:bg-black transition cursor-pointer">
                                + Add Section
                            </button>
                        </div>

                        <div id="sections-container" class="space-y-4">
                            @foreach($selectedPage->sections as $idx => $section)
                                <div class="section-card rounded-xl border border-border bg-canvas/40 p-4 space-y-3" data-index="{{ $idx }}">
                                    <input type="hidden" name="sections[{{ $idx }}][id]" value="{{ $section->id }}">
                                    <input type="hidden" name="sections[{{ $idx }}][sort_order]" class="sort-order-input" value="{{ $idx + 1 }}">

                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-xs font-bold text-muted section-number">Section #{{ $idx + 1 }}</span>
                                        <div class="flex items-center gap-1.5">
                                            <button type="button" class="move-up-btn px-2 py-1 rounded border border-border bg-surface text-[11px] font-semibold hover:bg-canvas cursor-pointer">Up</button>
                                            <button type="button" class="move-down-btn px-2 py-1 rounded border border-border bg-surface text-[11px] font-semibold hover:bg-canvas cursor-pointer">Down</button>
                                            <select name="sections[{{ $idx }}][status]" class="px-2 py-1 rounded border border-border bg-surface text-[11px]">
                                                <option value="active" @selected($section->status === 'active')>Active</option>
                                                <option value="inactive" @selected($section->status === 'inactive')>Inactive</option>
                                            </select>
                                            <button type="button" class="delete-section-btn px-2 py-1 rounded border border-red-200 bg-red-50 text-red-700 text-[11px] font-semibold hover:bg-red-100 cursor-pointer">Delete</button>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-ink mb-1">Section Title</label>
                                        <input type="text" name="sections[{{ $idx }}][section_title]" value="{{ $section->section_title }}" required
                                            class="w-full px-3 py-2 text-sm rounded-lg border border-border bg-surface text-ink">
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-ink mb-1">Section Content</label>
                                        <textarea name="sections[{{ $idx }}][section_content]" rows="5"
                                            class="rich-editor w-full px-3 py-2 text-sm rounded-lg border border-border bg-surface text-ink">{{ $section->section_content }}</textarea>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="flex justify-end">
                            <button type="button" id="add-section-btn-bottom"
                                class="px-3 py-1.5 rounded-lg border border-border bg-surface hover:bg-canvas text-ink text-xs font-semibold transition cursor-pointer">
                                + Add Another Section
                            </button>
                        </div>
                    </div>

                    <!-- SEO Management -->
                    <div class="space-y-4">
                        <h3 class="text-sm font-bold text-ink border-b border-border pb-2">SEO Management</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-ink mb-1">SEO Title</label>
                                <input type="text" name="seo_title" value="{{ old('seo_title', $selectedPage->seo_title) }}"
                                    class="w-full px-3 py-2 text-sm rounded-lg border border-border bg-surface text-ink">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-ink mb-1">Canonical URL</label>
                                <input type="url" name="canonical_url" value="{{ old('canonical_url', $selectedPage->canonical_url) }}"
                                    class="w-full px-3 py-2 text-sm rounded-lg border border-border bg-surface text-ink">
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">SEO Description</label>
                            <textarea name="seo_description" rows="2"
                                class="w-full px-3 py-2 text-sm rounded-lg border border-border bg-surface text-ink">{{ old('seo_description', $selectedPage->seo_description) }}</textarea>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">SEO Keywords</label>
                            <input type="text" name="seo_keywords" value="{{ old('seo_keywords', $selectedPage->seo_keywords) }}"
                                class="w-full px-3 py-2 text-sm rounded-lg border border-border bg-surface text-ink">
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex flex-wrap items-center justify-end gap-3 pt-4 border-t border-border">
                        <button type="submit" name="action_type" value="save_draft"
                            class="px-4 py-2 rounded-lg border border-border bg-surface hover:bg-canvas text-ink text-xs font-semibold transition cursor-pointer">
                            Save Draft
                        </button>
                        <a href="{{ route('admin.policy-pages.preview', $selectedPage) }}" target="_blank"
                            class="px-4 py-2 rounded-lg border border-border bg-surface hover:bg-canvas text-ink text-xs font-semibold transition">
                            Preview Page
                        </a>
                        <button type="submit" name="action_type" value="publish"
                            class="px-4 py-2 rounded-lg bg-accent hover:bg-black text-white text-xs font-semibold transition cursor-pointer">
                            Publish Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <link href="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css" rel="stylesheet">
    <style>
        .ql-container { min-height: 180px; font-size: 0.875rem; background: #fff; border-bottom-left-radius: 0.5rem; border-bottom-right-radius: 0.5rem; }
        .ql-toolbar { background: #f8fafc; border-top-left-radius: 0.5rem; border-top-right-radius: 0.5rem; }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js" data-navigate-once></script>
    <script>
        function initPolicyPageEditor() {
            const form = document.getElementById('policy-page-form');
            const container = document.getElementById('sections-container');
            const addBtn = document.getElementById('add-section-btn');
            const addBtnBottom = document.getElementById('add-section-btn-bottom');
            if (!form || !container || form.dataset.policyInitialized === '1') return;
            form.dataset.policyInitialized = '1';
            const editors = new Map();

            function initEditor(textarea) {
                if (!window.Quill || editors.has(textarea)) return;
                const wrapper = document.createElement('div');
                const editorEl = document.createElement('div');
                editorEl.innerHTML = textarea.value || '';
                wrapper.appendChild(editorEl);
                textarea.parentNode.insertBefore(wrapper, textarea);
                textarea.classList.add('hidden');

                const quill = new window.Quill(editorEl, {
                    theme: 'snow',
                    modules: {
                        toolbar: [
                            [{ header: [2, 3, false] }],
                            ['bold', 'italic', 'underline'],
                            [{ list: 'ordered' }, { list: 'bullet' }],
                            ['link', 'blockquote', 'clean']
                        ]
                    }
                });

                editors.set(textarea, quill);
                quill.on('text-change', () => {
                    textarea.value = quill.root.innerHTML;
                });
            }

            form.addEventListener('submit', () => {
                editors.forEach((quill, textarea) => {
                    textarea.value = quill.root.innerHTML;
                });
            });

            function reindexSections() {
                const cards = container.querySelectorAll('.section-card');
                cards.forEach((card, i) => {
                    card.dataset.index = i;
                    card.querySelector('.section-number').textContent = `Section #${i + 1}`;
                    card.querySelector('.sort-order-input').value = i + 1;
                    card.querySelectorAll('[name^="sections["]').forEach(el => {
                        el.name = el.name.replace(/sections\[\d+\]/, `sections[${i}]`);
                    });
                });
            }

            container.querySelectorAll('textarea.rich-editor').forEach(initEditor);

            container.addEventListener('click', (e) => {
                const card = e.target.closest('.section-card');
                if (!card) return;

                if (e.target.classList.contains('delete-section-btn')) {
                    card.remove();
                    reindexSections();
                } else if (e.target.classList.contains('move-up-btn') && card.previousElementSibling) {
                    container.insertBefore(card, card.previousElementSibling);
                    reindexSections();
                } else if (e.target.classList.contains('move-down-btn') && card.nextElementSibling) {
                    container.insertBefore(card.nextElementSibling, card);
                    reindexSections();
                }
            });

            function addNewSection() {
                const idx = container.querySelectorAll('.section-card').length;
                const div = document.createElement('div');
                div.className = 'section-card rounded-xl border border-border bg-canvas/40 p-4 space-y-3';
                div.dataset.index = idx;
                div.innerHTML = `
                    <input type="hidden" name="sections[${idx}][sort_order]" class="sort-order-input" value="${idx + 1}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-bold text-muted section-number">Section #${idx + 1}</span>
                        <div class="flex items-center gap-1.5">
                            <button type="button" class="move-up-btn px-2 py-1 rounded border border-border bg-surface text-[11px] font-semibold hover:bg-canvas cursor-pointer">Up</button>
                            <button type="button" class="move-down-btn px-2 py-1 rounded border border-border bg-surface text-[11px] font-semibold hover:bg-canvas cursor-pointer">Down</button>
                            <select name="sections[${idx}][status]" class="px-2 py-1 rounded border border-border bg-surface text-[11px]">
                                <option value="active" selected>Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                            <button type="button" class="delete-section-btn px-2 py-1 rounded border border-red-200 bg-red-50 text-red-700 text-[11px] font-semibold hover:bg-red-100 cursor-pointer">Delete</button>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink mb-1">Section Title</label>
                        <input type="text" name="sections[${idx}][section_title]" required class="w-full px-3 py-2 text-sm rounded-lg border border-border bg-surface text-ink">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-ink mb-1">Section Content</label>
                        <textarea name="sections[${idx}][section_content]" rows="5" class="rich-editor w-full px-3 py-2 text-sm rounded-lg border border-border bg-surface text-ink"></textarea>
                    </div>
                `;
                container.appendChild(div);
                initEditor(div.querySelector('textarea.rich-editor'));
                div.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }

            addBtn.addEventListener('click', addNewSection);
            if (addBtnBottom) addBtnBottom.addEventListener('click', addNewSection);
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initPolicyPageEditor);
        } else {
            initPolicyPageEditor();
        }
        document.addEventListener('livewire:navigated', initPolicyPageEditor);
    </script>
</x-app-layout>
