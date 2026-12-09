@php
    $shareItems = [
        ['label'=>'Direct share link','hint'=>'Send this link to customers or open it directly.','value'=>$embedForm->publicUrl(),'rows'=>1],
        ['label'=>'JavaScript embed','hint'=>'Recommended for websites. The form height adjusts automatically.','value'=>'<script src="'.asset('embed.js').'" data-form-id="'.$embedForm->uuid.'" defer></script>','rows'=>3],
        ['label'=>'iframe embed','hint'=>'Use this when your website accepts iframe code. Set the height as needed.','value'=>'<iframe src="'.$embedForm->publicUrl().'?embed=1" width="100%" height="650" style="border:0" title="Enquiry form" referrerpolicy="strict-origin-when-cross-origin"></iframe>','rows'=>4],
    ];
@endphp
<div class="space-y-5">
    @foreach($shareItems as $item)
        <div x-data="{copied:false, copyError:false, async copy(){this.copyError=false;try{await navigator.clipboard.writeText(this.$refs.code.value);this.copied=true;setTimeout(()=>this.copied=false,2000)}catch(e){this.$refs.code.focus();this.$refs.code.select();this.copyError=true}}}">
            <div class="flex justify-between items-center gap-3 mb-1.5"><x-input-label :value="$item['label']" class="!text-xs" /><x-ui.button variant="secondary" @click="copy()" class="inline-flex items-center gap-1 !px-2 !py-1 !text-[11px] !shadow-none"><x-ui.team-icon name="copy" class="!w-3 !h-3" /><span x-text="copied?'Copied!':'Copy'">Copy</span></x-ui.button></div>
            <x-text-input as="textarea" :rows="$item['rows']" x-ref="code" readonly @click="$el.select()" class="w-full px-3 py-2 !text-xs font-mono resize-none">{{ $item['value'] }}</x-text-input>
            <p class="text-[11px] text-muted mt-1">{{ $item['hint'] }}</p><p x-show="copyError" x-cloak class="text-[11px] text-muted mt-1" role="status">Code selected. Press Ctrl+C (or Command+C) to copy.</p>
        </div>
    @endforeach
    <p class="text-[11px] text-muted rounded-lg bg-canvas p-3">Paste one embed snippet where you want the form to appear. If website access is restricted, add your website origin in Lead settings.</p>
</div>
