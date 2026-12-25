(() => {
    'use strict';

    const form = document.querySelector('form input[name="action"][value="wrmj_save_homepage_editorial"]')?.form;
    const primary = document.getElementById('wrmj-headline-id');
    if (!form || !primary) return;

    const primaryRow = primary.closest('tr');
    if (!primaryRow) return;

    const row = document.createElement('tr');
    const heading = document.createElement('th');
    heading.scope = 'row';
    const label = document.createElement('label');
    label.htmlFor = 'wral-headline-second-id';
    label.textContent = 'Headline Utama 2';
    heading.appendChild(label);

    const cell = document.createElement('td');
    const second = document.createElement('select');
    second.id = 'wral-headline-second-id';
    second.name = 'headline_second_id';
    second.className = 'regular-text';

    Array.from(primary.options).forEach((sourceOption, index) => {
        const option = new Option(
            index === 0 ? '— Tidak ada Headline Utama 2 —' : sourceOption.text,
            sourceOption.value
        );
        second.add(option);
    });
    second.value = String(window.WRALEditorialSettings?.secondHeadlineId || '0');
    cell.appendChild(second);

    const help = document.createElement('p');
    help.className = 'description';
    help.textContent = 'Pilih berita kedua. Keduanya akan tampil sebagai kartu Headline Utama di halaman depan.';
    cell.appendChild(help);
    row.append(heading, cell);
    primaryRow.after(row);

    const action = form.querySelector('input[name="action"]');
    if (action) action.value = 'wral_save_homepage_editorial';

    const checkboxes = Array.from(form.querySelectorAll('input[name="editor_pick_ids[]"]'));
    checkboxes.forEach((checkbox) => {
        checkbox.dataset.wralOriginalChecked = checkbox.checked ? '1' : '0';
    });

    const syncPickRows = () => {
        const primaryId = String(primary.value || '0');
        const secondId = String(second.value || '0');

        Array.from(second.options).forEach((option) => {
            option.disabled = option.value !== '0' && option.value === primaryId;
        });
        if (secondId === primaryId) second.value = '0';

        checkboxes.forEach((checkbox) => {
            const labelElement = checkbox.closest('label');
            const isPromotedHeadline = checkbox.value === second.value && second.value !== '0';
            if (isPromotedHeadline) {
                checkbox.checked = false;
                if (labelElement) labelElement.hidden = true;
            } else {
                if (labelElement) labelElement.hidden = false;
                checkbox.checked = checkbox.dataset.wralOriginalChecked === '1';
            }
        });
    };

    primary.addEventListener('change', syncPickRows);
    second.addEventListener('change', syncPickRows);
    syncPickRows();
})();
