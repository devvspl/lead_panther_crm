(() => {
    function init(root) {
        if (root.dataset.ready) return; root.dataset.ready = '1';
        const form = root.querySelector('form'), fields = [...root.querySelectorAll('[data-key]')];
        const key = form.elements.idempotency_key;
        key.value = crypto.randomUUID ? crypto.randomUUID() : '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, c => (+c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> +c / 4).toString(16));
        const steps = [...new Set(fields.map(f => +f.dataset.step))].sort((a,b) => a-b); let step = 0, busy = false;
        const values = () => { const result = {}; for (const [name, value] of new FormData(form)) { const m = name.match(/^answers\[([^\]]+)\](\[\])?$/); if (m) { if (m[2]) (result[m[1]] ||= []).push(value); else result[m[1]] = value; } } return result; };
        const height = () => { if (window.parent !== window) window.parent.postMessage({type:'lead-panther:height', uuid:root.dataset.uuid, height:Math.ceil(root.getBoundingClientRect().height)}, root.dataset.parent || '*'); };
        function render() {
            const answers = values();
            for (const f of fields) {
                const value = answers[f.dataset.condition], matches = !f.dataset.condition || (Array.isArray(value) ? value.includes(f.dataset.value) : String(value ?? '') === f.dataset.value);
                f.dataset.visible = matches ? '1' : '0';
                if (!matches) delete answers[f.dataset.key];
                f.hidden = !matches || +f.dataset.step !== steps[step] || f.querySelector('input[type=hidden]') !== null;
                f.querySelectorAll('input,select,textarea').forEach(input => input.disabled = !matches);
            }
            root.querySelector('.lp-back').hidden = step === 0;
            root.querySelector('.lp-next').hidden = step >= steps.length - 1;
            root.querySelector('.lp-submit').hidden = step < steps.length - 1;
            root.querySelector('.lp-progress').textContent = steps.length > 1 ? `Step ${step + 1} of ${steps.length}` : '';
            height();
        }
        function validStep() { return fields.filter(f => f.dataset.visible === '1' && +f.dataset.step === steps[step]).every(f => [...f.querySelectorAll('input,select,textarea')].every(input => input.reportValidity())); }
        root.querySelector('.lp-back').onclick = () => { step = Math.max(0, step-1); render(); };
        root.querySelector('.lp-next').onclick = () => { if (validStep()) { step++; render(); } };
        form.addEventListener('change', render);
        form.addEventListener('submit', async e => {
            e.preventDefault(); if (busy) return;
            if (root.dataset.preview === '1') { root.querySelector('.lp-summary').textContent = 'Preview only. Publish the form to receive enquiries.'; return; }
            if (!validStep()) return;
            root.querySelectorAll('[data-error],.lp-summary').forEach(el => el.textContent = '');
            busy = true; root.querySelectorAll('button').forEach(b => b.disabled = true);
            try {
                const data = new FormData(form); data.set('source_url', document.referrer || window.location.href);
                const response = await fetch(form.action, {method:'POST', body:data, headers:{Accept:'application/json'}});
                const result = await response.json();
                if (!response.ok) {
                    Object.entries(result.errors || {}).forEach(([key, errors]) => { const f = fields.find(f => f.dataset.key === key.replace(/^answers\./, '').split('.')[0]); if (f) { f.querySelector('[data-error]').textContent = errors.join(' '); step = steps.indexOf(+f.dataset.step); } }); render();
                    throw new Error(result.message || 'Unable to submit. Please try again.');
                }
                form.hidden = true; const success = root.querySelector('.lp-success'); success.textContent = result.message; success.hidden = false;
                if (result.redirect) window.location.assign(result.redirect);
            } catch (err) { root.querySelector('.lp-summary').textContent = err.message || 'Connection failed. Your answers are still here; please retry.'; }
            finally { busy = false; root.querySelectorAll('button').forEach(b => b.disabled = false); height(); }
        });
        render(); if (window.ResizeObserver) new ResizeObserver(height).observe(root);
    }
    document.querySelectorAll('[data-lp-form]').forEach(init);
})();
