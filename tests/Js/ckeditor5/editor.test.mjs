/**
 * Our own parts of CKEditor 5 (editor/ckeditor5/src): the API for the scripts of the templates, the toolbar, the mentions
 * (kunena-editor.js) and the dialogs of the poll, the map, the video and the emoticons (dialogs.js).
 * Run: npm run test:js
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { Event } from '../support/dom.mjs';
import { openPage } from '../support/page.mjs';
import { ClassicEditor, usePage } from '../support/ckeditor.mjs';

// The modal of Bootstrap: shown at once, and gone at once after hide(); with Modal.fade it is gone when the test calls hidden().
const modals = new Map();
const Modal = {
	fade: false,
	getOrCreateInstance(element) {
		const modal = {
			shown: false,
			show() { modal.shown = true; },
			hide() { Modal.fade || modal.hidden(); },
			hidden() { element.dispatchEvent(new Event('hidden.bs.modal')); },
			dispose() { modals.delete(element); },
		};

		modals.set(element, modal);

		return modal;
	},
	getInstance: (element) => modals.get(element),
};

const open = (html = '', more = {}) => {
	const page = usePage(openPage(`<div id="kunena"><form id="postform"><textarea id="message" name="message"></textarea><div id="poll_options"></div>${html}</form></div>`, {
		globals: { bootstrap: { Modal } }, ...more,
	}));

	page.dialog = {
		ok: () => page.find('.modal-footer .btn-primary').click(),
		// A field by its label.
		field: (label) => page.byId(page.all('.modal-body label').find((one) => one.textContent === label).getAttribute('for')),
		isOpen: () => page.find('.modal') !== null,
	};

	return page;
};

// The first page: kunena-editor.js puts its API on the window when it is loaded.
open();
const { default: KunenaEditor, toolbar } = await import('../../../editor/ckeditor5/src/kunena-editor.js');
const { bbcodeToHtml } = await import('../../../editor/ckeditor5/src/bbcode.js');

// The cursor as in CKEditor: an insert moves the one of the model, the focus brings the one of the browser back (at the start here).
const moveCursor = (editor) => {
	const { model, editing: { view } } = editor;
	const { insertContent } = model;
	const { focus } = view;

	editor.cursor = 0;
	model.document.selection.getFirstPosition = () => editor.cursor;
	model.change = (callback) => callback({ createText: (text) => text, setSelection: (position) => { editor.cursor = position; } });
	model.insertContent = (...content) => {
		insertContent(...content);
		editor.cursor = editor.text.length;
	};
	view.focus = () => {
		focus();
		editor.cursor = 0;
	};
};

const start = async (message = '', { html = '', editor = {}, ...more } = {}) => {
	const page = open(html, more);

	page.byId('message').value = message;
	page.kunena = await KunenaEditor.create('message', editor);
	page.editor = ClassicEditor.created.at(-1);
	moveCursor(page.editor);

	return page;
};

/* ---- kunena-editor.js: the message ---- */

test('a message which is not changed is sent as it was written', async () => {
	const page = await start('[i][b]x[/b][/i]');

	page.editor.text = '[b][i]x[/i][/b]';
	page.byId('postform').requestSubmit();
	assert.equal(page.byId('message').value, '[i][b]x[/b][/i]');
	page.editor.write('[b][i]xy[/i][/b]');
	assert.equal(page.byId('message').value, '[b][i]xy[/i][/b]', 'the drafts read the textarea');
	page.editor.text = 'typed in the source';
	page.byId('postform').requestSubmit();
	assert.equal(page.byId('message').value, 'typed in the source');
});

test('Cancel brings the message of the page back, and the next submit sends that one', async () => {
	const page = await start('old');

	page.editor.write('new');
	page.byId('message').value = 'old';
	page.fire(page.byId('postform'), 'reset');
	await page.wait(0);
	assert.equal(page.editor.getData(), 'old');
	page.editor.text = 'rewritten by the editor';
	page.byId('postform').requestSubmit();
	assert.equal(page.byId('message').value, 'old');
});

test('the text of the source view is taken over before it is read', async () => {
	const page = await start('a');
	const source = page.editor.plugins.get('SourceEditing');

	page.kunena.getData();
	assert.equal(source.updates, 0);
	page.kunena.setSourceMode(1);
	assert.equal(page.kunena.isSourceMode(), true);
	page.kunena.getData();
	assert.equal(source.updates, 1);
});

/** The source view is open, with its text and its selection. */
const openSource = (page, text, start = text.length, end = start) => {
	const view = page.document.createElement('div');

	view.innerHTML = '<div class="ck-source-editing-area"><textarea></textarea></div>';

	const area = view.querySelector('textarea');

	Object.assign(area, {
		value: text, selectionStart: start, selectionEnd: end, inputs: 0,
		setSelectionRange(from, to) { Object.assign(this, { selectionStart: from, selectionEnd: to }); },
	});
	area.addEventListener('input', () => { area.inputs++; });
	page.window.Event = Event;
	page.editor.ui.view.element = view;
	page.kunena.setSourceMode(true);

	return area;
};

test('in the source view a text and a tag go into the text which is shown, at its cursor', async () => {
	const page = await start('hidden');
	let area = openSource(page, 'one two', 3);

	page.kunena.insertText(' [attachment=5]a.png[/attachment]');
	assert.equal(area.value, 'one [attachment=5]a.png[/attachment] two');
	assert.equal(area.selectionStart, 3 + ' [attachment=5]a.png[/attachment]'.length);
	assert.equal(area.inputs, 1, 'CKEditor hears of the change');
	assert.equal(page.editor.text, 'hidden', 'the hidden model is not written');

	area = openSource(page, 'one two', 4, 7);
	page.editor.button('hidetext').fire('execute');
	assert.equal(area.value, 'one [hide]two[/hide]');
	assert.deepEqual([area.selectionStart, area.selectionEnd], [10, 13], 'the same text is still selected');

	page.kunena.setData('new');
	assert.equal(area.value, 'new');
});

test('typing in the source view is a change of the message', async () => {
	const page = await start('');
	const area = openSource(page, '');
	let changes = 0;

	page.find('form').append(page.editor.ui.view.element);
	page.editor.plugins.get('SourceEditing').updateEditorData = () => {
		if (page.editor.text !== area.value) {
			page.editor.write(area.value);
		}
	};
	page.kunena.on('change', () => { changes++; });
	area.value = '[b]Hi[/b]';
	page.fire(area, 'input');
	await page.wait(1000);
	assert.equal(changes, 1);
	assert.equal(page.byId('message').value, '[b]Hi[/b]');
});

test('in the source view a text is removed from the text which is shown', async () => {
	const page = await start('hidden');
	const area = openSource(page, 'a[x]b[x]c', 5);

	assert.equal(page.kunena.removeText(/\[x]/), 2);
	assert.equal(area.value, 'abc');
	assert.equal(area.selectionStart, 2, 'the cursor stays behind the b');
	assert.equal(page.kunena.removeText(/\[y]/), 0);
	assert.equal(area.inputs, 1);
});

test('in the source view an emoticon goes into the text which is shown', async () => {
	const page = await start('hidden', { options: { 'com_kunena.ckeditor_emoticons': { ':)': 'smile.png' }, 'com_kunena.ckeditor_smiley_path': '/e/' } });
	const area = openSource(page, 'Hi ');

	page.editor.button('emoticons').fire('execute');
	page.find('.kunena-emoticons button').click();
	assert.equal(area.value, 'Hi :) ');
	assert.equal(page.editor.text, 'hidden');
});

test('files which are dropped on the text or pasted go to the uploads of the page', async () => {
	const page = await start();
	const got = [];
	const input = (files, data = {}) => page.editor.editing.view.document.fire('clipboardInput', { dataTransfer: { files, getData: (type) => data[type] ?? '' } }).stopped;

	assert.equal(input(['a.png']), false, 'no uploads on this page');
	page.window.KunenaUploader = { add: (files) => got.push(...files) > 0 };
	assert.equal(input(['b.png']), true);
	assert.equal(input(['c.png'], { 'text/html': '<img src="x">' }), false);
	assert.equal(input([]), false);
	assert.deepEqual(got, ['b.png']);
});

test('an image is resized in pixels, the only unit which [img size] has', async () => {
	const page = await start();

	assert.equal(page.editor.config.image.resizeUnit, 'px');
});

test('a script gets the editor at once, or when it is ready', async () => {
	const calls = [];
	const ready = (id) => KunenaEditor.ready(id, (editor) => calls.push([id, editor.textarea.id]));

	ready('later');
	ready('later');
	const page = await start();
	assert.deepEqual(calls, []);
	ready('message');
	assert.deepEqual(calls, [['message', 'message']]);
	page.find('form').append(Object.assign(page.document.createElement('textarea'), { id: 'later' }));
	await KunenaEditor.create(page.byId('later'));
	assert.equal(calls.length, 3);
	assert.equal(KunenaEditor.get('message'), page.kunena);
	assert.equal(KunenaEditor.get('none'), null);
});

test('a text is inserted, and a script hears of a change', async () => {
	const page = await start('a');
	const heard = [];

	page.kunena.on('change', (editor) => heard.push(editor.getData()));
	page.kunena.insertText(12);
	assert.deepEqual(heard, ['a12']);
	page.kunena.setData(null);
	assert.equal(page.editor.getData(), '');
});

/* ---- kunena-editor.js: the buttons ---- */

// The content of a selection stays as it is between the tags: ckeditor-wrap-source.cy.js, with the real editor.
test('a button of a tag writes both tags at the cursor, one of a service puts the bare text between them', async () => {
	const page = await start();

	page.editor.selected = 'https://example.org';
	page.editor.button('ebay').fire('execute');
	assert.equal(page.editor.getData(), '[ebay]https://example.org[/ebay]');

	page.editor.text = '';
	page.editor.focused = 0;
	page.editor.model.document.selection.isCollapsed = true;
	page.editor.selected = '';
	page.editor.model.document.selection.getFirstPosition = () => ({ getShiftedBy: (by) => page.editor.cursor + by });
	page.editor.button('hidetext').fire('execute');
	assert.equal(page.editor.getData(), '[hide][/hide]');
	assert.equal(page.editor.cursor, '[hide]'.length, 'the text which is typed next is hidden');
	assert.equal(page.editor.focused, 1);
	assert.equal(page.editor.button('hidetext').template.attributes['data-kunena-button'], 'hidetext');
});

test('the poll button and a command are switched off and on', async () => {
	const page = await start();

	page.kunena.setCommandEnabled('polls', false);
	assert.equal(page.editor.button('polls').isEnabled, false);
	page.kunena.setCommandEnabled('polls', true);
	assert.equal(page.editor.button('polls').isEnabled, true);
	page.kunena.setCommandEnabled('bold', false);
	assert.deepEqual([...page.editor.commands.get('bold').disabledBy], ['kunena']);
	page.kunena.setCommandEnabled('bold', true);
	assert.deepEqual([...page.editor.commands.get('bold').disabledBy], []);
});

test('the toolbar leaves the removed buttons out, with the names of both older editors', () => {
	const all = toolbar('').items;

	assert.deepEqual(all.filter((name) => !toolbar('Bold, JustifyRight,X_Social,unknown').items.includes(name)), ['bold', 'x']);
	assert.deepEqual(toolbar('JustifyRight').alignments, ['left', 'center', 'justify']);
	assert.ok(!toolbar('left,center,right,justify').items.includes('alignment'));
	assert.deepEqual(toolbar('unlink').items, all.filter((name) => name !== 'link'));
	assert.ok(toolbar('', ['map']).items.includes('map'));
});

test('the toolbar has no separator at an end or next to another', () => {
	const { items } = toolbar('undo,redo,textcolor,fontsize,link,image,source,spoiler,hidetext,confidential,ebay,instagram,x_social,soundcloud');

	assert.deepEqual(items, ['bold', 'italic', 'underline', 'strikethrough', 'subscript', 'superscript', '|', 'alignment', 'bulletedList', 'numberedList', 'blockQuote', 'codeBlock']);
});

test('the configuration of the site reaches the editor', async () => {
	const page = await start('', { options: { 'com_kunena.ckeditor_buttons_configuration': 'Bold', 'com_kunena.ckeditor_remove_buttons_url_image': true, 'com_kunena.ckeditor_language': 'nl' } });
	const { config } = page.editor;

	assert.deepEqual(['bold', 'link', 'insertImageViaUrl', 'italic', 'polls'].map((name) => config.toolbar.items.includes(name)), [false, false, false, true, true]);
	assert.equal(config.language, 'nl');
	assert.equal(config.mention, undefined);
	assert.equal(page.editor.data.processor.toView('[b]x[/b]'), bbcodeToHtml('[b]x[/b]', {}));
});

/** The toolbar of an editor which is created in a page of a phone, or of a wider screen. */
const toolbarOf = async (phone, options = {}) => {
	const asked = [];
	const matchMedia = (query) => {
		asked.push(query);

		return { matches: phone };
	};
	const page = await start('', { options, globals: { bootstrap: { Modal }, matchMedia } });

	assert.deepEqual(asked, ['(max-width: 767.98px)'], 'the width is read once for each editor');

	return page.editor.config.toolbar;
};
const isGap = (name) => name === '|' || name === '-';

test('on a wide screen all the buttons are shown, those of Kunena on a row of their own', async () => {
	const { items, shouldNotGroupWhenFull } = await toolbarOf(false);

	assert.equal(shouldNotGroupWhenFull, true);
	assert.equal(items.filter((name) => name === '-').length, 1);
	assert.equal(items[items.indexOf('-') + 1], 'spoiler');
	assert.equal(items[items.indexOf('-') - 1], 'insertImageViaUrl');
});

test('on a phone the toolbar is one row, with the same buttons in the same order', async () => {
	const wide = await toolbarOf(false);
	const { items, shouldNotGroupWhenFull } = await toolbarOf(true);

	assert.equal(shouldNotGroupWhenFull, false);
	assert.ok(!items.includes('-'));
	assert.deepEqual(items, wide.items.map((name) => (name === '-' ? '|' : name)));
});

test('each editor gets the toolbar of the width at which it is created', async () => {
	let phone = true;
	const page = await start('', { html: '<textarea id="second"></textarea>', globals: { bootstrap: { Modal }, matchMedia: () => ({ matches: phone }) } });

	phone = false;
	await KunenaEditor.create('second');

	const [first, second] = [page.editor, ClassicEditor.created.at(-1)].map((editor) => editor.config.toolbar);

	assert.deepEqual([first.shouldNotGroupWhenFull, first.items.includes('-')], [false, false]);
	assert.deepEqual([second.shouldNotGroupWhenFull, second.items.includes('-')], [true, true]);
});

test('the hidden buttons are hidden at both widths, without a loose separator', async () => {
	const hidden = { 'com_kunena.ckeditor_buttons_configuration': 'undo,redo,link,image,confidential,source' };

	for (const phone of [false, true]) {
		const { items } = await toolbarOf(phone, hidden);

		assert.deepEqual(items.filter((name) => ['undo', 'redo', 'link', 'insertImageViaUrl', 'confidential', 'sourceEditing'].includes(name)), []);
		assert.ok(items.includes('bold') && items.includes('polls'));
		assert.ok(!isGap(items[0]) && !isGap(items.at(-1)));
		assert.ok(!items.some((name, index) => isGap(name) && isGap(items[index + 1])));
	}
});

/* ---- kunena-editor.js: the mentions ---- */

test('a chosen user is written as a mention with the id', async () => {
	const page = await start('Hi ', { editor: { mentions: async (query) => [{ id: 12, username: query + 'na', avatar: '/a.png' }, { userid: 13, id: 1, username: 'Other' }] } });
	const [feed] = page.editor.config.mention.feeds;
	const [anna, other] = await feed.feed('An');
	const shown = feed.itemRenderer({ ...anna, username: '<b>Anna</b>' });

	assert.deepEqual([anna.id, anna.userid, other.userid], ['@Anna', 12, 13]);
	assert.equal(shown.textContent, ' <b>Anna</b>', 'a name is text');
	assert.equal(feed.itemRenderer(other).querySelector('img').getAttribute('src') ?? '', '');

	const event = page.editor.commands.get('mention').fire('execute', [{ mention: anna, range: 'here' }]);

	assert.equal(event.stopped, true);
	assert.equal(page.editor.getData(), 'Hi [mention userid=12]Anna[/mention] ');
	assert.equal(page.editor.insertedAt, 'here');
	assert.equal(page.editor.commands.get('mention').fire('execute', [{ mention: '@text' }]).stopped, false);
});

/* ---- dialogs.js ---- */

const poll = (page) => page.all('#poll_options input').map((input) => [input.name, input.value]);

test('poll: a new poll has two options at least, and its values are fields of the form', async () => {
	const page = await start();

	page.editor.button('polls').fire('execute');
	page.find('.btn-outline-primary').click();
	assert.equal(page.all('.kunena-poll-option').length, 2);
	page.find('.btn-outline-primary').click();
	assert.deepEqual(page.texts('.kunena-poll-options label'), ['Option 1', 'Option 2', 'Option 3']);
	page.all('.kunena-poll-options input[type="checkbox"]')[1].checked = true;
	page.find('.btn-outline-danger').click();
	assert.deepEqual(page.texts('.kunena-poll-options label'), ['Option 1', 'Option 2']);
	page.dialog.field('Title of the poll').value = 'Best "one"?';
	page.dialog.field('Vote until').value = '2030-05-01';
	page.all('.kunena-poll-option').forEach((input, index) => { input.value = `O${index}`; });
	page.dialog.ok();
	assert.equal(page.dialog.isOpen(), false);
	assert.deepEqual(poll(page), [['poll_title', 'Best "one"?'], ['poll_time_to_live', '2030-05-01'], ['polloptionsID[new1]', 'O0'], ['polloptionsID[new3]', 'O1']]);

	// The dialog is opened again: the same poll, and a new option gets a number of its own.
	page.editor.button('polls').fire('execute');
	page.find('.btn-outline-primary').click();
	page.dialog.ok();
	assert.deepEqual(poll(page).map(([name]) => name), ['poll_title', 'poll_time_to_live', 'polloptionsID[new1]', 'polloptionsID[new3]', 'polloptionsID[new4]']);
});

test('poll: the options of a saved poll keep their ids', async () => {
	const page = await start('', { html: `<input id="nb_options_allowed" value="3"><input id="ckeditor_dialog_polltitle" value="Old"><input id="ckeditor_dialog_polltimetolive" value="2030-05-01 23:59:59">
		<input class="ckeditor_dialog_polloption" name="polloption71" value="A"><input class="ckeditor_dialog_polloption" name="polloption72" value="B">` });

	page.editor.button('polls').fire('execute');
	assert.deepEqual([page.dialog.field('Title of the poll').value, page.dialog.field('Vote until').value], ['Old', '2030-05-01']);
	assert.equal(page.find('.btn-outline-primary').disabled, false);
	page.find('.btn-outline-primary').click();
	assert.equal(page.find('.btn-outline-primary').disabled, true, 'three options are allowed');
	page.dialog.ok();
	assert.deepEqual(poll(page).slice(2), [['polloptionsID[71]', 'A'], ['polloptionsID[72]', 'B'], ['polloptionsID[new1]', '']]);
});

test('poll: options without a title keep the dialog open, the poll of the topic would be removed', async () => {
	const page = await start('', { html: `<input id="ckeditor_dialog_polltitle" value="Old"><input class="ckeditor_dialog_polloption" name="polloption71" value="A">` });

	page.editor.button('polls').fire('execute');
	page.dialog.field('Title of the poll').value = ' ';
	page.dialog.ok();
	assert.equal(page.dialog.isOpen(), true);
	assert.deepEqual(poll(page), []);
	page.dialog.field('Title of the poll').value = 'New';
	page.dialog.ok();
	assert.deepEqual(poll(page).slice(0, 1), [['poll_title', 'New']]);
});

test('poll: options which were removed stay away when the dialog is opened again, and no end is an empty date', async () => {
	const page = await start('', { html: `<input id="ckeditor_dialog_polltitle" value="Old"><input id="ckeditor_dialog_polltimetolive" value="1000-01-01 00:00:00">
		<input class="ckeditor_dialog_polloption" name="polloption71" value="A">` });

	page.editor.button('polls').fire('execute');
	assert.equal(page.dialog.field('Vote until').value, '');
	page.find('.kunena-poll-options input[type="checkbox"]').checked = true;
	page.find('.btn-outline-danger').click();
	page.dialog.ok();
	assert.deepEqual(poll(page), [['poll_title', 'Old'], ['poll_time_to_live', '']]);
	page.editor.button('polls').fire('execute');
	assert.equal(page.all('.kunena-poll-option').length, 0);
});

test('poll: a dialog which is closed changes nothing', async () => {
	const page = await start();

	page.editor.button('polls').fire('execute');
	page.find('.btn-outline-primary').click();
	Modal.getInstance(page.find('.modal')).hide();
	assert.deepEqual(poll(page), []);
	assert.equal(page.dialog.isOpen(), false);
});

test('map: the place is needed, the zoom and the type go along', async () => {
	const page = await start();

	page.editor.button('map').fire('execute');
	page.dialog.ok();
	assert.equal(page.dialog.isOpen(), true);
	page.dialog.field('Address or place').value = ' Dam 1, Amsterdam ';
	page.dialog.field('Type of the map').value = 'SATELLITE';
	page.dialog.ok();
	assert.equal(page.editor.getData(), '[map type=SATELLITE zoom=10]Dam 1, Amsterdam[/map]');
});

test('video: an address, or a provider with the id', async () => {
	const page = await start();
	const video = (fields) => {
		page.editor.text = '';
		page.editor.button('video').fire('execute');
		Object.entries(fields).forEach(([label, value]) => { page.dialog.field(label).value = value; });
		page.dialog.ok();

		const result = page.dialog.isOpen() ? 'open' : page.editor.getData();

		page.find('.modal') && Modal.getInstance(page.find('.modal')).hide();

		return result;
	};

	assert.equal(video({}), 'open');
	assert.equal(video({ Provider: 'Vimeo' }), 'open');
	assert.equal(video({ 'Id of the video': '7' }), 'open');
	assert.equal(video({ 'Address of the video': ' https://example.org/v ' }), '[video]https://example.org/v[/video]');
	assert.equal(video({ Provider: 'Vimeo', 'Id of the video': ' 7 ', Width: '400' }), '[video type=Vimeo]7[/video]');
	assert.equal(video({ Provider: 'Vimeo', 'Id of the video': '7', Size: '50', Width: '400', Height: '300' }), '[video type=Vimeo size=50 width=400 height=300]7[/video]');
});

test('emoticons: the chosen one is written and the dialog closes', async () => {
	for (const emoticons of ['{":)":"smile.png","B)":"cool.png"}', { ':)': 'smile.png', 'B)': 'cool.png' }]) {
		const page = await start('Hi ', { options: { 'com_kunena.ckeditor_emoticons': emoticons, 'com_kunena.ckeditor_smiley_path': '/e/' } });

		page.editor.button('emoticons').fire('execute');
		assert.deepEqual(page.all('.kunena-emoticons img').map((image) => image.getAttribute('src')), ['/e/smile.png', '/e/cool.png']);
		assert.equal(page.find('.modal-footer .btn-primary'), null);
		page.all('.kunena-emoticons button')[1].click();
		assert.equal(page.editor.getData(), 'Hi B) ');
		assert.equal(page.dialog.isOpen(), false);
	}
});

test('emoticons: a space comes between a word and the code, which the forum shows as text otherwise', async () => {
	const options = { 'com_kunena.ckeditor_emoticons': { ':)': 'smile.png' }, 'com_kunena.ckeditor_smiley_path': '/e/' };

	for (const [text, result] of [['Hi', 'Hi :) '], ['Hi!', 'Hi!:) '], ['', ':) ']]) {
		const page = await start(text, { options });

		page.editor.model.document.selection.getFirstPosition = () => ({ textNode: { data: page.editor.text, startOffset: 0 }, offset: page.editor.text.length });
		page.editor.button('emoticons').fire('execute');
		page.find('.kunena-emoticons button').click();
		assert.equal(page.editor.getData(), result);
	}

	const page = await start('hidden', { options });
	const area = openSource(page, 'Hi there', 2);

	page.editor.button('emoticons').fire('execute');
	page.find('.kunena-emoticons button').click();
	assert.equal(area.value, 'Hi :)  there');
});

test('the emoticons, the map and the video: the editor gets the focus when the dialog is hidden, not before', async (t) => {
	const dialogs = {
		emoticons: [(page) => page.find('.kunena-emoticons button').click(), ':) '],
		map: [(page) => {
			page.dialog.field('Address or place').value = 'Amsterdam';
			page.dialog.ok();
		}, '[map type=HYBRID zoom=10]Amsterdam[/map]'],
		video: [(page) => {
			page.dialog.field('Address of the video').value = 'https://example.org/v';
			page.dialog.ok();
		}, '[video]https://example.org/v[/video]'],
	};

	Modal.fade = true;
	t.after(() => { Modal.fade = false; });

	for (const [name, [insert, inserted]] of Object.entries(dialogs)) {
		const page = await start('', { options: { 'com_kunena.ckeditor_emoticons': { ':)': 'smile.png' } } });

		page.editor.button(name).fire('execute');
		insert(page);
		assert.equal(page.editor.getData(), inserted);
		assert.equal(page.editor.focused, 0, `${name}: the dialog is still open`);
		Modal.getInstance(page.find('.modal')).hidden();
		assert.equal(page.dialog.isOpen(), false);
		assert.equal(page.editor.focused, 1, `${name}: the dialog is hidden`);
		assert.equal(page.editor.cursor, inserted.length, `${name}: the cursor is after the inserted text`);
	}
});

test('an image of the text itself can be moved, a pasted one of another page is taken out', async () => {
	const page = await start();
	const { editor } = page;
	const image = { is: () => true };
	const removed = [];
	const alerts = [];

	editor.id = 'e1';
	editor.editing.view.createRangeIn = () => ({ getItems: () => [image] });
	editor.editing.view.change = (callback) => callback({ remove: (item) => removed.push(item) });
	globalThis.window.alert = (message) => alerts.push(message);

	// The first listener of the pasted content is the one of the images.
	const [paste] = editor.plugins.get('ClipboardPipeline').listeners.inputTransformation;
	const data = (sourceEditorId) => ({ sourceEditorId, content: {}, dataTransfer: { getData: () => '<p><img src="a.png"></p>' } });

	paste({}, data('e1'));
	assert.deepEqual([removed.length, alerts.length], [0, 0]);
	paste({}, data(null));
	paste({}, data('e2'));
	assert.deepEqual([removed.length, alerts.length], [2, 2]);
});

test('an address stays as it was pasted: the forum makes the link, the player or the card of it', async () => {
	const { editor } = await start();
	const names = editor.config.plugins.map((plugin) => plugin.name);

	assert.ok(names.includes('LinkEditing') && names.includes('LinkUI'), 'the button of the link');
	assert.ok(!names.includes('Link') && !names.includes('AutoLink'), 'Link has AutoLink, which writes [url] around the address');
});

test('a second click while a dialog fades away writes nothing twice', async () => {
	const page = await start('', { options: { 'com_kunena.ckeditor_emoticons': { ':)': 'smile.png' }, 'com_kunena.ckeditor_smiley_path': '/e/' } });

	Modal.fade = true;
	page.editor.button('emoticons').fire('execute');

	const smile = page.find('.kunena-emoticons button');

	smile.click();
	smile.click();
	assert.equal(page.editor.getData().trim(), ':)');
	Modal.getInstance(page.find('.modal')).hidden();

	page.editor.text = '';
	page.editor.button('video').fire('execute');
	page.dialog.field('Address of the video').value = 'https://example.org/v';

	const ok = page.find('.modal-footer .btn-primary');

	ok.click();
	ok.click();
	Modal.fade = false;
	Modal.getInstance(page.find('.modal')).hidden();
	assert.equal(page.editor.getData(), '[video]https://example.org/v[/video]');
});
