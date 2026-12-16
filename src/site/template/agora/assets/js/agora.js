/**
 * Kunena Component
 * @package Kunena.Template.Agora
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link https://www.kunena.org
 **/

"use strict";

document.addEventListener("DOMContentLoaded", function () {
	const forum = document.getElementById("kunena");

	if (!forum || !forum.classList.contains("agora")) {
		return;
	}

	/* The text of SCEditor is in a frame with its own style sheet (dark text on white): it gets the colours of the forum. CKEditor 5
	 * edits in the page and takes them from editor.scss. */
	const frames = ".sceditor-container iframe";

	const paintEditors = function () {
		const colors = getComputedStyle(forum);
		const text = colors.getPropertyValue("--agora-text").trim();
		const link = colors.getPropertyValue("--agora-link").trim();
		const surface = colors.getPropertyValue("--agora-surface").trim();

		forum.querySelectorAll(frames).forEach(function (frame) {
			const doc = frame.contentDocument;

			if (!doc || !doc.head) {
				return;
			}

			let style = doc.getElementById("agora-editor-colors");

			if (!style) {
				style = doc.createElement("style");
				style.id = "agora-editor-colors";
				doc.head.appendChild(style);
			}

			style.textContent = "html, body { color: " + text + "; background: " + surface + "; }"
				+ " p, table, code::before { color: " + text + "; }"
				+ " a { color: " + link + "; }"
				+ " blockquote, code, pre { color: inherit; background: rgba(127, 127, 127, 0.12); }";
		});
	};

	/* The editors are made after this script, and SCEditor writes the document of its frame after it put the frame in the page: the
	 * frames are painted when they appear, when they are loaded and a few times after. */
	const watchEditors = function () {
		forum.querySelectorAll(".sceditor-container iframe:not([data-agora-painted])").forEach(function (frame) {
			frame.setAttribute("data-agora-painted", "1");
			frame.addEventListener("load", paintEditors);
		});

		[0, 200, 800, 2000].forEach(function (delay) {
			setTimeout(paintEditors, delay);
		});
	};

	if (window.MutationObserver) {
		new MutationObserver(function (mutations) {
			const added = mutations.some(function (mutation) {
				return Array.prototype.some.call(mutation.addedNodes, function (node) {
					return node.nodeType === 1 && (node.matches("iframe, .sceditor-container") || node.querySelector("iframe"));
				});
			});

			if (added) {
				watchEditors();
			}
		}).observe(forum, { childList: true, subtree: true });
	}

	window.addEventListener("load", watchEditors);

	/* The tab bar of the small screens (navigation.scss) folds to its first tab when the page scrolls down, and opens again when
	 * it scrolls up, near the top of the page, or when the keyboard goes into it. Not while the menu of the user (or the one of a
	 * guest's tab, a popover) is open. */
	const tabbar = forum.querySelector(".agora-tabbar");

	if (tabbar) {
		const userMenu = forum.querySelector(".agora-navbar-end .klogout");
		const account = forum.querySelector(".agora-tabbar-account");
		const small = window.matchMedia("(max-width: 991.98px)");
		let lastY = window.scrollY;
		let ticking = false;

		const fold = function (folded) {
			tabbar.classList.toggle("is-folded", folded);

			if (userMenu) {
				userMenu.classList.toggle("is-folded", folded);
			}
		};

		const onScroll = function () {
			ticking = false;

			const y = window.scrollY;
			const delta = y - lastY;

			if (!small.matches || Math.abs(delta) < 8) {
				return;
			}

			lastY = y;

			if (y < 80 || delta < 0) {
				fold(false);
			} else if (!(userMenu && userMenu.querySelector(".dropdown-toggle.show")) && !(account && account.matches(":popover-open"))) {
				fold(true);
			}
		};

		window.addEventListener("scroll", function () {
			if (!ticking) {
				ticking = true;
				window.requestAnimationFrame(onScroll);
			}
		}, { passive: true });

		tabbar.addEventListener("focusin", function () {
			fold(false);
		});
	}

	/* The colour scheme auto of the options follows the site template around the forum (window.kunenaAgoraTheme() of the script in
	 * #kunena: the data-bs-theme of the page, else its background): the forum (the scheme of Bootstrap, data-bs-theme, of #kunena)
	 * and the pop-ups which Bootstrap puts at the end of the page get the light or the dark colours, also when the site template
	 * changes them (data-bs-theme of html or body, or its own colours after a change of the colours of the device). */
	if (forum.dataset.agoraScheme !== "auto" || typeof window.kunenaAgoraTheme !== "function") {
		return;
	}

	const apply = function () {
		const theme = window.kunenaAgoraTheme(forum);

		forum.setAttribute("data-bs-theme", theme);

		document.querySelectorAll("body > .tooltip, body > .popover, body > .modal").forEach(function (el) {
			el.setAttribute("data-bs-theme", theme);
		});

		paintEditors();
	};

	/* After the handlers of the site template, which can follow the device too. */
	window.matchMedia("(prefers-color-scheme: dark)").addEventListener("change", function () {
		setTimeout(apply, 0);
	});

	if (window.MutationObserver) {
		const observer = new MutationObserver(apply);

		[document.documentElement, document.body].forEach(function (el) {
			observer.observe(el, { attributes: true, attributeFilter: ["data-bs-theme"] });
		});
	}

	apply();
});
