/**
 * The scripts of the form of a message (src/site/template/aurelia/assets/js): edit.js, leavewarning.js, submitonce.js, similartopics.js,
 * quickreply.js. Run: npm run test:js
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { lateAnswer, openPage, settle } from '../support/page.mjs';

const js = (name) => `src/site/template/aurelia/assets/js/${name}.js`;

/** An editor as window.KunenaEditor gives it. */
const createEditor = (data = '', buttons = []) => ({
	commands: {},
	changed: [],
	editor: { ui: { view: { element: { querySelectorAll: () => [] }, toolbar: { items: buttons } } } },
	getData() { return data; },
	setData(text) {
		data = text;
		this.changed.forEach((callback) => callback());
	},
	setCommandEnabled(name, enabled) { this.commands[name] = enabled; },
	on(name, callback) { this.changed.push(callback); },
});

/* ---- edit.js ---- */

const EDIT = `<form id="postform"><input id="subject"><select id="postcatid"><option value="1">A</option><option value="2">B</option><option value="3">C</option></select>
	<textarea id="message"></textarea><textarea id="message_private"></textarea><button id="form_submit_button" type="button" disabled></button></form>
	<input id="kurl_topicons_request" value="/icons"><input id="kurl_category_template_text" value="/template"><input id="kcategory_poll" value="1"><input id="poll_catid" value="1">
	<div id="kanynomous-check"><input type="checkbox" id="kanonymous"></div><div id="iconset_inject"><div id="iconset_topicList"></div></div>
	<dialog id="modal_confirm_template_category"><button id="modal_confirm_erase"></button><button id="modal_confirm_erase_keep_old"></button></dialog>`;
const ICONS = { 1: { id: 1, name: 'a', path: '/a.png', label: 'A' }, 5: { id: 5, name: '<b>', path: '/b.png', label: '<b>' } };

const edit = async ({ text = '', buttons = [], server = () => ({}), options = {}, html = EDIT, ...more } = {}) => {
	const editors = { message: createEditor(text, buttons), message_private: createEditor() };
	const page = openPage(html, {
		server,
		options: { 'com_kunena.ckeditor_config': {}, 'com_kunena.pollcategoriesid': '{"1":1}', 'com_kunena.arrayanynomousbox': '{"2":1,"3":0}', ...options },
		globals: { KunenaEditor: { get: (id) => editors[id], create: async (id, settings) => Object.assign(editors[id], { settings }) } },
		...more,
	}).run(js('edit'));

	await settle();
	page.editors = editors;
	page.category = async (id) => {
		page.choose(page.byId('postcatid'), id);
		await settle();
	};

	return page;
};

test('edit: the form can be sent when one of its editors has a text', async () => {
	const page = await edit();
	const submit = page.byId('form_submit_button');

	assert.equal(submit.disabled, true);
	page.editors.message_private.setData('x');
	assert.equal(submit.disabled, false);
	page.editors.message_private.setData('');
	assert.equal(submit.disabled, true);
});

test('edit: a private file can be sent without a text, as long as it is in the list', async () => {
	const page = await edit({ html: EDIT + '<div id="kattach-list"><input id="kattach-7"><input id="attachment_private" value="6,7"></div>' });
	const submit = page.byId('form_submit_button');

	page.editors.message.setData('x');
	page.editors.message.setData('');
	assert.equal(submit.disabled, false);
	page.byId('kattach-7').remove();
	page.editors.message.setData('');
	assert.equal(submit.disabled, true);
});

test('edit: a text which is typed while a file is on its way does not enable the form', async () => {
	const page = await edit({ text: 'Old' });
	const submit = page.byId('form_submit_button');

	submit.dataset.kunenaUploading = '1';
	page.editors.message.setData('Old and new');
	assert.equal(submit.disabled, true);
	submit.dataset.kunenaUploading = '';
	page.editors.message.setData('More');
	assert.equal(submit.disabled, false);
});

test('edit: the box to post as anonymous comes with its title when another category allows it', async () => {
	const page = await edit({ html: EDIT.replace('<div id="kanynomous-check">', '<div id="kanonymous-section" hidden><h2>Anonymous</h2><div id="kanynomous-check">').replace('id="kanonymous"></div>', 'id="kanonymous"></div></div>') });
	const section = page.byId('kanonymous-section');

	await page.category('2');
	assert.deepEqual([section.hidden, page.byId('kanonymous').checked], [false, true]);
	await page.category('1');
	assert.deepEqual([section.hidden, page.byId('kanonymous').checked], [true, false]);
});

test('edit: another category keeps the choice of the member to post as anonymous', async () => {
	const page = await edit({ options: { 'com_kunena.arrayanynomousbox': '{"1":0,"2":1,"3":0}' } });
	const box = page.byId('kanonymous');
	const choose = (checked) => {
		box.checked = checked;
		page.fire(box, 'change');
	};

	choose(true);
	await page.category('3');
	assert.equal(box.checked, true);
	choose(false);
	await page.category('2');
	assert.equal(box.checked, false);
});

test('edit: the choice to post as anonymous comes back after a category which does not allow it', async () => {
	const page = await edit({ options: { 'com_kunena.arrayanynomousbox': '{"1":0,"2":1}' } });
	const box = page.byId('kanonymous');

	box.checked = true;
	page.fire(box, 'change');
	await page.category('3');
	await page.category('2');
	assert.equal(box.checked, true);
});

test('edit: the text of the quick reply goes into the message, once', async () => {
	const page = await edit({ stored: { copyKunenaeditor: 'From the quick reply' } });

	assert.equal(page.editors.message.getData(), 'From the quick reply');
	assert.equal(page.editors.message_private.getData(), '');
	assert.deepEqual(page.localStorage.values(), {});
	assert.equal(page.byId('form_submit_button').disabled, false);
	assert.equal((await edit({ blocked: true, text: 'x' })).byId('form_submit_button').disabled, false, 'a blocked storage does not stop the form');
});

test('edit: a text of the quick reply which was left behind does not replace the text of a post', async () => {
	const page = await edit({ text: 'Post text', html: EDIT.replace('<form id="postform">', '<form id="postform"><input id="kmessageid">'), stored: { copyKunenaeditor: 'From the quick reply' } });

	assert.ok(page.byId('kmessageid'));

	assert.equal(page.editors.message.getData(), 'Post text');
	assert.deepEqual(page.localStorage.values(), {});
	assert.equal(page.byId('postform').hasAttribute('data-kunena-unsent'), false);
	assert.equal((await edit({ stored: { copyKunenaeditor: 'x' } })).byId('postform').hasAttribute('data-kunena-unsent'), true, 'leaving asks first');
});

test('edit: the text of the quick reply is not lost when an older one was put back', async () => {
	const page = await edit({ text: 'Older', stored: { copyKunenaeditor: 'From the quick reply' } });

	assert.equal(page.editors.message.getData(), 'Older\n\nFrom the quick reply');
	assert.equal(page.byId('postform').hasAttribute('data-kunena-unsent'), true);
	assert.equal((await edit({ text: 'Older and more', stored: { copyKunenaeditor: 'Older' } })).editors.message.getData(), 'Older and more', 'not twice');
});

test('edit: "Go to editor" takes the text out of the quick reply', async () => {
	const released = [];
	const page = await edit({
		html: '<form id="postform"><textarea id="editor">Reply</textarea><a id="gotoeditor"></a></form>',
		globals: { KunenaFormRecover: { protect() {}, release: (form) => released.push(form.id) } },
	});

	page.fire(page.byId('gotoeditor'), 'click');
	assert.deepEqual(page.localStorage.values(), { copyKunenaeditor: 'Reply' });
	assert.deepEqual(released, ['postform']);
});

test('edit: the poll button follows the category', async () => {
	const page = await edit();

	assert.deepEqual([page.editors.message.commands.polls, page.editors.message_private.commands.polls], [true, false]);
	await page.category('2');
	assert.equal(page.editors.message.commands.polls, false);
	await page.category('1');
	assert.equal(page.editors.message.commands.polls, true);

	const refused = await edit({ options: { 'com_kunena.pollEditRefused': 'Has votes' } });

	await refused.category('1');
	assert.equal(refused.editors.message.commands.polls, false);
});

test('edit: a refused poll button says why, also in the "more" menu of the toolbar', async () => {
	const element = openPage('<button id="polls"></button>').byId('polls');
	const options = { 'com_kunena.pollEditRefused': 'Has votes' };

	// The search in the HTML of the toolbar finds nothing: the menu was not opened yet.
	await edit({ options, buttons: [{ element: null }, { kunenaName: 'polls', element }] });
	assert.deepEqual([element.getAttribute('title'), element.getAttribute('aria-describedby')], ['Has votes', 'poll-edit-refused']);

	const hidden = await edit({ options, text: 'x', buttons: [{ kunenaName: 'spoiler', element: null }] });

	assert.equal(hidden.byId('form_submit_button').disabled, false, 'without a poll button the form goes on');
});

test('edit: a message is anonymous by default only where the category says so', async () => {
	const page = await edit();
	const state = () => [page.visible(page.byId('kanynomous-check')), page.byId('kanonymous').checked];

	await page.category('2');
	assert.deepEqual(state(), [true, true]);
	await page.category('3');
	assert.deepEqual(state(), [true, false]);
	await page.category('1');
	assert.deepEqual(state(), [false, false]);
});

test('edit: the icons of the category, the chosen one stays chosen, and their names are texts', async () => {
	const page = await edit({ server: (request) => (request.path === '/icons' ? ICONS : {}), options: { 'com_kunena.topicIconLabels': 1 } });

	await page.category('2');
	assert.deepEqual(page.all('#iconset_topicList input').map((input) => [input.value, input.checked]), [['1', true], ['5', false]]);
	assert.deepEqual(page.texts('#iconset_topicList span'), ['A', '<b>']);
	assert.deepEqual(page.all('#iconset_topicList input').map((input) => input.getAttribute('aria-label')), ['A', '<b>'], 'for the screen readers, also without the names under the icons');
	page.byId('radio5').checked = true;
	await page.category('3');
	assert.equal(page.find('input[name="topic_emoticon"]:checked').value, '5');
	assert.equal(page.all('#iconset_topicList').length, 1);
});

test('edit: the icons stay when the server refuses the ones of another category', async () => {
	const refused = { status: 403, error: true, message: 'Forbidden', data: null };
	const page = await edit({ server: (request) => (request.path !== '/icons' ? {} : request.fields.some(([, value]) => value === '2') ? ICONS : refused) });

	await page.category('2');
	await page.category('3');
	await settle();
	assert.deepEqual(page.all('#iconset_topicList input').map((input) => input.value), ['1', '5']);
});

test('edit: a category which the browser brought back has its icons and its anonymous box', async () => {
	const recovered = (id) => edit({
		server: (request) => (request.path === '/icons' ? { 5: ICONS[5] } : { data: 'Template' }),
		html: EDIT.replace('id="kanonymous"', 'id="kanonymous" checked'),
		globals: {
			KunenaEditor: { get: () => createEditor('Mine'), create: async () => createEditor('Mine') },
			KunenaFormRecover: { protect: (form) => { form.querySelector('#postcatid').value = id; }, release() {} },
		},
	});
	let page = await recovered('2');

	assert.deepEqual([page.byId('kanynomous-check').hidden, page.byId('kanonymous').checked], [false, true]);
	assert.deepEqual(page.requests.map((request) => request.path), ['/icons'], 'no question about the template text');
	assert.deepEqual(page.all('#iconset_topicList input').map((input) => input.value), ['5']);
	page = await recovered('1');
	assert.equal(page.requests.length, 0, 'the category of the page');
	page = await edit({ html: EDIT.replace('id="kanonymous"', 'id="kanonymous" checked'), options: { 'com_kunena.arrayanynomousbox': '{"1":1}' }, globals: {
		KunenaEditor: { get: () => createEditor(), create: async () => createEditor() }, KunenaFormRecover: { protect: (form) => { form.querySelector('#postcatid').value = '2'; }, release() {} },
	} });
	assert.deepEqual([page.byId('kanynomous-check').hidden, page.byId('kanonymous').checked], [true, false]);
});

test('edit: a late answer for the category which was chosen before is not used', async () => {
	const late = { '/icons': lateAnswer(), '/template': lateAnswer() };
	const page = await edit({
		server: (request) => (request.fields[0][1] === '2' ? late[request.path].answer : { '/icons': { 5: ICONS[5] }, '/template': { data: 'Template 3' } }[request.path]),
	});

	page.choose(page.byId('postcatid'), '2');
	await page.category('3');
	late['/icons'].send({ 1: ICONS[1] });
	late['/template'].send({ data: 'Template 2' });
	await settle();
	assert.deepEqual(page.all('#iconset_topicList input').map((input) => input.value), ['5']);
	assert.equal(page.editors.message.getData(), 'Template 3');
	assert.equal(page.find('dialog').open, false);
});

test('edit: the template text of a category asks before it replaces a text', async () => {
	const page = await edit({ text: 'Mine', server: (request) => (request.path === '/template' ? { data: 'Template' } : {}) });

	await page.category('2');
	assert.equal(page.editors.message.getData(), 'Mine');
	assert.equal(page.find('dialog').open, true);
	page.byId('modal_confirm_erase_keep_old').click();
	assert.equal(page.editors.message.getData(), 'Template Mine');
	assert.equal(page.find('dialog').open, false);
	await page.category('3');
	page.byId('modal_confirm_erase').click();
	assert.equal(page.editors.message.getData(), 'Template');
});

test('edit: the template text of a category is for SCEditor too', async () => {
	let text = '';
	const sceditor = { instance: () => ({ val: (value) => { if (value === undefined) { return text; } text = value; return null; } }) };
	const page = await edit({ options: { 'com_kunena.ckeditor_config': undefined }, globals: { sceditor }, server: (request) => (request.path === '/template' ? { data: 'Template' } : {}) });

	await page.category('2');
	assert.equal(text, 'Template');
	text = 'Mine';
	await page.category('3');
	assert.equal(text, 'Mine');
	assert.equal(page.find('dialog').open, true);
	page.byId('modal_confirm_erase_keep_old').click();
	assert.equal(text, 'Template Mine');
});

test('edit: the users for a mention, searched by the server in a new topic', async () => {
	const users = [...Array(12)].map((_, i) => ({ username: 'Anna' + i })).concat({ username: 'Bob' });
	const page = await edit({ server: () => JSON.stringify(JSON.stringify(users)), options: { 'com_kunena.kunena_url_topic_get_mentions': '/mentions?x=1', 'com_kunena.mentions_search': 1 } });
	const found = await page.editors.message.settings.mentions('aNN');

	assert.equal(found.length, 10);
	assert.deepEqual(page.requests.at(-1).query, { x: '1', catid: '1', q: 'aNN' });
	assert.deepEqual([...await (await edit({ server: () => new Error('offline') })).editors.message.settings.mentions('a')], []);
});

test('edit: a mention in a new topic finds a name with an accent, as the server does', async () => {
	const page = await edit({ server: () => [{ username: 'José' }], options: { 'com_kunena.kunena_url_topic_get_mentions': '/mentions?x=1', 'com_kunena.mentions_search': 1 } });

	assert.deepEqual((await page.editors.message.settings.mentions('jose')).map((user) => user.username), ['José']);
});

test('edit: a new topic opened without a category has the poll button of the category which is chosen', async () => {
	// The form of the index: no category in the address, the first category of the list is chosen (no poll_catid).
	const html = EDIT.replace('<input id="poll_catid" value="1">', '').replace('id="kcategory_poll" value="1"', 'id="kcategory_poll" value="0"');

	assert.equal((await edit({ html })).editors.message.commands.polls, true);
	assert.equal((await edit({ html: html.replace('<option value="2">', '<option value="2" selected>') })).editors.message.commands.polls, false);
});

test('edit: the form opens with the poll button and the anonymous box of its category', async () => {
	const html = (category) => EDIT.replace('<option value="2">', '<option value="2" selected>').replace('id="kcategory_poll" value="1"', `id="kcategory_poll" value="${category}"`);
	const without = await edit({ html: html(2) });

	assert.equal(without.editors.message.commands.polls, false);
	// The box is as the server gave it: a draft or a refused post in which the member had taken it off had it on again.
	assert.equal(without.byId('kanonymous').checked, false);
	assert.equal((await edit({ html: html(2) + '<input id="poll_exist_edit">' })).editors.message.commands.polls, true, 'a topic with a poll');
	assert.equal((await edit({ options: { 'com_kunena.pollEditRefused': 'Has votes' } })).editors.message.commands.polls, false);
});

test('edit: the icons of the icon fonts and the SVG icons', async () => {
	const icon = async (type, value) => {
		const page = await edit({ server: (request) => (request.path === '/icons' ? [{ id: 1, ...value }] : {}), options: { 'com_kunena.kunena_topicicontype': type } });

		await page.category('2');

		return page.find('#iconset_topicList .radio').children[0];
	};

	assert.match((await icon('fa', { fa: 'star' })).className, /fa-star/);
	assert.equal((await icon('svg', { svg: ' <svg id="s"></svg>' })).id, 's');
});

test('edit: the mention list of a topic with its users does not ask the server for every letter', async () => {
	const page = await edit({ server: () => [{ username: 'Anna' }, { username: 'Bob' }], options: { 'com_kunena.kunena_url_topic_get_mentions': '/mentions?x=1' } });

	assert.deepEqual((await page.editors.message.settings.mentions('b')).map((user) => user.username), ['Bob']);
	assert.equal(page.requests.at(-1).query.q, undefined);
});

/* ---- leavewarning.js ---- */

const GUARDED = `<form id="f" data-kunena-leave-warning><input type="text" name="subject" id="subject" value="Old"><textarea id="message"></textarea>
	<div id="kattach-list"><input name="attachments[4]"><input name="attachments[7]"></div><button type="button" id="form_cancel_button"></button></form>`;

const guarded = async (more = {}) => {
	const editor = createEditor('Text');
	const page = openPage(GUARDED, {
		options: { 'com_kunena.editor_type': 'ckeditor', 'com_kunena.kunena_upload_files_cancel': '/cancel', ...more.options },
		globals: { KunenaEditor: { get: () => editor, ready: (id, callback) => callback(editor) } },
		server: more.server,
	}).run(js('leavewarning'));

	await page.wait(0);
	page.editor = editor;
	page.warns = () => page.fire(page.window, 'beforeunload').defaultPrevented;

	return page;
};

test('leavewarning: a changed subject or text asks, an unchanged form does not', async () => {
	const page = await guarded();

	assert.equal(page.warns(), false);
	page.byId('subject').value = 'New';
	assert.equal(page.warns(), true);
	page.byId('subject').value = 'Old';
	assert.equal(page.warns(), false);
	page.editor.setData('More text');
	assert.equal(page.warns(), true);
});

test('leavewarning: a sent form leaves without a question, a stopped one asks again', async () => {
	const page = await guarded();
	let stop = true;

	page.editor.setData('More');
	page.byId('f').addEventListener('submit', (event) => stop && event.preventDefault());
	page.byId('f').requestSubmit();
	await page.wait(0);
	assert.equal(page.warns(), true);
	stop = false;
	page.byId('f').requestSubmit();
	await page.wait(0);
	assert.equal(page.warns(), false);
	page.fire(page.window, 'pageshow', { persisted: true });
	assert.equal(page.warns(), true, 'the page came back with the button Back');
});

test('leavewarning: Cancel removes the uploads of the form and goes back, also when that fails', async () => {
	for (const answer of [{}, new Error('offline')]) {
		const page = await guarded({ server: () => answer });

		page.byId('form_cancel_button').click();
		assert.deepEqual(page.history, []);
		await settle();
		assert.deepEqual(page.requests[0].fields, [['ids[]', '4'], ['ids[]', '7']]);
		assert.deepEqual(page.history, ['back']);
		assert.deepEqual(page.questions, []);
	}
});

test('leavewarning: the page does not ask again after Cancel, when the reset empties a subject which was brought back', async () => {
	const page = await guarded();

	page.byId('f').reset = () => { page.byId('subject').value = ''; };
	page.byId('form_cancel_button').click();
	await settle();
	assert.deepEqual([page.questions.length, page.history, page.warns()], [0, ['back'], false]);
});

test('leavewarning: Cancel of a changed form asks first', async () => {
	const page = await guarded();

	page.byId('subject').value = 'New';
	page.confirms = false;
	page.byId('form_cancel_button').click();
	await settle();
	assert.deepEqual([page.questions.length, page.requests.length, page.history.length], [1, 0, 0]);
	page.confirms = true;
	page.byId('form_cancel_button').click();
	await settle();
	assert.deepEqual(page.history, ['back']);
});

test('leavewarning: a text of SCEditor, and a form which came back unsent', async () => {
	let text = 'Text';
	const open = (html) => openPage(html, {
		options: { 'com_kunena.editor_type': 'sceditor' }, globals: { sceditor: { instance: (textarea) => (textarea.id === 'message' ? { val: () => text } : null) } },
	}).run(js('leavewarning'));
	const page = open(GUARDED);
	const unsent = open(GUARDED.replace('<form ', '<form data-kunena-unsent="1" '));

	await page.wait(0);
	await unsent.wait(0);
	assert.equal(page.fire(page.window, 'beforeunload').defaultPrevented, false);
	assert.equal(unsent.fire(unsent.window, 'beforeunload').defaultPrevented, true);
	text = 'More';
	assert.equal(page.fire(page.window, 'beforeunload').defaultPrevented, true);
});

test('leavewarning: Cancel of a form without uploads asks the server nothing', async () => {
	const page = await guarded();

	page.byId('kattach-list').replaceChildren();
	page.byId('form_cancel_button').click();
	assert.deepEqual([page.requests.length, page.history], [0, ['back']]);
});

test('leavewarning: Cancel in a tab of its own goes to the page which opened it', async () => {
	for (const [referrer, target] of [['http://localhost/forum/topic', 'http://localhost/forum/topic'], ['https://example.org/', 'http://localhost/']]) {
		const page = await guarded();

		page.window.history.length = 1;
		page.document.referrer = referrer;
		page.byId('kattach-list').replaceChildren();
		page.byId('form_cancel_button').click();
		assert.equal(page.location.href, target);
		assert.deepEqual(page.history, []);
	}
});

/* ---- submitonce.js ---- */

test('submitonce: a second click sends nothing, until the first one is stopped or the page comes back', async () => {
	const page = openPage('<form id="f" data-kunena-submit-once><button type="submit" id="b" aria-disabled="false">Send</button></form><form id="g"></form>').run(js('submitonce'));
	const form = page.byId('f');
	const button = page.byId('b');

	assert.equal(form.requestSubmit().defaultPrevented, false);
	assert.deepEqual([button.classList.contains('disabled'), button.getAttribute('aria-disabled'), form.getAttribute('aria-busy')], [true, 'true', 'true']);
	await page.wait(0);
	assert.equal(form.requestSubmit().defaultPrevented, true);
	page.fire(page.window, 'pageshow', { persisted: true });
	assert.deepEqual([button.classList.contains('disabled'), button.getAttribute('aria-disabled'), form.getAttribute('aria-busy')], [false, 'false', null]);
	form.addEventListener('submit', (event) => event.preventDefault());
	form.requestSubmit();
	await page.wait(0);
	assert.equal(button.classList.contains('disabled'), false, 'a check of the form stopped it: it can be sent again');
	assert.equal(page.byId('g').requestSubmit().defaultPrevented, false);
	assert.equal(page.byId('g').requestSubmit().defaultPrevented, false);
});

test('submitonce: a button which closes the dialog leaves the form free', async () => {
	const page = openPage('<form id="f" data-kunena-submit-once><button type="submit" id="b">Send</button></form>').run(js('submitonce'));
	const form = page.byId('f');

	// The event as the browser gives it for a button with formmethod="dialog".
	page.fire(form, 'submit', { submitter: { formMethod: 'dialog' } });
	await page.wait(0);
	assert.equal(page.byId('b').classList.contains('disabled'), false);
	assert.equal(form.requestSubmit().defaultPrevented, false);
	assert.equal(form.requestSubmit().defaultPrevented, true);
});

/* ---- similartopics.js ---- */

const similar = (server, value = '') => openPage(`<input id="subject" value="${value}"><div id="similar-topics" class="d-none"><ul id="similar-topics-list"></ul></div>`, {
	server, options: { 'com_kunena.similartopics': { url: '/similar?x=1', reply: '1 reply', replies: '%d replies' } },
}).run(js('similartopics'));
const TOPICS = { data: [{ url: '/t1', subject: '<b>One</b>', category: 'News', replies: 1 }, { url: '/t2', subject: 'Two', category: 'News', replies: 3 }] };

test('similartopics: the topics which look like the subject, as texts', async () => {
	const page = similar(() => TOPICS);

	page.type(page.byId('subject'), 'Hello & you');
	await page.wait(400);
	assert.equal(page.requests[0].query.subject, 'Hello & you');
	assert.deepEqual(page.texts('li'), ['<b>One</b>News - 1 reply', 'TwoNews - 3 replies']);
	assert.equal(page.byId('similar-topics').classList.contains('d-none'), false);
	page.type(page.byId('subject'), 'Hel');
	await page.wait(400);
	assert.equal(page.byId('similar-topics').classList.contains('d-none'), true);
});

test('similartopics: a subject which is filled when the page opens is searched at once', async () => {
	const page = similar(() => TOPICS, 'A draft');

	await settle();
	assert.equal(page.all('li').length, 2);
});

test('similartopics: a late answer is not shown when the subject is another one or too short', async () => {
	for (const next of ['Another subject', 'ab']) {
		const late = lateAnswer();
		const page = similar((request) => (request.query.subject === 'First subject' ? late.answer : { data: [] }));

		page.type(page.byId('subject'), 'First subject');
		await page.wait(400);
		page.type(page.byId('subject'), next);
		await page.wait(400);
		late.send(TOPICS);
		await settle();
		assert.equal(page.all('li').length, 0, next);
	}
});

test('similartopics: a subject whose search failed can be searched again', async () => {
	let answer = 500;
	const page = similar(() => answer);

	page.type(page.byId('subject'), 'Hello');
	await page.wait(400);
	answer = TOPICS;
	page.type(page.byId('subject'), 'Hello');
	await page.wait(400);
	assert.equal(page.all('li').length, 2);
});

/* ---- quickreply.js ---- */

test('quickreply: the text goes to the editor through the storage, a blocked one does no harm', () => {
	const html = '<textarea class="reply-3"></textarea><a class="gotoeditor" id="reply-3" href="/editor"><i id="icon"></i></a>';
	const page = openPage(html).run(js('quickreply'));
	const blocked = openPage(html, { blocked: true }).run(js('quickreply'));

	page.find('textarea').value = 'My reply';
	page.byId('icon').click();
	assert.equal(page.localStorage.values().copyKunenaeditor, 'My reply');
	blocked.byId('icon').click();
	assert.equal(blocked.byId('icon').clicked.defaultPrevented, false);
});
