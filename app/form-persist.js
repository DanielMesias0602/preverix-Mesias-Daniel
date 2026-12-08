(() => {
    const storagePrefix = 'preverix:form-draft:';
    const excludedInputTypes = new Set(['hidden', 'password', 'file']);

    function getFormPrefix(pathname, formIndex) {
        return `${storagePrefix}${encodeURIComponent(pathname)}:${formIndex}:`;
    }

    function describeFields(form, pathname, formIndex) {
        const occurrences = new Map();

        return Array.from(form.querySelectorAll('input, textarea, select'))
            .filter((field) => {
                if (field.tagName !== 'INPUT') {
                    return true;
                }

                return !excludedInputTypes.has(field.type.toLowerCase());
            })
            .map((field) => {
                const identifier = field.name || field.id;

                if (!identifier) {
                    return null;
                }

                const occurrence = occurrences.get(identifier) || 0;
                occurrences.set(identifier, occurrence + 1);

                return {
                    field,
                    key: `${getFormPrefix(pathname, formIndex)}${encodeURIComponent(identifier)}:${occurrence}`,
                };
            })
            .filter((descriptor) => descriptor !== null);
    }

    function getSnapshot(field) {
        if (field.tagName === 'INPUT' && ['checkbox', 'radio'].includes(field.type.toLowerCase())) {
            return {
                kind: 'checked',
                value: field.value,
                checked: field.checked,
            };
        }

        if (field.tagName === 'SELECT' && field.multiple) {
            return {
                kind: 'multiple-select',
                values: Array.from(field.selectedOptions, (option) => option.value),
            };
        }

        return {
            kind: 'value',
            value: field.value,
        };
    }

    function saveField(field, key) {
        localStorage.setItem(key, JSON.stringify(getSnapshot(field)));
    }

    function applySnapshot(field, snapshot) {
        if (field.tagName === 'INPUT' && ['checkbox', 'radio'].includes(field.type.toLowerCase())) {
            if (
                snapshot.kind !== 'checked'
                || typeof snapshot.value !== 'string'
                || typeof snapshot.checked !== 'boolean'
            ) {
                console.error('Formato de borrador de formulario no válido.');
                return false;
            }

            field.value = snapshot.value;
            field.checked = snapshot.checked;
            return true;
        }

        if (field.tagName === 'SELECT' && field.multiple) {
            if (
                snapshot.kind !== 'multiple-select'
                || !Array.isArray(snapshot.values)
                || !snapshot.values.every((value) => typeof value === 'string')
            ) {
                console.error('Formato de borrador de formulario no válido.');
                return false;
            }

            const selectedValues = new Set(snapshot.values);
            Array.from(field.options).forEach((option) => {
                option.selected = selectedValues.has(option.value);
            });
            return true;
        }

        if (snapshot.kind !== 'value' || typeof snapshot.value !== 'string') {
            console.error('Formato de borrador de formulario no válido.');
            return false;
        }

        field.value = snapshot.value;
        return true;
    }

    function restoreField(field, key) {
        const storedValue = localStorage.getItem(key);

        if (storedValue === null) {
            return false;
        }

        let snapshot;

        try {
            snapshot = JSON.parse(storedValue);
        } catch (error) {
            console.error('No se pudo leer un borrador de formulario guardado.', error);
            return false;
        }

        if (snapshot === null || typeof snapshot !== 'object' || Array.isArray(snapshot)) {
            console.error('Formato de borrador de formulario no válido.');
            return false;
        }

        const previousSnapshot = getSnapshot(field);

        if (!applySnapshot(field, snapshot)) {
            return false;
        }

        return JSON.stringify(previousSnapshot) !== JSON.stringify(getSnapshot(field));
    }

    function hasExplicitGetValue(form, field, searchParams) {
        return form.method.toLowerCase() === 'get'
            && field.name !== ''
            && searchParams.has(field.name);
    }

    function clearFormDraft(form, formPrefix) {
        for (let index = localStorage.length - 1; index >= 0; index -= 1) {
            const key = localStorage.key(index);

            if (key !== null && key.startsWith(formPrefix)) {
                localStorage.removeItem(key);
            }
        }

        form.reset();
    }

    function addClearDraftButton(form, formPrefix) {
        if (form.querySelector('[data-form-persist-clear]')) {
            return;
        }

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'secondary form-persist-clear';
        button.dataset.formPersistClear = '';
        button.textContent = 'Limpiar borrador';
        button.addEventListener('click', () => clearFormDraft(form, formPrefix));
        form.appendChild(button);
    }

    function initialize() {
        const pathname = window.location.pathname;
        const searchParams = new URLSearchParams(window.location.search);

        Array.from(document.forms).forEach((form, formIndex) => {
            const formPrefix = getFormPrefix(pathname, formIndex);
            const fields = describeFields(form, pathname, formIndex);

            fields.forEach(({ field, key }) => {
                const isNamedRadio = field.tagName === 'INPUT'
                    && field.type.toLowerCase() === 'radio'
                    && field.name !== '';
                const fieldsToSave = isNamedRadio
                    ? fields.filter(({ field: candidate }) => (
                        candidate.tagName === 'INPUT'
                        && candidate.type.toLowerCase() === 'radio'
                        && candidate.name === field.name
                    ))
                    : [{ field, key }];
                const saveDraft = () => {
                    fieldsToSave.forEach(({ field: target, key: targetKey }) => {
                        saveField(target, targetKey);
                    });
                };

                field.addEventListener('input', saveDraft);
                field.addEventListener('change', saveDraft);
            });

            const fieldsToNotify = [];

            fields.forEach(({ field, key }) => {
                if (hasExplicitGetValue(form, field, searchParams)) {
                    saveField(field, key);
                    return;
                }

                if (restoreField(field, key)) {
                    fieldsToNotify.push(field);
                }
            });

            fieldsToNotify.forEach((field) => {
                field.dispatchEvent(new Event('change', { bubbles: true }));
            });

            if (form.method.toLowerCase() === 'post') {
                addClearDraftButton(form, formPrefix);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
})();
