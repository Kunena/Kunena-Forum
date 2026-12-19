/**
 * The scripts of the backend (src/admin): kunena-tools.js, kunena-tools-index.js, kunena-topic-edit.js, batchmoderators.js.
 * Run: npm run test:js
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { lateAnswer, openPage, settle } from '../support/page.mjs';

const js = (name) => `src/admin/media/js/${name}.js`;
const tools = (html, more = {}) => openPage(`<div id="kunena">${html}</div>`, more).run(js('kunena-tools')).loaded();

/* ---- kunena-tools.js ---- */

const USERS = [{ id: 3, username: 'anna', name: '<b>Anna</b>' }, { id: 4, username: 'anton', name: 'Anton' }];
const users = (server = () => USERS) => tools('<input id="u" data-kd-users="/users?x=1" data-kd-users-go="/admin?user=__ID__">', { server });
const typed = async (page, text) => {
	page.type(page.byId('u'), text);
	await page.wait(200);
};

test('tools: the suggested user opens its page, with the keys or the mouse', async () => {
	const page = users();

	await typed(page, 'a&');
	assert.equal(page.requests[0].query.search, 'a&');
	assert.deepEqual(page.texts('[role="option"] span'), ['<b>Anna</b> · #3', 'Anton · #4']);
	assert.equal(page.press(page.byId('u'), 'Enter').defaultPrevented, false, 'nobody is chosen: the text is searched');
	page.press(page.byId('u'), 'ArrowUp');
	page.press(page.byId('u'), 'ArrowDown');
	assert.deepEqual(page.all('[role="option"]').map((option) => option.getAttribute('aria-selected')), ['true', 'false']);
	page.press(page.byId('u'), 'ArrowDown');
	assert.equal(page.press(page.byId('u'), 'Enter').defaultPrevented, true);
	assert.deepEqual([page.byId('u').value, page.location.visited], ['anton', ['http://localhost/admin?user=4']]);

	const mouse = users();

	await typed(mouse, 'an');
	mouse.fire(mouse.all('[role="option"]')[0], 'mousedown');
	assert.deepEqual(mouse.location.visited, ['http://localhost/admin?user=3']);
});

test('tools: nobody found is told, an older answer is not shown', async () => {
	const late = lateAnswer();
	const page = users((request) => (request.query.search === 'an' ? late.answer : []));

	await typed(page, 'an');
	await typed(page, 'xx');
	late.send(USERS);
	await settle();
	assert.deepEqual(page.texts('li'), ['COM_KUNENA_TOOLS_USER_NO_MATCH']);
});

test('tools: the suggestions stay closed after Escape while a search is still waiting', async () => {
	const page = users();

	await typed(page, 'an');
	page.type(page.byId('u'), 'ann');
	page.press(page.byId('u'), 'Escape');
	await page.wait(1000);
	assert.equal(page.find('ul').hidden, true);
});

test('tools: a button which asks first does nothing after No', () => {
	const page = tools('<form id="f"><button id="a" data-kd-confirm="Sure?">x</button><button id="b" data-kd-confirm>y</button></form>');

	page.confirms = false;
	page.byId('a').click();
	assert.equal(page.byId('f').submitted, undefined);
	page.confirms = true;
	page.byId('b').click();
	assert.ok(page.byId('f').submitted);
	assert.deepEqual(page.questions, ['Sure?', 'COM_KUNENA_TOOLS_CONFIRM']);
});

test('tools: a box checks the boxes of its name', () => {
	const page = tools('<input type="checkbox" id="all" data-kd-all="one"><input type="checkbox" class="one"><input type="checkbox" class="two">');

	page.byId('all').checked = true;
	page.fire(page.byId('all'), 'change');
	assert.deepEqual([page.find('.one').checked, page.find('.two').checked], [true, false]);
});

test('tools: a tag goes where the user was typing, in the text when that was nowhere', () => {
	const page = tools('<form><input id="title" data-kd-tag-target><textarea id="body" data-kd-tag-target>Hello you</textarea><button type="button" id="b" data-kd-insert="[name]"></button></form>');
	const body = page.byId('body');

	body.setSelectionRange(6, 9);
	page.byId('b').click();
	assert.equal(body.value, 'Hello [name]');
	assert.equal(body.selectionStart, 12);

	const title = page.byId('title');

	title.setSelectionRange = () => {};
	title.value = 'Dear ';
	title.focus();
	page.byId('b').focus();
	page.byId('b').click();
	assert.equal(title.value, 'Dear [name]');
});

test('tools: a tag goes into an editor of Joomla', () => {
	const inserted = [];
	const page = tools('<div data-kd-tag-editor="mail"><input id="in"></div><button id="b" data-kd-insert="[name]"></button>');

	page.window.Joomla.editors = { instances: { mail: { replaceSelection: (tag) => inserted.push(tag) } } };
	page.byId('in').focus();
	page.byId('b').click();
	assert.deepEqual(inserted, ['[name]']);
});

test('tools: a task needs a chosen row', () => {
	const calls = [];
	const page = tools('<form id="adminForm"><input id="n" name="boxchecked" value="0"></form><button id="b" data-kd-task="topics.delete"></button>');

	page.byId('adminForm').boxchecked = page.byId('n');
	Object.assign(page.window.Joomla, { renderMessages: ({ error }) => calls.push(error[0]), submitbutton: (task) => calls.push(task) });
	page.byId('b').click();
	page.byId('n').value = '1';
	page.byId('b').click();
	assert.deepEqual(calls, ['JLIB_HTML_PLEASE_MAKE_A_SELECTION_FROM_THE_LIST', 'topics.delete']);
});

test('tools: a page opens in the dialog, and closing it loads the numbers again', () => {
	const page = tools('<a id="o" href="/x" data-kd-frame="/indexer">Index</a><dialog id="kd-tool-frame"><iframe></iframe><button id="c" data-kd-close data-kd-reload></button></dialog>');

	page.byId('o').click();
	assert.equal(page.byId('o').clicked.defaultPrevented, true);
	assert.deepEqual([page.find('dialog').modal, page.find('iframe').getAttribute('src')], [true, '/indexer']);
	page.byId('c').click();
	assert.deepEqual([page.find('dialog').open, page.find('iframe').getAttribute('src'), page.location.visited], [false, 'about:blank', ['reload']]);
});

/* ---- kunena-tools-index.js ---- */

const card = (id, title) => `<a class="kd-card" data-kd-tool="${id}" href="/${id}"><span class="kd-card__title">${title}</span></a>`;
const overview = (stored = {}, more = {}) => openPage(`<div id="kunena"><input id="kd-tools-search"><p id="kd-tools-none" hidden>None</p>
	<div id="kd-tools-pinned" data-kd-pin="Pin %s" data-kd-unpin="Unpin %s"><h2>Pinned</h2><div class="kd-cards"></div></div><div id="kd-tools-recent"><div class="kd-cards"></div></div>
	<div class="kd-section" id="s1" data-kd-tools><div class="kd-cards">${card('stats', 'Statistics')}${card('cafe', 'Café report')}</div></div>
	<div class="kd-section" id="s2" data-kd-tools><div class="kd-cards">${card('clean', 'Clean up')}</div></div></div>`, { stored, ...more }).run(js('kunena-tools-index'));
const cardsOf = (page, id) => page.texts(`#${id} .kd-card__title`);

test('tools index: the search finds without accents, hides empty sections and opens the first tool with Enter', () => {
	const page = overview();
	const shown = () => page.all('.kd-section .kd-card').filter(page.visible).map((one) => one.dataset.kdTool);
	let opened = '';

	page.document.addEventListener('click', (event) => { opened = event.target.dataset.kdTool; });
	page.type(page.byId('kd-tools-search'), 'REPORT cafe');
	assert.deepEqual(shown(), ['cafe']);
	assert.deepEqual([page.byId('s1').hidden, page.byId('s2').hidden], [false, true]);
	page.press(page.byId('kd-tools-search'), 'Enter');
	assert.equal(opened, 'cafe');
	page.type(page.byId('kd-tools-search'), 'zzz');
	assert.equal(page.byId('kd-tools-none').hidden, false);
	page.press(page.byId('kd-tools-search'), 'Escape');
	assert.deepEqual(shown(), ['stats', 'cafe', 'clean']);
	assert.equal(page.byId('kd-tools-none').hidden, true);
});

test('tools index: a star pins a tool, the next visit has it, and a second one takes it away', () => {
	const page = overview();

	assert.equal(page.byId('kd-tools-pinned').hidden, true);
	page.find('#s2 .kd-pin').click();
	assert.deepEqual(cardsOf(page, 'kd-tools-pinned'), ['Clean up']);
	assert.equal(page.find('#s2 .kd-pin').getAttribute('aria-label'), 'Unpin Clean up');

	const again = overview(page.localStorage.values());

	assert.deepEqual([cardsOf(again, 'kd-tools-pinned'), again.byId('kd-tools-pinned').hidden], [['Clean up'], false]);
	again.find('#kd-tools-pinned .kd-pin').click();
	assert.deepEqual([cardsOf(again, 'kd-tools-pinned'), again.byId('kd-tools-pinned').hidden], [[], true]);
});

test('tools index: the pinned section is no star: a click in it pins nothing, and a tool which is opened there is a recent one', () => {
	const page = overview({ 'kunena.admin.tools.pinned': '["clean"]' });
	const section = page.byId('kd-tools-pinned');

	assert.deepEqual([section.title, section.getAttribute('aria-pressed')], ['', null]);
	section.querySelector('h2').click();
	section.querySelector('.kd-card').click();
	assert.deepEqual(page.localStorage.values(), { 'kunena.admin.tools.pinned': '["clean"]', 'kunena.admin.tools.recent': '["clean"]' });
});

test('tools index: the last four tools, the newest first; one which is gone is left out', () => {
	const page = overview({ 'kunena.admin.tools.recent': '["a","stats","b","clean"]' });

	assert.deepEqual(cardsOf(page, 'kd-tools-recent'), ['Statistics', 'Clean up']);
	page.find('#s1 [data-kd-tool="cafe"]').click();
	assert.equal(page.localStorage.values()['kunena.admin.tools.recent'], '["cafe","a","stats","b"]');
	assert.equal(overview({ 'kunena.admin.tools.recent': '{broken' }).byId('kd-tools-recent').hidden, true);
	overview({}, { blocked: true }).find('#s1 .kd-pin').click();
});

/* ---- kunena-topic-edit.js, batchmoderators.js ---- */

test('topic edit: the editor without polls; the textarea stays usable when the editor fails', async () => {
	const off = [];
	const open = async (create) => {
		const page = openPage('<div id="kunena"><textarea id="a" class="kd-post__text" required></textarea><textarea id="b" class="kd-post__text" readonly required></textarea></div>', { globals: { KunenaEditor: { create } } }).run(js('kunena-topic-edit'));

		await settle();

		return page.all('textarea').map((one) => one.required);
	};

	assert.deepEqual(await open(async (textarea) => ({ setCommandEnabled: (name, on) => off.push([textarea.id, name, on]) })), [false, true]);
	assert.deepEqual(off, [['a', 'polls', false]]);
	assert.deepEqual(await open(async () => { throw new Error('no editor'); }), [true, true]);
});

test('batch moderators: a choice takes the first one away', () => {
	const page = openPage('<select id="catidmodslist" multiple><option value="" selected>None</option><option value="4">News</option></select>').run('src/admin/tmpl/users/batchmoderators.js');

	page.find('[value="4"]').selected = true;
	page.fire(page.byId('catidmodslist'), 'change');
	assert.deepEqual(page.byId('catidmodslist').selectedOptions.map((option) => option.value), ['4']);
});
