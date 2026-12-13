const FIELD_FOCUS_ALIASES = {
    end_time: ['end_time', 'end_hour', 'end_minute'],
    start_time: ['start_time', 'start_hour', 'start_minute'],
    start_datetime: ['start_datetime', 'slot_date', 'start_hour'],
    end_datetime: ['end_datetime', 'end_hour', 'end_minute'],
    selected_days: ['selected_days'],
    recaptchaToken: ['recaptchaToken', 'email'],
    claim: ['claim'],
    userLanguages: ['userLanguages'],
};

function fieldSelectors(field) {
    const escaped = CSS.escape(field);

    return [
        `[data-form-field="${escaped}"]`,
        `[wire\\:model="${escaped}"]`,
        `[wire\\:model.live="${escaped}"]`,
        `[wire\\:model.blur="${escaped}"]`,
        `[wire\\:model.change="${escaped}"]`,
        `[name="${escaped}"]`,
        `#${escaped}`,
    ].join(', ');
}

function findFieldElement(root, field) {
    if (!root || !field) {
        return null;
    }

    const candidates = FIELD_FOCUS_ALIASES[field] || [field];

    for (const name of candidates) {
        const el = root.querySelector(fieldSelectors(name));

        if (el) {
            return el;
        }
    }

    return root.querySelector('[data-form-error], [data-flux-error]:not(.hidden)');
}

function focusableWithin(el) {
    if (!el) {
        return null;
    }

    if (el.matches?.('input, select, textarea, button, [tabindex]:not([tabindex="-1"])')) {
        return el;
    }

    return el.querySelector('input:not([type="hidden"]), select, textarea, button, [tabindex]:not([tabindex="-1"])');
}

function scrollAndFocus(target) {
    if (!target) {
        return;
    }

    const focusable = focusableWithin(target) || target;

    focusable.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });

    if (typeof focusable.focus === 'function') {
        try {
            focusable.focus({ preventScroll: true });
        } catch {
            focusable.focus();
        }
    }
}

function resolveEventRoot(event) {
    const target = event?.target;

    if (target?.closest) {
        return target.closest('[wire\\:id]') || target;
    }

    return document.querySelector('[wire\\:id]');
}

function handleFocusFormError(field, root) {
    const normalizedField = typeof field === 'string' ? field : '';

    // Wait a tick so Livewire morph/effects finish painting error messages.
    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            const el = findFieldElement(root || document, normalizedField);
            scrollAndFocus(el);
        });
    });
}

function bindFocusHandler() {
    if (window.__slmFormValidationBound) {
        return;
    }

    window.__slmFormValidationBound = true;

    // Listen once on document. Livewire dispatches bubble from the component
    // root; using both Livewire.on and document would focus twice and can
    // pick the wrong root when multiple components are on the page.
    document.addEventListener('focus-form-error', (event) => {
        if (!event.__livewire && event.detail == null) {
            return;
        }

        const detail = event.detail;
        const field = typeof detail === 'object' && detail !== null
            ? (detail.field ?? '')
            : (typeof detail === 'string' ? detail : '');

        handleFocusFormError(field, resolveEventRoot(event));
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindFocusHandler, { once: true });
} else {
    bindFocusHandler();
}
