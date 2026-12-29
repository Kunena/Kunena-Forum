/** The small scripts of src/media/kunena/core/js: each one has a few lines of its own. Run: npm run test:js */

import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { lateAnswer, openPage, settle } from '../support/page.mjs';

const js = (name) => `src/media/kunena/core/js/${name}.js`;

/* ---- category-edit.js ---- */

const ALIAS = '<form><input name="catid" value="4"><input id="jform_aliases" name="alias"><button type="submit" id="save">Save</button></form><button class="button-apply"></button>';
const PATHS = { 'system.paths': { base: '/sub' } };

test('category-edit: a taken alias cannot be saved, a free one can', async () => {
	const page = openPage(ALIAS, { options: PATHS, server: (request) => ({ msg: request.query.alias === 'free' ? 1 : 0 }) }).run(js('category-edit'));
	const input = page.byId('jform_aliases');
	const disabled = () => [page.byId('save').disabled, page.find('.button-apply').disabled];

	page.type(input, 'a&b');
	await settle();
	assert.equal(page.requests[0].path, '/sub/index.php');
	assert.deepEqual([page.requests[0].query.alias, page.requests[0].query.catid, page.requests[0].query.task], ['a&b', '4', 'category.chkaliases']);
	assert.deepEqual(disabled(), [true, true]);
	assert.equal(input.getAttribute('aria-invalid'), 'true');
	assert.equal(page.byId('aliasinfo').textContent, 'COM_KUNENA_CATEGORIES_ERROR_CHOOSE_ANOTHER_ALIAS');
	page.type(input, 'free');
	await settle();
	assert.deepEqual(disabled(), [false, false]);
	assert.equal(page.byId('aliasinfo').textContent, '');
});

test('category-edit: only the answer of the last alias counts', async () => {
	const first = lateAnswer();
	const page = openPage(ALIAS, { options: PATHS, server: (request) => (request.query.alias === 'taken' ? first.answer : { msg: 1 }) }).run(js('category-edit'));

	page.type(page.byId('jform_aliases'), 'taken');
	page.type(page.byId('jform_aliases'), 'free');
	first.send({ msg: 0 });
	await settle();
	assert.equal(page.byId('save').disabled, false);
});

test('category-edit: a check which the server refuses does not call the alias taken', async () => {
	const page = openPage(ALIAS, { options: PATHS, server: () => ({ status: 403, error: true, message: 'Forbidden' }) }).run(js('category-edit'));

	page.type(page.byId('jform_aliases'), 'mine');
	await settle();
	await settle();
	assert.equal(page.byId('save').disabled, false);
	assert.notEqual(page.byId('jform_aliases').getAttribute('aria-invalid'), 'true');

	// After a taken alias: the mark was the one of that alias.
	const second = openPage(ALIAS, { options: PATHS, server: (request) => (request.query.alias === 'taken' ? { msg: 0 } : 403) }).run(js('category-edit'));

	second.type(second.byId('jform_aliases'), 'taken');
	await settle();
	assert.equal(second.byId('save').disabled, true);
	second.type(second.byId('jform_aliases'), 'mine');
	await settle();
	await settle();
	assert.equal(second.byId('save').disabled, false);
	assert.equal(second.byId('aliasinfo').textContent, '');
});

/* ---- dialog.js ---- */

const DIALOGS = `<button id="open" type="button" commandfor="d" command="show-modal"></button>
	<button id="toggle" data-kunena-dialog-toggle="p"><i id="icon"></i></button>
	<dialog id="d" closedby="any"><button id="close" type="button" commandfor="d" command="close" value="yes"></button></dialog>
	<dialog id="p"><input type="hidden"><input id="first"></dialog>
	<form><button id="nottype" commandfor="d" command="show-modal"></button><button id="reset" type="button" data-kunena-dialog-close="p"></button></form>`;

test('dialog: the command buttons open and close a modal where the browser does not', () => {
	const page = openPage(DIALOGS).run(js('dialog'));
	const dialog = page.byId('d');

	page.byId('open').click();
	assert.deepEqual([dialog.open, dialog.modal], [true, true]);
	page.byId('close').click();
	assert.deepEqual([dialog.open, dialog.returnValue], [false, 'yes']);
	page.byId('nottype').click();
	assert.equal(dialog.open, false, 'a submit button sends its form');
});

test('dialog: a panel opens on its first field, and its button tells whether it is open', () => {
	const page = openPage(DIALOGS).run(js('dialog'));
	const toggle = page.byId('toggle');

	page.byId('icon').click();
	assert.equal(page.byId('p').open, true);
	assert.equal(page.document.activeElement, page.byId('first'));
	assert.equal(toggle.getAttribute('aria-expanded'), 'true');
	page.byId('reset').click();
	assert.equal(page.byId('p').open, false);
	assert.equal(page.byId('reset').clicked.defaultPrevented, false, 'the button still does its own work');
	assert.equal(toggle.getAttribute('aria-expanded'), 'false');
});

test('dialog: a click on the backdrop closes it, a selection which ends there does not', () => {
	const page = openPage(DIALOGS).run(js('dialog'));
	const dialog = page.byId('d');
	const click = (from, to) => {
		page.fire(dialog, 'pointerdown', { clientX: from, clientY: 200 });
		page.fire(dialog, 'pointerup', { clientX: to, clientY: 200 });

		return dialog.open;
	};

	page.byId('open').click();
	assert.equal(click(200, 50), true);
	assert.equal(click(50, 200), true);
	assert.equal(click(50, 60), false);
});

test('dialog: a dialog which can refuse to close is asked', () => {
	const page = openPage(DIALOGS).run(js('dialog'));
	const asked = [];

	page.byId('d').requestClose = (value) => asked.push(value);
	page.byId('open').click();
	page.byId('close').setAttribute('command', 'request-close');
	page.byId('close').click();
	assert.deepEqual([asked, page.byId('d').open], [['yes'], true]);
});

/* ---- poll.js ---- */

const POLL = `<div id="poll-results" hidden>r</div><button id="kpoll_go_results"></button><button id="kpoll_hide_results" hidden></button>
	<span id="kpoll-moreusers-span">few</span><a id="more" class="link-show-extra-users" href="#"></a>
	<div id="kpoll-moreusers" hidden>all</div><a id="kpoll-lessusers" class="link-show-extra-users link-show-more" href="#"></a>`;

test('poll: the results open and close, with one of the two buttons', () => {
	const page = openPage(POLL).run(js('poll'));
	const state = () => ['poll-results', 'kpoll_go_results', 'kpoll_hide_results'].map((id) => page.visible(page.byId(id)));

	page.byId('kpoll_go_results').click();
	assert.deepEqual(state(), [true, false, true]);
	assert.equal(page.document.activeElement, page.byId('kpoll_hide_results'), 'the focus goes to the button in its place');
	page.byId('kpoll_hide_results').click();
	assert.deepEqual(state(), [false, true, false]);
	assert.equal(page.document.activeElement, page.byId('kpoll_go_results'));
});

test('poll: all the voters take the place of the first ones', () => {
	const page = openPage(POLL).run(js('poll'));

	page.byId('more').click();
	assert.deepEqual(['kpoll-moreusers-span', 'kpoll-moreusers', 'more'].map((id) => page.visible(page.byId(id))), [false, true, false]);
	assert.equal(page.byId('more').clicked.defaultPrevented, true);
});

/* ---- localstorage.js ---- */

const COLLAPSE = `<div id="kunena"><button data-bs-toggle="collapse" data-bs-target="#s1"></button><div id="s1" class="collapse show"></div>
	<button data-bs-toggle="collapse" data-bs-target="#search"></button><div id="search" class="collapse"></div>
	<div class="alert-dismissible" id="note"></div><button id="clear-kunena-storage-button"></button></div>`;

test('localstorage: a closed section and a closed note stay closed, the search keeps no state', () => {
	const first = openPage(COLLAPSE).run(js('localstorage')).loaded();

	first.fire(first.byId('s1'), 'hidden.bs.collapse');
	first.fire(first.byId('search'), 'shown.bs.collapse');
	first.fire(first.byId('note'), 'closed.bs.alert');
	assert.deepEqual(Object.keys(first.localStorage.values()), ['kunena-collapse-state-#s1', 'kunena-alert-dismissed-note']);

	const again = openPage(COLLAPSE, { stored: first.localStorage.values() }).run(js('localstorage')).loaded();

	assert.equal(again.byId('s1').classList.contains('show'), false);
	assert.equal(again.find('button').getAttribute('aria-expanded'), 'false');
	assert.equal(again.byId('note').classList.contains('d-none'), true);
});

test('localstorage: a closed poll does not close the polls of the other topics', () => {
	const page = openPage('<div id="kunena"><button data-bs-toggle="collapse" data-bs-target="#poll-results"></button><div id="poll-results" class="collapse show"></div></div>').run(js('localstorage')).loaded();

	page.fire(page.byId('poll-results'), 'hidden.bs.collapse');
	assert.deepEqual(page.localStorage.values(), {});
});

test('localstorage: the filters of a list are open for a filtered address, whatever was done with them before', () => {
	const page = openPage('<div id="kunena"><button data-bs-toggle="collapse" data-bs-target="#ktopicsfilter-panel"></button><div id="ktopicsfilter-panel" class="collapse show"></div></div>',
		{ stored: { 'kunena-collapse-state-#ktopicsfilter-panel': 'hide' } }).run(js('localstorage')).loaded();

	assert.equal(page.byId('ktopicsfilter-panel').classList.contains('show'), true);
});

test('localstorage: the menu of the site template is not a part of the forum', () => {
	const page = openPage('<button data-bs-toggle="collapse" data-bs-target="#navbar1"></button><div id="navbar1" class="collapse"></div><div id="kunena"></div>').run(js('localstorage')).loaded();

	page.fire(page.byId('navbar1'), 'shown.bs.collapse');
	assert.deepEqual(page.localStorage.values(), {}, 'the menu which was opened once was open on every page of the forum');
});

test('localstorage: the button and the address clear what is of Kunena only', () => {
	const stored = { 'kunena-a': '1', 'kunena-b': '2', other: '3' };
	const button = openPage(COLLAPSE, { stored }).run(js('localstorage')).loaded();
	const address = openPage(COLLAPSE, { stored, url: 'http://localhost/?clear-kunena-localstorage=true' }).run(js('localstorage')).loaded();

	button.byId('clear-kunena-storage-button').click();
	assert.deepEqual(button.localStorage.values(), { other: '3' });
	assert.equal(button.byId('clear-kunena-storage-button').textContent, 'COM_KUNENA_CLEARED', 'the user sees that it is done');
	assert.deepEqual(address.localStorage.values(), { other: '3' });
});

test('localstorage: nothing happens when the browser blocks its storage', () => {
	const page = openPage(COLLAPSE, { blocked: true }).run(js('localstorage')).loaded();

	page.fire(page.byId('s1'), 'hidden.bs.collapse');
	assert.equal(page.byId('s1').classList.contains('show'), true);
});

/* ---- highlight-code.js, profile-tab.js, the embeds ---- */

test('highlight-code: the code of the messages in a known language, each block once', () => {
	const done = [];
	const code = (name, more = '') => `<pre class="bbcode_code_body"><code class="language-${name}"${more}></code></pre>`;

	openPage(`${code('php')}${code('klingon')}${code('css', ' data-highlighted="yes"')}<pre><code class="language-php"></code></pre>`, {
		globals: { hljs: { getLanguage: (name) => name !== 'klingon', highlightElement: (block) => done.push(block.className) } },
	}).run(js('highlight-code'));
	assert.deepEqual(done, ['language-php']);
});

test('profile-tab: the address opens a tab, another name changes nothing', () => {
	const shown = [];
	const html = '<div class="nav-tabs"><button id="t" data-bs-target="#banuser"></button></div>';
	const globals = { bootstrap: { Tab: { getOrCreateInstance: (tab) => ({ show: () => shown.push(tab.id) }) } } };

	openPage(html, { globals, url: 'http://localhost/profile#banuser' }).run(js('profile-tab'));
	assert.deepEqual(shown, ['t']);

	const page = openPage(html, { globals, url: 'http://localhost/profile#"],body' }).run(js('profile-tab'));

	assert.deepEqual(shown, ['t']);
	page.location.hash = '#banuser';
	page.fire(page.window, 'hashchange');
	assert.deepEqual(shown, ['t', 't']);
});

test('profile-tab: a refused field in a hidden tab of the profile form opens its tab', () => {
	const shown = [];
	const html = '<form id="kuserform"><ul id="UserEdit"><li><a id="t1" href="#editprofile"></a></li></ul>'
		+ '<div class="tab-pane active" id="edituser"><input id="email"></div><div class="tab-pane" id="editprofile"><input id="birth"><input id="other"></div></form>';
	const globals = { bootstrap: { Tab: { getOrCreateInstance: (tab) => ({ show: () => shown.push(tab.id) }) } } };
	const page = openPage(html, { globals }).run(js('profile-tab'));

	page.fire(page.byId('email'), 'invalid');
	assert.deepEqual(shown, []);
	page.fire(page.byId('birth'), 'invalid');
	page.fire(page.byId('other'), 'invalid');
	assert.deepEqual(shown, ['t1']);
	assert.match(readFileSync(new URL('../../../src/site/template/aurelia/layouts/user/edit/profile/default.php', import.meta.url), 'utf8'), /type="text" inputmode="url" name="websiteurl"/);
});

test('bluesky-embed: the frame gets the height which its own post sends, within limits', () => {
	const page = openPage('<iframe class="kunena-bluesky" data-bluesky-id="0123456789ab"></iframe>').run(js('bluesky-embed'));
	const send = (data, origin = 'https://embed.bsky.app') => {
		page.fire(page.window, 'message', { origin, data });

		return page.find('iframe').style.height;
	};

	assert.equal(send({ id: '0123456789ab', height: 300 }, 'https://evil.example'), undefined);
	assert.equal(send({ id: '"],body', height: 300 }), undefined);
	assert.equal(send({ id: '0123456789ab', height: -5 }), undefined);
	assert.equal(send({ id: '0123456789ab', height: 300.2 }), '301px');
	assert.equal(send({ id: '0123456789ab', height: 99999 }), '5000px');
});

test('tweet-load: the tweet takes the place of its link, which stays when it cannot be read', async () => {
	const page = openPage(['a', 'b', 'c'].map((id) => `<div id="${id}" class="kunena-tweet-load" data-tweet-url="/${id}">link</div>`).join(''), {
		server: (request) => ({ '/a': { html: '<p>tweet</p>' }, '/b': { html: ' ' }, '/c': 500 }[request.path]),
	}).run(js('tweet-load')).loaded();

	await settle();
	assert.deepEqual(page.texts('div'), ['tweet', 'link', 'link']);
	assert.equal(page.byId('a').className, '');
});

test('dialog: a panel whose first field is disabled opens on the next one', () => {
	const page = openPage('<button id="t" data-kunena-dialog-toggle="p"></button><dialog id="p"><input type="text" id="subject" disabled><textarea id="text"></textarea></dialog>').run(js('dialog'));

	page.byId('t').click();
	assert.equal(page.document.activeElement?.id, 'text');
});

test('forumjump: a list which could not be loaded is loaded again when it is used', async () => {
	let answer = 503;
	const page = openPage('<select data-kunena-jump="/jump"><option value="0">Forum top</option></select>', {
		server: () => answer,
		globals: { IntersectionObserver: class { constructor(seen) { this.seen = seen; } observe(target) { this.seen([{ isIntersecting: true, target }]); } unobserve() {} } },
	});
	const list = page.find('select');

	page.context({ IntersectionObserver: page.window.IntersectionObserver });
	page.document.createDocumentFragment = () => page.document.createElement('optgroup');
	page.context({ Option: function (text, value) { const option = page.document.createElement('option'); option.textContent = text; option.setAttribute('value', value); return option; } });
	page.run(js('forumjump')).loaded();
	await page.wait(10);
	assert.equal(page.requests.length, 1);
	answer = [['3', 'Cats', false]];
	page.fire(list, 'focus');
	await page.wait(10);
	assert.equal(page.requests.length, 2);
	assert.deepEqual(page.texts('option'), ['Forum top', 'Cats']);
});
