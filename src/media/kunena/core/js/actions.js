/**
 * Kunena Component
 * @package Kunena.Media
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link https://www.kunena.org
 *
 * What the buttons, links and fields of the forum and of its backend do, by their attributes. They had a script in an attribute
 * (onclick="..."), which a Content Security Policy without 'unsafe-inline' stops.
 *
 * - data-kunena-confirm="question" (a button, a link or a form): asks first; nothing happens when the answer is no.
 * - data-kunena-confirm-for="delete purge" data-kunena-confirm-text="question" (the select with the tasks of a list): its form
 *   asks first when one of these tasks is chosen.
 * - data-kunena-back: the page before this one.
 * - data-kunena-task="task": sends the form adminForm with this task.
 * - data-kunena-item="cb3" data-kunena-item-task="publish": sends the task for this row of a list.
 * - data-kunena-check-all: checks or unchecks all the rows; data-kunena-checked: a row which is counted as checked.
 * - data-kunena-submit (a select): a choice sends its form.
 * - data-kunena-sort="column" data-kunena-direction="asc" data-kunena-form="id": sorts the list of this form.
 * - data-kunena-start="20" data-kunena-start-field="limitstart": another page of a list of the backend.
 * - data-kunena-focus="name" (a form): its field with this name gets the focus when the page is shown.
 */
(() => {
	'use strict';

	// The submit() of the form itself: a button with the name "submit" hides it.
	const send = (form) => HTMLFormElement.prototype.submit.call(form);

	// In the capture phase: the question comes before the other scripts which listen to the click or the submit, as that of an
	// onclick did.
	const listen = (type, callback) => document.addEventListener(type, callback, true);

	/** The page before this one. In a tab of its own there is none, and nothing happened: the page which opened it, or the site. */
	const back = () => {
		if (window.history.length !== 1) {
			window.history.back();

			return;
		}

		const from = document.referrer;

		window.location.href = from && new URL(from).origin === window.location.origin ? from : (window.Joomla?.getOptions?.('system.paths')?.rootFull ?? '/');
	};

	/** The answer to the question of an element; without a question it is yes. */
	const confirmed = (element, event, question = element?.dataset.kunenaConfirm) => {
		if (!element || window.confirm(question)) {
			return true;
		}

		event.preventDefault();

		return false;
	};

	listen('submit', (event) => {
		if (!confirmed(event.target.closest('form[data-kunena-confirm]'), event)) {
			return;
		}

		// The tasks of a list which delete for good: "Go" did it at once, for all the rows.
		const tasks = event.target.querySelector('select[data-kunena-confirm-for]');

		if (tasks?.dataset.kunenaConfirmFor.split(' ').includes(tasks.value)) {
			confirmed(tasks, event, tasks.dataset.kunenaConfirmText);
		}
	});

	listen('click', (event) => {
		const target = event.target.closest('a, button, input');

		if (!target || target.disabled || !confirmed(target.closest('[data-kunena-confirm]:not(form)'), event)) {
			return;
		}

		const data = target.dataset;

		if (data.kunenaBack !== undefined) {
			// A reset button still resets its form.
			if (target.matches('a')) {
				event.preventDefault();
			}

			back();
		} else if (data.kunenaTask) {
			event.preventDefault();
			Joomla.submitbutton(data.kunenaTask);
		} else if (data.kunenaItem) {
			event.preventDefault();
			Joomla.listItemTask(data.kunenaItem, data.kunenaItemTask);
		} else if (data.kunenaCheckAll !== undefined) {
			Joomla.checkAll(target);
		} else if (data.kunenaChecked !== undefined) {
			Joomla.isChecked(target.checked);
		} else if (data.kunenaSort) {
			const form = document.getElementById(data.kunenaForm);

			event.preventDefault();

			if (form) {
				form.querySelector('[name="filter_order"]').value = data.kunenaSort;
				form.querySelector('[name="filter_order_Dir"]').value = data.kunenaDirection;
				send(form);
			}
		} else if (data.kunenaStart !== undefined) {
			const form = document.querySelector('#adminForm, form[name="adminForm"]');

			event.preventDefault();
			form.querySelector(`[name="${data.kunenaStartField}"]`).value = data.kunenaStart;
			Joomla.submitform();
		}
	});

	listen('change', (event) => {
		if (event.target.matches('select[data-kunena-submit]') && event.target.form) {
			send(event.target.form);
		}
	});

	const start = () => {
		const form = document.querySelector('form[data-kunena-focus]');

		// Not when somebody is in a field already.
		if (form && (!document.activeElement || document.activeElement === document.body)) {
			form.querySelector(`[name="${form.dataset.kunenaFocus}"]`)?.focus();
		}
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
