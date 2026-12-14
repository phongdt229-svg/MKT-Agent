@if($templates->isNotEmpty())
<script>
(() => {
    const templates = @json($templates->mapWithKeys(fn ($t) => [$t->id => $t->formData()]));
    document.querySelectorAll('[data-fill-template]').forEach((select) => select.addEventListener('change', () => {
        const t = templates[select.value];
        if (!t) return;
        const form = select.form;
        for (const [name, value] of Object.entries(t)) {
            const el = form.elements[name];
            if (!el || value === null || value === undefined) continue;
            if (name === 'title' && el.value.trim() !== '') continue; // không ghi đè tên video đã gõ
            el.value = String(value);
        }
        const more = form.querySelector('details.more-opts');
        if (more && (t.tone || t.campaign_id)) more.open = true;
    }));
})();
</script>
@endif
