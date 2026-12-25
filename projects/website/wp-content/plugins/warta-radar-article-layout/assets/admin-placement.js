(() => {
    'use strict';

    const select = document.getElementById('wrmi_placement_position');
    const form = document.getElementById('post');
    if (!select || !form) return;

    if (!Array.from(select.options).some((option) => option.value === 'logo')) {
        select.add(new Option('LOGO / BARIS LOGO', 'logo'));
    }

    if (window.WRALPlacementAdmin?.savedPosition === 'logo') {
        select.value = 'logo';
    }

    let hidden = form.querySelector('input[name="wral_logo_placement"]');
    if (!hidden) {
        hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'wral_logo_placement';
        form.appendChild(hidden);
    }

    const guide = document.getElementById('wrmi-placement-size-guide-text');
    const updateGuide = () => {
        hidden.value = select.value === 'logo' ? '1' : '0';
        if (guide && select.value === 'logo') {
            guide.textContent = 'Posisi: LOGO / BARIS LOGO | Rekomendasi: materi kreatif ringkas dan horizontal agar pas di samping logo situs.';
        }
    };

    select.addEventListener('change', updateGuide);
    form.addEventListener('submit', () => {
        updateGuide();
        // WRMI only accepts its built-in positions. The save hook restores "logo".
        if (select.value === 'logo') select.value = 'top';
    });

    updateGuide();
})();
