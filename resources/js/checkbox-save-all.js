export function initCheckboxSaveAll() {
    document.querySelectorAll('[data-checkbox-save-group]').forEach((group) => {
        const controls = group.querySelector('[data-checkbox-save-controls]');
        const button = controls?.querySelector('[data-checkbox-save-all]');
        const status = controls?.querySelector('[data-checkbox-save-status]');
        const errors = controls?.querySelector('[data-checkbox-save-errors]');
        const forms = [...group.querySelectorAll('[data-checkbox-save-form]')];
        if (!controls || !button || !status || !errors || !forms.some((form) => form.querySelector('input[type="checkbox"]:not(:disabled)'))) return;

        controls.hidden = false;
        button.addEventListener('click', async () => {
            const changed = forms.map((form) => ({
                form,
                checkboxes: [...form.querySelectorAll('input[type="checkbox"]:not(:disabled)')],
            })).filter(({ checkboxes }) => checkboxes.some((checkbox) => checkbox.checked !== checkbox.defaultChecked));

            errors.replaceChildren();
            if (changed.length === 0) {
                status.textContent = 'No checkbox changes to save.';
                return;
            }
            if (group.dataset.checkboxSaveConfirm && !window.confirm(group.dataset.checkboxSaveConfirm)) return;

            const requests = changed.map((entry) => ({ ...entry, data: new FormData(entry.form) }));
            const controlsToDisable = [button, ...forms.flatMap((form) => [...form.querySelectorAll('input[type="checkbox"], button')])];
            const disabledStates = controlsToDisable.map((control) => control.disabled);
            controlsToDisable.forEach((control) => { control.disabled = true; });
            let saved = 0;
            try {
                for (const { form, checkboxes, data } of requests) {
                    status.textContent = `Saving ${saved + errors.children.length + 1} of ${requests.length}…`;
                    try {
                        const response = await fetch(form.action, {
                            method: 'POST',
                            body: data,
                            credentials: 'same-origin',
                            headers: {
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-Batch-Checkbox-Save': '1',
                            },
                        });
                        if (response.status !== 204 || response.redirected) {
                            let message = response.redirected ? 'Unexpected redirect. Please sign in again and retry.' : `HTTP ${response.status}`;
                            if (!response.redirected && response.headers.get('content-type')?.includes('application/json')) {
                                const result = await response.json();
                                if (typeof result.message === 'string') message = result.message;
                            }
                            throw new Error(message);
                        }
                        checkboxes.forEach((checkbox) => { checkbox.defaultChecked = checkbox.checked; });
                        saved++;
                    } catch (error) {
                        const item = document.createElement('li');
                        item.textContent = `${form.dataset.checkboxSaveLabel || 'Entry'}: ${error.message}`;
                        errors.appendChild(item);
                    }
                }
                const failed = requests.length - saved;
                status.textContent = failed
                    ? `${saved} saved; ${failed} failed. Failed changes remain unsaved; retry after resolving the errors.`
                    : `${saved} ${saved === 1 ? 'entry' : 'entries'} saved.${group.dataset.checkboxSaveRefreshNote || ''}`;
            } finally {
                controlsToDisable.forEach((control, index) => { control.disabled = disabledStates[index]; });
            }
        });
    });
}
