(() => {
    const script = document.currentScript;
    if (!script || !/^[a-f0-9-]{36}$/i.test(script.dataset.formId || '')) return;
    const origin = new URL(script.src).origin, uuid = script.dataset.formId;
    const frame = document.createElement('iframe');
    frame.src = `${origin}/forms/${encodeURIComponent(uuid)}?embed=1`;
    frame.title = 'Lead Panther enquiry form'; frame.style.cssText = 'width:100%;height:650px;border:0;display:block;'; frame.loading = 'lazy';
    frame.referrerPolicy = 'strict-origin-when-cross-origin';
    const target = script.dataset.target ? document.getElementById(script.dataset.target) : null;
    if (target) target.appendChild(frame); else script.parentNode.insertBefore(frame, script);
    window.addEventListener('message', event => {
        if (event.origin !== origin || event.source !== frame.contentWindow || event.data?.type !== 'lead-panther:height' || event.data.uuid !== uuid) return;
        const height = Number(event.data.height); if (Number.isFinite(height)) frame.style.height = `${Math.min(20000, Math.max(180, height + 8))}px`;
    });
})();
