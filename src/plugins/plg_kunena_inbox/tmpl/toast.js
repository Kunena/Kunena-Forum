/**
 * Kunena Plugin - Inbox: the live notices of new messages and notifications.
 *
 * @copyright  Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU/GPL
 *
 * The page asks the inbox for what arrived after the newest entry which it knows, every few seconds while it is visible (a hidden
 * tab does not ask, and asks at once when it is shown again). Each new entry gets a card in the corner; several at once give the
 * first ones and a card with the number of the others. The open tabs of the user share the last entry which a card showed (the
 * local storage), so a message gives one card, not one per tab. The number of unread entries is written in the elements with
 * data-kunena-inbox-unread (the number) or data-kunena-inbox-label (data-label-none, data-label-some with %d), and in the title of
 * the page.
 */
(() => {
    'use strict';

    const options = window.Joomla && Joomla.getOptions ? Joomla.getOptions('plg_kunena_inbox.toast') : null;

    if (!options || !options.ajax || !window.fetch || document.documentElement.dataset.kunenaInboxToast) {
        return;
    }

    document.documentElement.dataset.kunenaInboxToast = '1';

    const S = options.strings || {};
    const MAX_CARDS = 3;
    // 0 is a value of its own: the card stays until the user closes it. Anything which is no whole number is the default.
    const SHOW_MS = /^\d+$/.test(options.hideAfter) ? Number(options.hideAfter) : 9000;
    const storageKey = 'kunena.inbox.seen.' + options.user;
    // As the server sends it: a number in it is of the subject, "(2024) Report".
    const baseTitle = document.title;
    // The number in the title.
    let titled = null;
    let latest = Number(options.latest) || 0;
    let unread = Number(options.unread) || 0;
    let timer = 0;
    let busy = false;
    let failures = 0;
    let region = null;

    const seen = () => {
        try {
            return Number(window.localStorage.getItem(storageKey)) || 0;
        } catch (e) {
            return 0;
        }
    };

    const remember = (id) => {
        try {
            if (id > seen()) {
                window.localStorage.setItem(storageKey, String(id));
            }
        } catch (e) {
            // A browser without storage shows the cards of each tab.
        }
    };

    const icon = (type) => {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        path.setAttribute('d', type === 'message'
            ? 'M4 5h16a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Zm0 1.5 8 6 8-6'
            : 'M12 3a6 6 0 0 0-6 6v3.5L4.5 16h15L18 12.5V9a6 6 0 0 0-6-6Zm-2 15a2 2 0 0 0 4 0');
        svg.appendChild(path);

        return svg;
    };

    const text = (tag, className, value) => {
        const node = document.createElement(tag);
        node.className = className;
        node.textContent = value;

        return node;
    };

    const container = () => {
        if (!region || !region.isConnected) {
            region = document.createElement('section');
            region.className = 'kinbox-toasts';
            region.setAttribute('aria-live', 'polite');
            region.setAttribute('aria-label', S.region || '');
            document.body.appendChild(region);
        }

        return region;
    };

    const close = (card) => {
        if (!card.isConnected || card.classList.contains('is-leaving')) {
            return;
        }

        card.classList.add('is-leaving');
        window.setTimeout(() => card.remove(), 250);
    };

    // The card hides itself after a while, but not while the pointer or the focus of the keyboard is on it.
    const autoClose = (card) => {
        if (!SHOW_MS) {
            return;
        }

        let left = SHOW_MS;
        let started = 0;
        let handle = 0;
        let hovered = false;
        let focused = false;
        // The time runs only while neither the pointer nor the keyboard is on the card.
        const update = () => {
            if (hovered || focused) {
                if (handle) {
                    window.clearTimeout(handle);
                    handle = 0;
                    left = Math.max(2000, left - (Date.now() - started));
                }
            } else if (!handle) {
                started = Date.now();
                handle = window.setTimeout(() => close(card), left);
            }
        };

        card.addEventListener('mouseenter', () => {
            hovered = true;
            update();
        });
        card.addEventListener('mouseleave', () => {
            hovered = false;
            update();
        });
        card.addEventListener('focusin', () => {
            focused = true;
            update();
        });
        card.addEventListener('focusout', (event) => {
            focused = card.contains(event.relatedTarget);
            update();
        });
        update();
    };

    const card = (type, title, lines, href, linkText) => {
        const box = document.createElement('article');
        const body = document.createElement('div');
        const link = document.createElement('a');
        const shut = document.createElement('button');

        box.className = 'kinbox-toast kinbox-toast--' + (type === 'message' ? 'message' : 'notification');
        box.appendChild(text('span', 'kinbox-toast__icon', ''));
        box.firstChild.appendChild(icon(type));

        body.className = 'kinbox-toast__body';
        body.appendChild(text('strong', 'kinbox-toast__title', title));
        lines.filter(Boolean).forEach((line, index) => body.appendChild(text('span', index ? 'kinbox-toast__text' : 'kinbox-toast__subject', line)));

        link.className = 'kinbox-toast__link';
        link.href = href;
        link.textContent = linkText;
        body.appendChild(link);
        box.appendChild(body);

        shut.type = 'button';
        shut.className = 'kinbox-toast__close';
        shut.setAttribute('aria-label', S.close || '');
        shut.textContent = '×';
        shut.addEventListener('click', () => close(box));
        box.appendChild(shut);

        // The whole card opens the entry, like its link.
        box.addEventListener('click', (event) => {
            if (!event.target.closest('a, button')) {
                window.location.href = href;
            }
        });

        container().appendChild(box);
        autoClose(box);

        // The oldest cards go when there are too many.
        const cards = container().querySelectorAll('.kinbox-toast:not(.is-leaving)');

        for (let i = 0; i < cards.length - MAX_CARDS; i++) {
            close(cards[i]);
        }
    };

    // The answer has the newest entries only, and the number of all of them: "N more" counts the others too.
    const show = (items, number) => {
        const fresh = items.filter((item) => item.id > seen());

        if (!fresh.length) {
            return;
        }

        remember(fresh[fresh.length - 1].id);

        const total = fresh.length === items.length ? Math.max(fresh.length, Number(number) || 0) : fresh.length;
        const shown = total > MAX_CARDS ? fresh.slice(-(MAX_CARDS - 1)) : fresh;

        shown.forEach((item) => {
            if (item.type === 'message') {
                card('message', (S.message || '%s').replace('%s', () => item.from), [item.subject, item.text], item.open || options.inbox, S.open || '');
            } else {
                card('notification', S.notification || '', [item.text], item.open || item.url || options.inbox, S.open || '');
            }
        });

        if (total > shown.length) {
            card('notification', (S.more || '%d').replace('%d', String(total - shown.length)), [], options.inbox, S.openInbox || '');
        }

        document.dispatchEvent(new CustomEvent('kunena-inbox:new', {detail: {items: fresh}}));
    };

    const count = (value) => {
        unread = Math.max(0, Number(value) || 0);

        // Only another number: each poll took the number of the new replies (topicnew.js) out of the title.
        if (unread !== titled) {
            titled = unread;
            document.title = (unread ? '(' + unread + ') ' : '') + baseTitle;
        }

        document.querySelectorAll('[data-kunena-inbox-unread]').forEach((node) => {
            node.textContent = String(unread);
            node.hidden = unread === 0;
        });

        document.querySelectorAll('[data-kunena-inbox-label]').forEach((node) => {
            node.textContent = unread ? (node.dataset.labelSome || '%d').replace('%d', String(unread)) : (node.dataset.labelNone || '');
        });
    };

    const schedule = (delay) => {
        window.clearTimeout(timer);
        timer = document.hidden ? 0 : window.setTimeout(poll, delay);
    };

    // An error (the session ended, the site is offline) waits longer each time, up to ten times the interval.
    const poll = () => {
        if (busy || document.hidden) {
            return;
        }

        busy = true;

        fetch(options.ajax + '&task=poll&after=' + encodeURIComponent(String(latest)), {
            credentials: 'same-origin',
            headers: {Accept: 'application/json'},
        })
            .then((response) => response.json())
            .then((json) => {
                const data = json && json.success ? (Array.isArray(json.data) ? json.data[0] : json.data) : null;

                if (!data) {
                    throw new Error('inbox');
                }

                failures = 0;
                show(data.items || [], data.new);
                latest = Math.max(latest, Number(data.latest) || 0);
                count(data.unread);
            })
            .catch(() => {
                failures = Math.min(failures + 1, 9);
            })
            .finally(() => {
                busy = false;
                schedule(options.interval * (failures + 1));
            });
    };

    // A page opened from a card (or shown before) does not show its entries again in another tab.
    remember(latest);
    count(unread);

    // The inbox page tells the number after it read or deleted entries.
    document.addEventListener('kunena-inbox:unread', (event) => count(event.detail && event.detail.unread));

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            schedule(1000);
        } else {
            window.clearTimeout(timer);
        }
    });

    schedule(options.interval);
})();
