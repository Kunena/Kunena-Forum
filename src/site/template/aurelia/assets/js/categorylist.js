/**
 * Kunena Component
 *
 * Reloads the categories of the forum index in the background and makes the row of a category blink when it got a
 * new message.
 *
 * @package         Kunena.Template.Aurelia
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

(function () {
	'use strict';

	// Bootstrap never hears that the mouse left an element which is gone: its tooltip stayed on the page for good.
	const removeTooltips = (root) => {
		if (window.bootstrap && bootstrap.Tooltip) {
			root.querySelectorAll('[data-bs-toggle="tooltip"], [data-bs-original-title]').forEach((el) => bootstrap.Tooltip.getInstance(el)?.dispose());
		}
	};

	// The link or button of a row which has the focus of the keyboard, and the same one of the new row: the focus went back to the start of the page.
	const focusables = (row) => [...row.querySelectorAll('a[href], button')];

	const focusOf = (row) => {
		const at = row ? focusables(row).indexOf(document.activeElement) : -1;

		return at < 0 ? null : { at, href: document.activeElement.getAttribute('href') };
	};

	const focusAgain = (row, focus) => {
		if (!row || !focus) {
			return;
		}

		const items = focusables(row);
		const same = items[focus.at]?.getAttribute('href') === focus.href ? null : items.find((item) => focus.href && item.getAttribute('href') === focus.href);

		(same ?? items[focus.at])?.focus({ preventScroll: true });
	};

	const addTooltips = (root) => {
		// Tooltips off (the option of the template): no title either, as tooltips.js does with the titles of the first page.
		if (Number(Joomla.getOptions('com_kunena.tooltips', '1')) === 0) {
			root.querySelectorAll('[title]').forEach((el) => {
				const toggle = el.getAttribute('data-bs-toggle');

				if (el.title && (toggle === null || toggle === 'tooltip')) {
					el.setAttribute('data-original-title', el.title);
					el.title = '';
				}
			});

			return;
		}

		if (window.bootstrap && bootstrap.Tooltip) {
			root.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));
		}
	};

	const start = () => {
		const options = (window.Joomla && Joomla.getOptions) ? Joomla.getOptions('com_kunena.categorylist') : null;

		if (!options || !document.querySelector('tr.category[data-category-id]')) {
			return;
		}

		const interval = Math.max(10, parseInt(options.interval, 10) || 30) * 1000;
		let busy = false;

		// The blink is made here, so the template does not need a rebuilt stylesheet.
		if (!document.getElementById('kunena-blink-style')) {
			const style = document.createElement('style');
			style.id = 'kunena-blink-style';
			style.textContent = '@keyframes kunena-topic-blink{0%,100%{background-color:transparent}50%{background-color:rgba(255,193,7,.45)}}'
				+ '.kunena-topic-blink > *{animation:kunena-topic-blink 1s ease-in-out 5}'
				+ '@media (prefers-reduced-motion:reduce){.kunena-topic-blink > *{animation:none;background-color:rgba(255,193,7,.25)}}';
			document.head.appendChild(style);
		}

		const text = (row) => row.textContent.replace(/\s+/g, ' ').trim();

		const categoryRows = (root) => {
			const rows = new Map();

			root.querySelectorAll('tr.category[data-category-id]').forEach((row) => rows.set(row.dataset.categoryId, row));

			return rows;
		};

		const refresh = async () => {
			if (busy || document.hidden) {
				return;
			}

			busy = true;

			try {
				// A refresh in the background is no visit of the member (X-Kunena-Background): it kept his visit open for ever.
				const response = await fetch(window.location.href, {
					credentials: 'same-origin',
					headers: {'X-Requested-With': 'XMLHttpRequest', 'X-Kunena-Background': '1'},
				});

				if (!response.ok) {
					return;
				}

				const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
				const before = categoryRows(document);
				const after = categoryRows(doc);

				// A category was added, removed or became visible: leave this to the next page load.
				if (before.size !== after.size || [...after.keys()].some((id) => !before.has(id))) {
					return;
				}

				after.forEach((row, id) => {
					const old = before.get(id);
					const focus = focusOf(old);

					// Same messages, but the relative times (like "2 minutes ago") move on: refresh the row without blinking.
					if (old.dataset.sig === row.dataset.sig) {
						if (text(old) !== text(row)) {
							const fresh = document.importNode(row, true);

							removeTooltips(old);
							old.replaceWith(fresh);
							focusAgain(fresh, focus);
							addTooltips(fresh);
						}

						return;
					}

					const blink = old.dataset.lastPost !== row.dataset.lastPost;
					const replacement = document.importNode(row, true);

					removeTooltips(old);
					old.replaceWith(replacement);
					focusAgain(replacement, focus);
					addTooltips(replacement);

					if (blink) {
						replacement.classList.add('kunena-topic-blink');
					}
				});

				// The number of topics in the header of a section.
				document.querySelectorAll('[id^="ksection-count"]').forEach((el) => {
					const fresh = doc.getElementById(el.id);

					if (fresh && fresh.textContent.trim() !== el.textContent.trim()) {
						el.textContent = fresh.textContent.trim();
					}
				});
			} catch (e) {
				// The next time may work: nothing to tell the visitor.
			} finally {
				busy = false;
			}
		};

		window.setInterval(refresh, interval);
		document.addEventListener('visibilitychange', () => {
			if (!document.hidden) {
				refresh();
			}
		});
	};

	// The script is loaded in the head, the categories are in the body.
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
