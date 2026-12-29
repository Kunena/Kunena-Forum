/**
 * Kunena Component
 * @package Kunena.Media
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link https://www.kunena.org
 **/

/*
 * The forum jump has only "Forum top" and the chosen category in the page: its other options (the sections and the categories
 * which the user may read) are loaded when the list comes near the screen, or when it gets the focus or the pointer first.
 */
(function () {
	'use strict';

	const load = (select) => {
		if (select.dataset.kunenaJumpLoaded) {
			return;
		}

		select.dataset.kunenaJumpLoaded = '1';

		fetch(select.dataset.kunenaJump, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
			.then((response) => (response.ok ? response.json() : Promise.reject(new Error(String(response.status)))))
			.then((options) => {
				if (!Array.isArray(options) || !options.length) {
					return;
				}

				// "Forum top" stays (its text is in the language of the page), the categories come after it.
				const chosen = select.value;
				const fragment = document.createDocumentFragment();

				fragment.append(select.options[0]);

				options.forEach(([value, text, disabled]) => {
					const option = new Option(text, value, false, String(value) === chosen);
					option.disabled = !!disabled;
					fragment.append(option);
				});

				select.replaceChildren(fragment);
				select.value = chosen;
			})
			.catch(() => {
				// The list keeps "Forum top" and the chosen category: "Go" still opens the index of the forum. It is asked again when the list is used.
				select.removeAttribute('data-kunena-jump-loaded');
			});
	};

	const start = () => {
		const lists = document.querySelectorAll('select[data-kunena-jump]');

		if (!lists.length) {
			return;
		}

		const observer = 'IntersectionObserver' in window
			? new IntersectionObserver((entries) => {
				entries.forEach((entry) => {
					if (entry.isIntersecting) {
						observer.unobserve(entry.target);
						load(entry.target);
					}
				});
			}, { rootMargin: '400px' })
			: null;

		lists.forEach((select) => {
			['focus', 'pointerenter', 'touchstart'].forEach((type) => select.addEventListener(type, () => load(select), { once: true, passive: true }));

			if (observer) {
				observer.observe(select);
			}
		});
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
