/**
 * PandaExpress - small helper used by every page to call the PHP REST API.
 * Presentation tier only: it never talks to the database, only to api/index.php.
 *
 *   const orders = await Api.get('orders');
 *   await Api.post('orders/12/start');
 *   await Api.post('vehicles', formData);   // FormData = file upload
 */
const Api = (() => {
    const BASE = 'api/index.php/';

    async function request(method, path, body) {
        const options = { method, credentials: 'same-origin', headers: {} };
        if (body instanceof FormData) {
            options.body = body;                       // browser sets multipart/form-data
        } else if (body !== undefined) {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body);
        }

        const response = await fetch(BASE + path, options);
        const data = await response.json().catch(() => ({}));
        if (response.status === 401 && !path.startsWith('auth/')) {
            // session expired: the admin has his own login page
            window.location.href = window.location.pathname.endsWith('admin.php') ? 'admin-login.html' : 'login.html';
        }
        if (!response.ok) {
            throw new Error(data.error || 'Ocorreu um erro. Tente novamente.');
        }
        return data;
    }

    return {
        get: (path) => request('GET', path),
        post: (path, body) => request('POST', path, body ?? {}),
        put: (path, body) => request('PUT', path, body),
        del: (path) => request('DELETE', path),
        url: (path) => BASE + path
    };
})();

/** Shared UI helpers. */
const UI = {
    /** Shows a message in a .form-alert element (state: "success" | "error"). */
    message(element, text, state) {
        if (!element) {
            return;
        }
        element.textContent = text;
        if (state) {
            element.dataset.state = state;
        } else {
            element.removeAttribute('data-state');
        }
    },

    /** Creates an element with text (textContent => safe against HTML injection). */
    el(tag, text, className) {
        const element = document.createElement(tag);
        if (text !== undefined && text !== null) {
            element.textContent = text;
        }
        if (className) {
            element.className = className;
        }
        return element;
    },

    button(text, className, onClick) {
        const button = UI.el('button', text, className);
        button.type = 'button';
        button.addEventListener('click', onClick);
        return button;
    },

    euro(value) {
        return Number(value).toLocaleString('pt-PT', { style: 'currency', currency: 'EUR' });
    },

    number(value, digits = 2) {
        return Number(value).toLocaleString('pt-PT', { maximumFractionDigits: digits });
    },

    date(value) {
        return value ? new Date(value.replace(' ', 'T')).toLocaleDateString('pt-PT') : '—';
    },

    dateTime(value) {
        return value ? new Date(value.replace(' ', 'T')).toLocaleString('pt-PT') : '—';
    },

    /** Adds an <a> to an uploaded document (or "—"). */
    docLink(path, label) {
        if (!path) {
            return UI.el('span', '—');
        }
        const link = UI.el('a', label);
        link.href = path;
        link.target = '_blank';
        link.rel = 'noopener';
        return link;
    },

    /**
     * Weight boxes: the arrows move 0.10 kg at a time and the value is always shown
     * with 2 decimals (0.10, 0.20 ...). Typing 2.55 is still accepted.
     */
    twoDecimals(input) {
        input.step = '0.1'; // the arrows count from the min attribute, so min must be 0
        const format = () => {
            if (input.value !== '' && !Number.isNaN(Number(input.value))) {
                input.value = Number(input.value).toFixed(2);
            }
        };
        // Arrow clicks / arrow keys fire an "input" event without inputType; typing has one.
        input.addEventListener('input', (event) => {
            if (!event.inputType) {
                format();
            }
        });
        input.addEventListener('change', format);
    },

    /** Like checkValidity(), but a value between two arrow steps (e.g. 2.55) is fine. */
    isValidNumber(input) {
        const v = input.validity;
        return !(v.valueMissing || v.badInput || v.rangeUnderflow || v.rangeOverflow || v.typeMismatch);
    },

    /** Generic accessible tabs used by the dashboards (same behaviour as Sprint 1). */
    tabs(selector, onChange) {
        const tabs = Array.from(document.querySelectorAll(selector));
        const panels = tabs.map((tab) => document.getElementById(tab.getAttribute('aria-controls')));
        function activate(selected) {
            tabs.forEach((tab) => {
                const isSelected = tab === selected;
                tab.setAttribute('aria-selected', String(isSelected));
                tab.tabIndex = isSelected ? 0 : -1;
            });
            panels.forEach((panel) => {
                panel.hidden = panel.id !== selected.getAttribute('aria-controls');
            });
            if (onChange) {
                onChange(selected);
            }
        }
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activate(tab));
            tab.addEventListener('keydown', (event) => {
                const keys = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: tabs.length - 1 };
                if (!(event.key in keys)) {
                    return;
                }
                event.preventDefault();
                const next = tabs[(keys[event.key] + tabs.length) % tabs.length];
                activate(next);
                next.focus();
            });
        });
        return activate;
    }
};

// "Sair" link present on every protected page.
document.querySelectorAll('[data-logout]').forEach((link) => {
    link.addEventListener('click', async (event) => {
        event.preventDefault();
        await Api.post('auth/logout').catch(() => {});
        window.location.href = 'index.html';
    });
});
