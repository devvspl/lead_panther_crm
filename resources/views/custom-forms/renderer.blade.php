@php($d = array_replace(\App\Support\CustomFormSchema::DESIGN, $schema['design']))
<div class="lp-form lp-layout-{{ in_array($d['layout'] ?? 'classic', ['classic','card','minimal','split'], true) ? ($d['layout'] ?? 'classic') : 'classic' }}" style="--lp-width:{{ (int)$d['width'] }}px;--lp-bg:{{ $d['background'] }};--lp-primary:{{ $d['primary_color'] }};--lp-text:{{ $d['text_color'] }};--lp-label:{{ $d['label_color'] }};--lp-border:{{ $d['border_color'] }};--lp-radius:{{ (int)$d['radius'] }}px;--lp-height:{{ (int)$d['input_height'] }}px;--lp-font:{{ (int)$d['font_size'] }}px;--lp-space:{{ (int)$d['spacing'] }}px;--lp-button:{{ $d['button_color'] }};{{ \App\Support\CustomFormSchema::css($d['custom_css'] ?? '') }}"
 data-lp-form data-uuid="{{ $schema['uuid'] }}" data-parent="{{ $parent ?? '' }}" data-preview="{{ !empty($preview) ? '1' : '0' }}">
    <header class="lp-header"><span class="lp-header-mark" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 5h16v11H8l-4 4V5Z"/><path d="M8 9h8M8 12h5"/></svg></span><h1>{{ $schema['name'] }}</h1>@if($schema['description'] ?? '')<p class="lp-description">{{ $schema['description'] }}</p>@endif</header>
    @if(!empty($preview))<p class="lp-notice">Preview only. No lead will be submitted.</p>@endif
    <p class="lp-progress" aria-live="polite"></p>
    <form action="{{ route('custom-forms.submit', $schema['uuid']) }}" method="post" enctype="multipart/form-data" novalidate>
        <input type="hidden" name="token" value="{{ $token ?? '' }}"><input type="hidden" name="idempotency_key" value="">
        <div class="lp-honey" aria-hidden="true"><label>Leave this field blank<input name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="lp-grid {{ $d['label_position'] === 'inline' ? 'lp-inline' : '' }}">
        @foreach($schema['fields'] as $i => $field)
            @php($type = $field['type'])
            <div class="lp-field {{ ($field['column'] ?? 1) == 2 ? 'lp-half' : '' }} {{ $field['css_class'] ?? '' }}" data-key="{{ $field['key'] }}" data-step="{{ $field['step'] ?? 1 }}" data-condition="{{ $field['condition_field'] ?? '' }}" data-value="{{ $field['condition_value'] ?? '' }}" @if($type === 'hidden') hidden @endif>
                @if($field['section'] ?? '')<h2 class="lp-section">{{ $field['section'] }}</h2>@endif
                @if($type === 'divider')<hr>
                @elseif($type === 'heading')<h2>{{ $field['label'] }}</h2>
                @elseif($type === 'paragraph')<p class="lp-prose">{{ $field['label'] }}</p>
                @elseif(in_array($type, ['radio','checkboxes']))
                    <fieldset><legend>{{ $field['label'] }}{{ !empty($field['required']) ? ' *' : '' }}</legend>
                    @foreach(\App\Support\CustomFormSchema::options($field) as $option)
                        <label class="lp-choice"><input type="{{ $type === 'radio' ? 'radio' : 'checkbox' }}" name="answers[{{ $field['key'] }}]{{ $type === 'checkboxes' ? '[]' : '' }}" value="{{ $option }}" @checked(($field['default'] ?? '') === $option) @required(!empty($field['required']) && $type === 'radio')> {{ $option }}</label>
                    @endforeach</fieldset>
                @elseif($type === 'consent')<label class="lp-choice"><input type="checkbox" name="answers[{{ $field['key'] }}]" value="1" @required(!empty($field['required']))> {{ $field['label'] }}{{ !empty($field['required']) ? ' *' : '' }}</label>
                @else
                    @if($type !== 'hidden')<label for="lp-{{ $schema['uuid'] }}-{{ $field['key'] }}">{{ $field['label'] }}{{ !empty($field['required']) ? ' *' : '' }}</label>@endif
                    @if($type === 'textarea')<textarea id="lp-{{ $schema['uuid'] }}-{{ $field['key'] }}" name="answers[{{ $field['key'] }}]" placeholder="{{ $field['placeholder'] ?? '' }}" @required(!empty($field['required']))>{{ $field['default'] ?? '' }}</textarea>
                    @elseif($type === 'select')<select id="lp-{{ $schema['uuid'] }}-{{ $field['key'] }}" name="answers[{{ $field['key'] }}]" @required(!empty($field['required']))><option value="">{{ ($field['placeholder'] ?? '') ?: 'Select an option' }}</option>@foreach(\App\Support\CustomFormSchema::options($field) as $option)<option value="{{ $option }}" @selected(($field['default'] ?? '') === $option)>{{ $option }}</option>@endforeach</select>
                    @else<input id="lp-{{ $schema['uuid'] }}-{{ $field['key'] }}" type="{{ match($type) { 'name' => 'text', 'phone','mobile' => 'tel', default => $type } }}" name="answers[{{ $field['key'] }}]" @if($type !== 'file') value="{{ $field['default'] ?? '' }}" @else accept="{{ '.'.str_replace(',', ',.', $schema['settings']['file_types']) }}" @endif placeholder="{{ $field['placeholder'] ?? '' }}" @required(!empty($field['required']))>
                    @endif
                @endif
                @if($field['help'] ?? '')<p class="lp-help">{{ $field['help'] }}</p>@endif
                <p class="lp-error" data-error="{{ $field['key'] }}" aria-live="polite"></p>
            </div>
        @endforeach
        </div>
        <p class="lp-error lp-summary" role="alert"></p>
        <div class="lp-actions" style="justify-content:{{ match($d['button_alignment']) {'center'=>'center','right'=>'flex-end',default=>'flex-start'} }}"><button type="button" class="lp-back lp-secondary">Back</button><button type="button" class="lp-next">Next</button><button type="submit" class="lp-submit">{{ $d['button_text'] }}</button></div>
    </form>
    <p class="lp-success" role="status" hidden></p>
    @if($schema['settings']['show_branding'] ?? true)<p class="lp-brand">Powered by Lead Panther</p>@endif
</div>
