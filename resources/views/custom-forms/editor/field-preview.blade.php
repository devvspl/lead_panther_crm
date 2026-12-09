@php($type=$field['type'])
<div class="pointer-events-none" aria-hidden="true">
    @if($type==='divider')<hr class="border-border my-3">
    @elseif($type==='heading')<h4 class="font-bold text-base text-ink">{{ $field['label'] }}</h4>
    @elseif($type==='paragraph')<p class="text-xs text-muted whitespace-pre-wrap">{{ $field['label'] }}</p>
    @elseif($type==='hidden')<p class="text-xs font-semibold text-ink">{{ $field['label'] }}</p><p class="text-[11px] text-muted mt-1">Hidden from visitors · Sent automatically</p>
    @else
        <p class="text-xs font-medium text-ink mb-1.5">{{ $field['label'] }}@if($field['required'])<span class="text-danger"> *</span>@endif</p>
        @if(in_array($type,['radio','checkboxes','consent']))
            @foreach($type==='consent'?[$field['label']]:array_slice(\App\Support\CustomFormSchema::options($field),0,3) as $option)<div class="flex gap-2 items-center text-xs text-muted mt-2"><span class="w-3.5 h-3.5 border border-border bg-surface {{ $type==='radio'?'rounded-full':'rounded' }}"></span>{{ $option }}</div>@endforeach
        @elseif($type==='file')<div class="rounded-lg border border-dashed border-border p-3 text-xs text-muted">Choose a file or drag it here</div>
        @elseif($type==='textarea')<div class="rounded-lg border border-border bg-surface p-2.5 min-h-16 text-xs text-muted">{{ $field['placeholder'] ?: 'Enter your answer…' }}</div>
        @else<div class="rounded-lg border border-border bg-surface px-3 py-2.5 flex justify-between gap-2 text-xs text-muted"><span class="truncate">{{ $field['default'] ?: ($field['placeholder'] ?: match($type){'name'=>'Your full name','mobile','phone'=>'Enter mobile number','email'=>'you@example.com','select'=>'Select an option','date'=>'Select a date','time'=>'Select a time','number'=>'Enter a number','url'=>'https://example.com',default=>'Enter your answer…'}) }}</span>@if($type==='select')<span>⌄</span>@endif</div>
        @endif
        @if($field['help'])<p class="text-[11px] text-muted mt-1.5">{{ $field['help'] }}</p>@endif
    @endif
</div>
