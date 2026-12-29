/**
 * Kunena Component
 *
 * Reloads the list of topics (recent topics, unread, no replies, my topics, ...) in the background and makes the
 * rows blink when there is a new topic or a topic got a new message.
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
		const options = (window.Joomla && Joomla.getOptions) ? Joomla.getOptions('com_kunena.topiclist') : null;
		const list = document.querySelector('tbody.topic-list');

		if (!options || !list) {
			return;
		}

		const interval = Math.max(10, parseInt(options.interval, 10) || 30) * 1000;
		let busy = false;

		// The blink is made here, so the template does not need a rebuilt stylesheet.
		const style = document.createElement('style');
		style.textContent = '@keyframes kunena-topic-blink{0%,100%{background-color:transparent}50%{background-color:rgba(255,193,7,.45)}}'
			+ '.kunena-topic-blink > *{animation:kunena-topic-blink 1s ease-in-out 5}'
			+ '@media (prefers-reduced-motion:reduce){.kunena-topic-blink > *{animation:none;background-color:rgba(255,193,7,.25)}}';
		document.head.appendChild(style);

		const text = (row) => row.textContent.replace(/\s+/g, ' ').trim();

		const topicRows = (body) => {
			const rows = new Map();

			body.querySelectorAll('tr[data-topic-id]').forEach((row) => rows.set(row.dataset.topicId, row));

			return rows;
		};

		// Do not replace the list while somebody is using it.
		const inUse = () => {
			const form = document.getElementById('ktopicsform');
			const bar = document.getElementById('ktopicsfilter');
			const typing = /^(INPUT|SELECT|TEXTAREA)$/.test(document.activeElement.tagName);

			return !!(form && (form.querySelector('input.kcheck:checked, input[type=checkbox]:checked:not(.kcheckall)')
				|| form.contains(document.activeElement) && typing))
				|| !!(bar && bar.contains(document.activeElement) && typing);
		};

		// The number of topics with unread posts in the title, of the list which was loaded.
		const replaceUnread = (doc) => {
			const unread = document.querySelector('[data-ktopics-unread]');
			const freshUnread = doc.querySelector('[data-ktopics-unread]');

			if (unread && freshUnread) {
				unread.textContent = freshUnread.textContent;
				unread.hidden = freshUnread.hidden;
			}
		};

		// The boxes and the actions of a moderator are made with the page, for the topics which it has: a list with them does not fit into a
		// page without them (boxes, and nothing to do with them), nor the other way round. A list without topics never has them and fits
		// into every page: a filter without results loaded the whole page (the text being typed was cut off), and a list whose last topic
		// was gone kept showing it.
		const sameActions = (doc) => !doc.querySelector('tbody.topic-list tr[data-topic-id]')
			|| !doc.querySelector('#ktopicsform input.kcheckall') === !document.querySelector('#ktopicsform input.kcheckall');

		let loadNumber = 0;
		// The address of the list which is shown, without its #part.
		const addressOf = (url) => new URL(url, window.location.href).href.split('#')[0];
		let shownAddress = addressOf(window.location.href);

		const refresh = async () => {
			if (busy || document.hidden || inUse()) {
				return;
			}

			busy = true;

			// The number of the load when this one was asked: a newer one may start during the await below.
			// noinspection UnnecessaryLocalVariableJS
			const asked = loadNumber;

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
				const fresh = doc.querySelector('tbody.topic-list');

				if (!fresh || inUse() || asked !== loadNumber) {
					return;
				}

				if (!sameActions(doc)) {
					// The first topics of an empty list, with boxes: the page has no actions for them, so it is loaded again (it stayed
					// empty, whatever was posted).
					if (!topicRows(list).size) {
						window.location.reload();
					}

					return;
				}

				replaceUnread(doc);

				const before = topicRows(list);
				const after = topicRows(fresh);
				const changed = [];
				let sameOrder = before.size === after.size;

				const oldIds = [...before.keys()];
				let index = 0;

				after.forEach((row, id) => {
					const old = before.get(id);

					if (!old || old.dataset.lastPost !== row.dataset.lastPost) {
						changed.push(id);
					}

					if (oldIds[index++] !== id) {
						sameOrder = false;
					}
				});

				if (!changed.length && sameOrder) {
					// No new topic or message: only refresh the rows whose relative times (like "2 minutes ago") moved on.
					after.forEach((row, id) => {
						const old = before.get(id);

						if (text(old) !== text(row)) {
							const replacement = document.importNode(row, true);

							const focus = focusOf(old);

							removeTooltips(old);
							old.replaceWith(replacement);
							focusAgain(replacement, focus);
							addTooltips(replacement);
						}
					});

					return;
				}

				const focused = [...before].map(([id, row]) => [id, focusOf(row)]).find(([, focus]) => focus);

				removeTooltips(list);
				list.replaceChildren(...[...fresh.childNodes].map((node) => document.importNode(node, true)));

				if (focused) {
					focusAgain(topicRows(list).get(focused[0]), focused[1]);
				}

				addTooltips(list);

				changed.forEach((id) => {
					const row = list.querySelector('tr[data-topic-id="' + id + '"]');

					if (row) {
						row.classList.add('kunena-topic-blink');
					}
				});
			} catch (e) {
				// The next time may work: nothing to tell the visitor.
			} finally {
				// A filter which was chosen meanwhile is still on its way: the next refresh put the whole list in the place of the filtered one.
				if (asked === loadNumber) {
					busy = false;
				}
			}
		};

		// The filter bar: category, status, subject and author. The server does the filtering, the page only asks for the
		// list again with the filters in the address (so a filtered list can be shared or reloaded).
		const filterForm = document.getElementById('ktopicsfilter');

		const replaceList = (doc) => {
			const fresh = doc.querySelector('tbody.topic-list');

			if (!fresh || !sameActions(doc)) {
				return false;
			}

			removeTooltips(list);
			list.replaceChildren(...[...fresh.childNodes].map((node) => document.importNode(node, true)));
			addTooltips(list);

			// The new rows are not ticked: the box of all of them stayed ticked, and the next click on it ticked nothing.
			document.querySelectorAll('#ktopicsform input.kcheckall').forEach((box) => {
				box.checked = false;
			});

			// The pagination (above and under the list) and the number of topics.
			const pagination = document.querySelectorAll('[data-ktopics-pagination]');

			doc.querySelectorAll('[data-ktopics-pagination]').forEach((block, index) => {
				if (pagination[index]) {
					pagination[index].replaceChildren(...[...block.childNodes].map((node) => document.importNode(node, true)));
				}
			});

			const count = document.querySelector('[data-ktopics-count]');
			const freshCount = doc.querySelector('[data-ktopics-count]');

			if (count && freshCount) {
				count.textContent = freshCount.textContent;
			}

			replaceUnread(doc);

			return true;
		};

		const load = async (url, push) => {
			const number = ++loadNumber;

			busy = true;
			list.style.opacity = '.5';

			try {
				const response = await fetch(url, {
					credentials: 'same-origin',
					headers: {'X-Requested-With': 'XMLHttpRequest'},
				});
				const html = response.ok ? await response.text() : '';

				if (number !== loadNumber) {
					// A newer filter was asked for meanwhile (also while the text of this answer was on its way).
					return;
				}

				if (!response.ok || !replaceList(new DOMParser().parseFromString(html, 'text/html'))) {
					// Let the browser show what is wrong.
					window.location.href = url;

					return;
				}

				// The form of the period sends its choice to the address of the page: the filters of the list which is shown go along. They
				// were lost, it still had the address with which the page was opened. Another period starts with its first page.
				const action = new URL(url, window.location.href);

				['start', 'limitstart'].forEach((key) => action.searchParams.delete(key));
				document.querySelectorAll('form[name="timeselect"]').forEach((form) => form.setAttribute('action', action.toString()));

				if (push) {
					window.history.pushState({}, '', url);
					shownAddress = addressOf(url);
				}

				return true;
			} catch (e) {
				// An older filter which fails does not matter: the newer one is on its way.
				if (number === loadNumber) {
					window.location.href = url;
				}
			} finally {
				if (number === loadNumber) {
					list.style.opacity = '';
					busy = false;
				}
			}
		};

		// Another page is read from its start: the reader stayed at the end of the list, and the focus was lost with the link.
		const toStart = () => {
			const head = document.querySelector('[data-ktopics-pagination]');

			head.setAttribute('tabindex', '-1');
			head.focus({preventScroll: true});
			head.scrollIntoView({block: 'nearest'});
		};

		if (filterForm) {
			const filterUrl = () => {
				const url = new URL(filterForm.action, window.location.href);

				url.search = '';

				new FormData(filterForm).forEach((value, key) => {
					value = String(value).trim();

					if (value !== '' && !(key === 'catid' && value === '0')) {
						url.searchParams.append(key, value);
					}
				});

				return url.toString();
			};

			let timer = null;

			filterForm.addEventListener('submit', (event) => {
				event.preventDefault();
				window.clearTimeout(timer);
				load(filterUrl(), true);
			});

			filterForm.addEventListener('change', (event) => {
				if (event.target.tagName === 'SELECT') {
					// This load has the text which is waiting too.
					window.clearTimeout(timer);
					load(filterUrl(), true);
				}
			});

			filterForm.addEventListener('input', (event) => {
				if (event.target.tagName === 'INPUT') {
					window.clearTimeout(timer);
					timer = window.setTimeout(() => load(filterUrl(), true), 400);
				}
			});

			filterForm.querySelector('[data-ktopics-reset]')?.addEventListener('click', (event) => {
				event.preventDefault();
				window.clearTimeout(timer);
				filterForm.reset();
				filterForm.querySelectorAll('input[type=search]').forEach((input) => {
					input.value = '';
				});
				filterForm.querySelectorAll('select').forEach((select) => {
					// A select with a default (the language of the page) goes back to it, the others to their first option.
					select.value = select.dataset.default || select.options[0].value;
				});
				load(event.currentTarget.href, true);
			});

			// The pages of a filtered list.
			document.addEventListener('click', (event) => {
				const link = event.target.closest('[data-ktopics-pagination] a[href]');

				if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey && link.getAttribute('href').charAt(0) !== '#') {
					event.preventDefault();
					load(link.href, true).then((shown) => shown && toStart());
				}
			});

			// Back and forward: show the list of that address and the filters in the bar.
			window.addEventListener('popstate', () => {
				// A link to a place of the page (the arrow to the bottom) is no other list: it was loaded again, and the topics which
				// a moderator had ticked were not any more.
				if (addressOf(window.location.href) === shownAddress) {
					return;
				}

				shownAddress = addressOf(window.location.href);
				window.clearTimeout(timer);

				const params = new URL(window.location.href).searchParams;

				filterForm.querySelectorAll('[name]').forEach((field) => {
					field.value = params.get(field.name) || (field.tagName === 'SELECT' ? (field.dataset.default || field.options[0].value) : '');
				});

				load(window.location.href, false);
			});
		}

		window.setInterval(refresh, interval);
		document.addEventListener('visibilitychange', () => {
			if (!document.hidden) {
				refresh();
			}
		});
	};

	// The script is loaded in the head, the list is in the body.
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
