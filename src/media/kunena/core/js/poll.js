/**
 * Kunena Component
 * @package Kunena.Media
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link https://www.kunena.org
 **/

// The poll of a topic: the buttons which show and hide its results, and the links which show all the voters or fewer of them.
(function () {
	'use strict';

	// The elements start hidden by the attribute "hidden" (by a style attribute in an older override of the layout): showing one takes
	// both away.
	const toggle = (element, shown) => {
		if (element) {
			element.hidden = !shown;
			element.style.display = shown ? '' : 'none';
		}
	};
	const show = (element) => toggle(element, true);
	const hide = (element) => toggle(element, false);
	const visible = (element) => Boolean(element) && element.getClientRects().length > 0;

	const init = () => {
		const results = document.getElementById('poll-results');
		const goResults = document.getElementById('kpoll_go_results');
		const hideResults = document.getElementById('kpoll_hide_results');

		// The results shown or hidden, with the one button which does the other (hiding them brings "View results" back).
		const showResults = (shown) => {
			(shown ? show : hide)(results);
			(shown ? show : hide)(hideResults);
			(shown ? hide : show)(goResults);
		};

		if (goResults) {
			goResults.addEventListener('click', () => {
				showResults(!visible(results));
				// The pressed button is gone: the keyboard goes on from the one in its place.
				hideResults?.focus();
			});
		}

		if (hideResults) {
			hideResults.addEventListener('click', () => {
				showResults(!visible(results));
				goResults?.focus();
			});
		}

		/* Under a poll: all the users who voted, or fewer of them. */
		document.querySelectorAll('.link-show-extra-users').forEach((link) => {
			link.addEventListener('click', (event) => {
				event.preventDefault();

				if (!link.classList.contains('link-show-more')) {
					hide(document.getElementById('kpoll-moreusers-span'));
					show(document.getElementById('kpoll-moreusers'));
				} else {
					hide(document.getElementById('kpoll-moreusers'));
					show(document.getElementById('kpoll-moreusers-span'));
					show(document.getElementById('kpoll-lessusers'));
				}

				hide(link);
			});
		});
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
