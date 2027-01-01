/**
 * Kunena Component
 * @package Kunena.Template.Aurelia
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link https://www.kunena.org
 **/

(function () {
	'use strict';

	const byId = (id) => document.getElementById(id);

	// The text which "Go to editor" of the quick reply copies, in the storage of the browser. A browser which blocks the data of
	// the site throws at every access: the editor was not set up then, its submit button stayed disabled and nothing could be posted.
	const storage = (method, value) => {
		try {
			return method === 'setItem' ? localStorage.setItem('copyKunenaeditor', value) : localStorage[method]('copyKunenaeditor');
		} catch (e) {
			return null;
		}
	};

	// An option of the page which holds JSON (a text), or null.
	const jsonOption = (name) => {
		const value = Joomla.getOptions(name);

		if (value === undefined || value === null) {
			return null;
		}

		try {
			return typeof value === 'string' ? JSON.parse(value) : value;
		} catch {
			return null;
		}
	};

	const hasCkeditor = () => Joomla.getOptions('com_kunena.ckeditor_config') !== undefined;
	const messageEditor = () => window.KunenaEditor?.get('message');

	// The text of the message in either editor: the template of a category was only for CKEditor.
	const sceditorOfMessage = () => (window.sceditor && byId('message') ? sceditor.instance(byId('message')) : null);
	const messageText = () => (hasCkeditor() ? messageEditor()?.getData() : sceditorOfMessage()?.val()) ?? '';
	const setMessageText = (text) => (hasCkeditor() ? messageEditor()?.setData(text) : sceditorOfMessage()?.val(text));

	// A POST of form fields, answered with JSON.
	const postJson = async (url, fields) => {
		const response = await fetch(url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { Accept: 'application/json' },
			body: new URLSearchParams(fields)
		});

		// An error is JSON too: its fields became the topic icons of the form.
		if (!response.ok) {
			throw new Error(String(response.status));
		}

		return response.json();
	};

	// The users which can be mentioned: a promise of the list (the editor asks for it while @name is typed).
	const dataFeed = async (query) => {
		let url = Joomla.getOptions('com_kunena.kunena_url_topic_get_mentions');

		// A new topic has no users yet: the users are searched with the typed text, for the category.
		if (Joomla.getOptions('com_kunena.mentions_search')) {
			const catid = byId('postcatid')?.value || byId('poll_catid')?.value || '';

			url += '&catid=' + encodeURIComponent(catid) + '&q=' + encodeURIComponent(query || '');
		}

		try {
			const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
			let users = await response.json();

			// The server sends the list as a JSON text inside the JSON.
			if (typeof users === 'string') {
				users = JSON.parse(users);
			}

			const text = String(query || '').toLowerCase();
			// The users of a new topic were searched by the server, which finds José for "jose" too.
			const searched = Joomla.getOptions('com_kunena.mentions_search');

			return (Array.isArray(users) ? users : [])
				.filter((user) => searched || String(user.username || '').toLowerCase().includes(text))
				.slice(0, 10);
		} catch (error) {
			console.error('Request Failed: ' + error);

			return [];
		}
	};

	// The topic icons of a category, the same markup as the layout of the form. The chosen icon stays chosen when the icons of
	// the new category have it.
	const showTopicIcons = (icons) => {
		const checked = document.querySelector('input[name="topic_emoticon"]:checked')?.value;
		const icontype = Joomla.getOptions('com_kunena.kunena_topicicontype');
		const iconLabels = Joomla.getOptions('com_kunena.topicIconLabels');
		const list = document.createElement('div');

		list.id = 'iconset_topicList';
		byId('iconset_topicList')?.remove();
		byId('iconset_inject')?.append(list);

		Object.values(icons || {}).forEach((value, index) => {
			const id = 'radio' + value.id;
			const input = document.createElement('input');
			const label = document.createElement('label');
			const empty = document.createElement('label');

			input.type = 'radio';
			input.id = id;
			input.name = 'topic_emoticon';
			input.value = value.id;

			// Without the names under the icons a screen reader had a row of buttons without a name.
			if (value.label) {
				input.setAttribute('aria-label', value.label);
			}

			label.className = 'radio inline';
			label.htmlFor = id;
			empty.htmlFor = id;

			if (icontype === 'svg') {
				// The SVG of the icon set of the forum.
				const svg = document.createElement('template');

				svg.innerHTML = String(value.svg || '').trim();
				label.append(svg.content);
			} else if (icontype === 'fa') {
				const i = document.createElement('i');

				i.className = 'fa fa-' + value.fa + ' glyphicon-topic fa-2x';
				label.append(i);
			} else {
				const img = document.createElement('img');

				img.loading = 'lazy';
				img.src = value.path;
				img.alt = value.name;
				img.style.border = '0';
				label.append(img);
			}

			if (iconLabels) {
				const span = document.createElement('span');

				span.className = 'd-block small text-center';
				span.textContent = value.label;
				label.append(span);
			}

			// A space between the icons, as between the lines of the layout
			if (index > 0) {
				list.append(document.createTextNode(' '));
			}

			list.append(empty, input, label);
		});

		const radios = [...list.querySelectorAll('input[name="topic_emoticon"]')];
		const chosen = radios.find((radio) => radio.value === checked) || radios[0];

		if (chosen) {
			chosen.checked = true;
		}
	};

	const init = () => {
		const submitButton = byId('form_submit_button');
		const pollcategoriesid = jsonOption('com_kunena.pollcategoriesid');
		const pollexist = byId('poll_exist_edit');
		// The poll of the edited topic may not be edited: the button only shows it, the save checks it again
		const pollEditRefused = Joomla.getOptions('com_kunena.pollEditRefused');
		// The categories in which a message is anonymous by default
		const arrayanynomousbox = jsonOption('com_kunena.arrayanynomousbox');
		const templateModal = byId('modal_confirm_template_category');
		// The template text of the category which was chosen last
		let categoryTemplate = '';
		// The number of the last choice of a category: a late answer for an older one is not used
		let lastChoice = 0;
		// What the member chose in the box of the anonymous post (null: nothing yet): every category which allows it keeps the choice, also after
		// one which does not allow it and cleared the box
		let anonymousChosen = null;

		byId('kanonymous')?.addEventListener('change', () => {
			anonymousChosen = byId('kanonymous').checked;
		});

		/* "Recover the form" of the template: what is written in the form is kept in the browser until it is sent (form-recover.js) */
		if (window.KunenaFormRecover !== undefined) {
			const shownCategory = byId('postcatid')?.value;

			window.KunenaFormRecover.protect(byId('postform'), { timeout: 5 });

			// The category which came back is not the one of the page: its icons, and the box of the anonymous posts only where it has one
			// (a member ticked it and posted with his name). Not the event of the field: that asks about the template text, and resets the box.
			const catid = byId('postcatid')?.value;

			if (catid !== shownCategory) {
				const anonymous = byId('kanonymous-section') ?? byId('kanynomous-check');
				const iconsUrl = byId('kurl_topicons_request')?.value;

				if (anonymous && arrayanynomousbox) {
					anonymous.hidden = arrayanynomousbox[catid] === undefined;

					if (anonymous.hidden && byId('kanonymous')) {
						byId('kanonymous').checked = false;
					}
				}

				if (iconsUrl) {
					postJson(iconsUrl, { catid }).then((icons) => {
						if (lastChoice === 0) {
							showTopicIcons(icons);
						}
					}).catch(() => {});
				}
			}
		}

		submitButton?.addEventListener('click', () => {
			byId('subject')?.setAttribute('required', 'required');
			byId('editor')?.setAttribute('required', 'required');
			storage('removeItem');
		});

		// The question about the template text of the category: a native <dialog> (dialog.js).
		const showTemplateModal = (shown) => {
			if (!(templateModal instanceof HTMLDialogElement)) {
				return;
			}

			if (shown && !templateModal.open) {
				templateModal.showModal();
			} else if (!shown && templateModal.open) {
				templateModal.close();
			}
		};

		byId('postcatid')?.addEventListener('change', async (e) => {
			const catid = e.target.value;
			const choice = ++lastChoice;

			// The poll button: only in a category with polls, and not when the poll cannot be changed any more.
			if (hasCkeditor()) {
				let polls;

				if (pollEditRefused !== undefined) {
					polls = false;
				} else if (pollcategoriesid && !pollexist) {
					polls = pollcategoriesid[catid] !== undefined;
				} else {
					polls = !!pollexist;
				}

				messageEditor()?.setCommandEnabled('polls', polls);
			}

			// With its title; an override of the form from before has the box alone.
			const anonymous = byId('kanonymous-section') ?? byId('kanynomous-check');

			if (anonymous && arrayanynomousbox) {
				const shown = arrayanynomousbox[catid] !== undefined;

				anonymous.hidden = !shown;

				// Checked where the category makes the messages anonymous by default (postAnonymous), as when the form is opened
				// in it: a category which only allows them checked the box too.
				// Not over the choice of the member: his post was made under his own name without a word.
				if (byId('kanonymous')) {
					byId('kanonymous').checked = shown && anonymousChosen !== null ? anonymousChosen : Number(arrayanynomousbox[catid]) === 1;
				}
			}

			// Load topic icons by ajax request
			const iconsUrl = byId('kurl_topicons_request')?.value;

			if (iconsUrl) {
				postJson(iconsUrl, { catid }).then((icons) => {
					if (choice === lastChoice) {
						showTopicIcons(icons);
					}
				}).catch(() => {});
			}

			// The template text of the category: into an empty editor, or after the question when the editor has a text
			const templateUrl = byId('kurl_category_template_text')?.value;

			if (!templateUrl || (!hasCkeditor() && !sceditorOfMessage())) {
				return;
			}

			try {
				const answer = await postJson(templateUrl, { catid });

				if (choice !== lastChoice) {
					return;
				}

				categoryTemplate = typeof answer?.data === 'string' ? answer.data : '';
			} catch {
				return;
			}

			if (categoryTemplate === '') {
				return;
			}

			if (messageText().length > 1) {
				showTemplateModal(true);
			} else {
				setMessageText(categoryTemplate);
			}
		});

		byId('modal_confirm_erase')?.addEventListener('click', () => {
			showTemplateModal(false);
			setMessageText(categoryTemplate);
		});

		byId('modal_confirm_erase_keep_old')?.addEventListener('click', () => {
			showTemplateModal(false);

			setMessageText(categoryTemplate + ' ' + messageText());
		});

		byId('gotoeditor')?.addEventListener('click', () => {
			storage('setItem', byId('editor')?.value ?? '');

			// The text goes to the other form: kept for this one too, it was in the quick reply again after it was posted.
			const form = byId('editor')?.form;

			if (form) {
				window.KunenaFormRecover?.release(form);
			}
		});

		if (!hasCkeditor() || !window.KunenaEditor) {
			return;
		}

		// The submit button: enabled when one of the editors has a text.
		const updateSubmit = () => {
			const length = ['message', 'message_private'].reduce((total, id) => {
				const instance = window.KunenaEditor.get(id);

				return total + (instance ? instance.getData().length : 0);
			}, 0);

			// A private file is a message too (TopicController::post()): the form could not be sent without a text. Only while it is in the list
			// of the files: an edit without anything deletes the message.
			const privateFile = (byId('attachment_private')?.value ?? '').split(',').some((id) => id !== '' && byId('kattach-' + id));

			if (submitButton) {
				// Not while a file is on its way (upload.main.js enables it then).
				submitButton.disabled = (length === 0 && !privateFile) || submitButton.dataset.kunenaUploading === '1';
			}
		};

		// The poll button: only in a category with polls, and not when the poll cannot be changed any more.
		const updatePollButton = (instance) => {
			if (pollEditRefused !== undefined) {
				instance.setCommandEnabled('polls', false);

				// From the toolbar, not from the page: a button in the "more" menu of a phone is not in the page until the menu is opened.
				const button = [...instance.editor.ui.view.toolbar.items].find((view) => view.kunenaName === 'polls')?.element;

				button?.setAttribute('title', pollEditRefused);
				button?.setAttribute('aria-describedby', 'poll-edit-refused');
			} else if (pollcategoriesid && !pollexist) {
				// The category which is chosen in the form: "New topic" of the index has none in its address, and the button stayed off
				// for the category which the form had chosen.
				instance.setCommandEnabled('polls', pollcategoriesid[byId('postcatid')?.value || byId('kcategory_poll')?.value] !== undefined);
			} else {
				instance.setCommandEnabled('polls', !!pollexist);
			}
		};

		// A text which was copied from the quick reply to the full editor.
		const restoreCopy = (instance) => {
			const copy = storage('getItem');

			const text = copy ? instance.getData() : '';

			// Not into a post which is edited: a text which was left behind (the editor did not open) replaced its text. In a new message behind
			// the text which is there (an older one which form-recover.js put back).
			if (copy && (text === '' || (!byId('kmessageid') && !text.includes(copy)))) {
				instance.setData(text === '' ? copy : text + '\n\n' + copy);
				// It is kept nowhere else: leaving the form asks first (leavewarning.js).
				byId('message')?.form?.setAttribute('data-kunena-unsent', '1');
			}

			storage('removeItem');
		};

		window.KunenaEditor.create('message', { mentions: dataFeed }).then((instance) => {
			restoreCopy(instance);
			updatePollButton(instance);
			updateSubmit();
			instance.on('change', updateSubmit);
		});

		if (byId('message_private')) {
			// The text of the quick reply goes into the message only: the private part (its own tab) took it when it was ready first.
			window.KunenaEditor.create('message_private').then((instance) => {
				instance.setCommandEnabled('polls', false);
				updateSubmit();
				instance.on('change', updateSubmit);
			});
		}
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
