/**
 * The pages of a topic, the notifications and the small scripts of the template (src/site/template/aurelia/assets/js): topic.js,
 * multiquote.js, topicnew.js, notifications.js, categoryanchor.js, tooltips.js, search.js, profile.js, offcanvas.js. Run: npm run test:js
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { lateAnswer, openPage, settle } from '../support/page.mjs';

const js = (name) => `src/site/template/aurelia/assets/js/${name}.js`;

/* ---- topic.js ---- */

test('topic: more and less of a profile take the place of each other', () => {
	const page = openPage('<div><button type="button" class="heading heading-less" id="less" hidden>less</button><button type="button" class="heading" id="more">more</button><div class="content" hidden>c</div></div>').run(js('topic'));
	const state = () => ['less', 'more'].map((id) => page.visible(page.byId(id))).concat(page.visible(page.find('.content')));

	page.byId('more').click();
	assert.deepEqual(state(), [true, false, true]);
	assert.equal(page.document.activeElement?.id, 'less');
	page.byId('less').click();
	assert.deepEqual(state(), [false, true, false]);
});

const MODERATE = `<form><input name="id" value="12"><select id="kmod_categories"><option value="1">A</option><option value="2">B</option><option value="3">C</option></select>
	<select id="kmod_topics"><option value="-2">Do not move</option><option value="0">New topic</option><option value="-1">Enter an id</option><option value="5">Five</option></select>
	<div id="kmod_subject" class="kmod-moveoption">s</div><div id="kmod_targetid">t</div><div id="option" class="kmod-moveoption">o</div></form>`;

test('topic: the fields of a move follow the chosen topic', () => {
	const page = openPage(MODERATE).run(js('topic'));
	const shown = (value) => {
		page.choose(page.byId('kmod_topics'), value);

		return ['kmod_subject', 'kmod_targetid', 'option'].map((id) => page.visible(page.byId(id)));
	};

	assert.deepEqual(shown('0'), [true, false, true]);
	assert.deepEqual(shown('-1'), [false, true, true]);
	assert.deepEqual(shown('5'), [false, false, true]);
	assert.deepEqual(shown('-2'), [false, false, false]);
});

test('topic: another category lists its topics, without the moderated one, and the last category wins', async () => {
	const late = lateAnswer();
	const page = openPage(MODERATE, {
		globals: { kunena_url_ajax: '/topics?x=1' },
		server: (request) => (request.query.catid === '2' ? late.answer : { topiclist: [{ id: 12, subject: 'Itself' }, { id: 7, subject: '<i>Seven</i>' }] }),
	}).run(js('topic'));

	page.choose(page.byId('kmod_categories'), '2');
	page.choose(page.byId('kmod_categories'), '3');
	await settle();
	late.send({ topiclist: [{ id: 8, subject: 'Eight' }] });
	await settle();
	assert.deepEqual(page.texts('#kmod_topics option'), ['Do not move', 'New topic', 'Enter an id', '<i>Seven</i>']);
	assert.equal(page.byId('kmod_topics').value, '0', 'a move into another category');
	assert.equal(page.visible(page.byId('kmod_subject')), true);
});

test('topic: another category after a topic was chosen shows the fields of the choice which is left', async () => {
	const page = openPage(MODERATE.replace('<option value="-2">Do not move</option>', ''), { globals: { kunena_url_ajax: '/topics?x=1' }, server: () => ({ topiclist: [] }) }).run(js('topic'));

	page.choose(page.byId('kmod_topics'), '5');
	assert.equal(page.visible(page.byId('kmod_subject')), false);
	page.choose(page.byId('kmod_categories'), '2');
	await settle();
	assert.equal(page.byId('kmod_topics').value, '0');
	assert.equal(page.visible(page.byId('kmod_subject')), true);
});

/* ---- multiquote.js ---- */

const quotes = (more = {}) => openPage(`<div data-kmultiquote-url="/reply?id=3" data-kmultiquote-topic="3" data-kmultiquote-max="2"></div>
	${[11, 12, 13].map((id) => `<button class="kmultiquote" id="q${id}" data-kmultiquote="${id}"></button>`).join('')}`, {
	texts: { COM_KUNENA_MULTIQUOTE_REPLY: 'Reply to %d', COM_KUNENA_MULTIQUOTE_REPLY_1: 'Reply to 1' }, ...more,
}).run(js('multiquote')).loaded();

test('multiquote: the chosen messages go to the reply, in their order and up to the maximum', () => {
	const page = quotes();
	const reply = page.find('.kmultiquote-reply');

	assert.equal(page.find('.kmultiquote-bar').hidden, true);
	page.byId('q12').click();
	assert.equal(reply.textContent, 'Reply to 1');
	page.byId('q11').click();
	page.byId('q13').click();
	assert.equal(reply.textContent, 'Reply to 2');
	assert.equal(reply.href, 'http://localhost/reply?id=3&quotes=12,11');
	assert.deepEqual(page.all('.kmultiquote').map((button) => button.getAttribute('aria-pressed')), ['true', 'true', 'false']);
	page.byId('q12').click();
	assert.equal(reply.href, 'http://localhost/reply?id=3&quotes=11');
});

test('multiquote: the choice stays on the other pages of the topic until the reply or Clear', () => {
	const next = quotes({ stored: { 'kunena.multiquote.3': '[11,"x",-4]' } });

	assert.equal(next.find('.kmultiquote-reply').textContent, 'Reply to 1');
	next.find('.kmultiquote-reply').click();
	assert.deepEqual(next.sessionStorage.values(), {});

	const cleared = quotes({ stored: { 'kunena.multiquote.3': '[11]' } });

	cleared.find('.kmultiquote-clear').click();
	assert.equal(cleared.find('.kmultiquote-bar').hidden, true);
	assert.deepEqual(cleared.sessionStorage.values(), {});
	assert.equal(quotes({ stored: { 'kunena.multiquote.3': '{broken' } }).find('.kmultiquote-bar').hidden, true);

	const blocked = quotes({ blocked: true });

	blocked.byId('q11').click();
	assert.equal(blocked.find('.kmultiquote-bar').hidden, false);
});

test('multiquote: a page which the browser gives back has the choice of the other pages', () => {
	const page = quotes({ stored: { 'kunena.multiquote.3': '[11]' } });

	page.sessionStorage.setItem('kunena.multiquote.3', '[12]');
	page.fire(page.window, 'pageshow', { persisted: true });
	page.byId('q13').click();
	assert.equal(page.find('.kmultiquote-reply').href, 'http://localhost/reply?id=3&quotes=12,13');
});

/* ---- topicnew.js ---- */

test('topicnew: new replies are told in the page and in the title, once', async () => {
	let answer = { data: { count: 0 } };
	const page = openPage('<div class="kunena-topic-item"></div>', {
		server: () => answer, options: { 'com_kunena.topicnew': { url: '/new', interval: 1 } }, texts: { COM_KUNENA_TOPIC_NEW_REPLIES: '%d new replies' },
	});

	page.document.title = 'My topic';
	page.run(js('topicnew'));
	await page.wait(10000);
	assert.equal(page.requests.length, 1);
	assert.equal(page.find('.ktopic-new-replies').hidden, true);
	answer = { data: { count: 2, url: '/topic#12' } };
	await page.wait(20000);
	assert.equal(page.document.title, '(2) My topic');
	assert.equal(page.find('[role="status"]').textContent, '2 new replies');
	assert.equal(page.find('.ktopic-new-replies a').href, 'http://localhost/topic#12');
	answer = 500;
	await page.wait(10000);
	assert.equal(page.document.title, '(2) My topic', 'a failed question changes nothing');
	page.hide(true);
	await page.wait(60000);
	assert.equal(page.requests.length, 4);
});

test('topicnew: the title has one number, not the one of the inbox too', async () => {
	const page = openPage('<div class="kunena-topic-item"></div>', {
		server: () => ({ data: { count: 2, url: '/topic#12' } }),
		options: { 'com_kunena.topicnew': { url: '/new', interval: 10 }, 'plg_kunena_inbox.toast': { unread: 3 } },
	});

	page.document.title = '(3) (2024) My topic';
	page.run(js('topicnew'));
	await page.wait(10000);
	assert.equal(page.document.title, '(2) (2024) My topic');
});

test('topicnew: Show loads the page again when the new reply is on it', async () => {
	for (const [url, reloads] of [['/topic#12', true], ['/topic?start=20#12', false]]) {
		const page = openPage('<div class="kunena-topic-item"></div>', {
			url: 'http://localhost/topic', server: () => ({ data: { count: 1, url } }), options: { 'com_kunena.topicnew': { url: '/new', interval: 10 } },
		}).run(js('topicnew'));

		await page.wait(10000);

		const click = page.fire(page.find('.ktopic-new-replies a'), 'click');

		assert.equal(click.defaultPrevented, reloads, url);
		assert.deepEqual(page.location.visited, reloads ? ['http://localhost/topic#12', 'reload'] : [], url);
	}
});

/* ---- notifications.js ---- */

const item = (id, more = {}) => ({ id, type: 'reply', title: `Reply ${id}`, topic: 'Topic', url: `/m${id}`, ...more });

const notified = async (answers, more = {}) => {
	const page = openPage('', { server: () => answers.shift() ?? { enabled: true, items: [], cursor: 0 }, options: { 'com_kunena.notifications': { url: '/notify?x=1', interval: 10, userid: 4, labels: { more: '%d more' } } }, ...more }).run(js('notifications'));

	await settle();

	return page;
};

test('notifications: each one is shown once, as a text, also when the next answer has it again', async () => {
	const page = await notified([
		{ enabled: true, items: [], cursor: 5 }, { enabled: true, items: [item(6, { title: '<b>x</b>', excerpt: 'Text' })], cursor: 6, more: 3 }, { enabled: true, items: [item(6), item(7)], cursor: 7 },
	]);

	assert.equal(page.byId('kunena-notify'), null);
	await page.wait(10000);
	assert.deepEqual(page.requests.map((request) => request.query.after), ['0', '5']);
	assert.deepEqual(page.texts('.kunena-notify-title'), ['<b>x</b>']);
	assert.deepEqual(page.texts('.kunena-notify-more'), ['3 more']);
	await page.wait(10000);
	assert.deepEqual(page.localStorage.values(), { 'kunena.notify.4': '7' });
	assert.ok(page.texts('.kunena-notify-title').includes('Reply 7'));
	assert.ok(!page.texts('.kunena-notify-title').includes('Reply 6'));
});

test('notifications: the server gets the cursor also when the address has a suffix and no parameters', async () => {
	const page = await notified([{ enabled: true, items: [], cursor: 5 }], {
		options: { 'com_kunena.notifications': { url: '/forum/user/task-notifications.json', interval: 10, userid: 4, labels: {} } },
	});

	await page.wait(10000);
	assert.deepEqual(page.requests.map((request) => request.query.after), ['0', '5']);
});

test('notifications: what another tab showed is not shown again', async () => {
	const late = lateAnswer();
	const page = await notified([late.answer], { stored: { 'kunena.notify.4': '5' } });

	page.localStorage.setItem('kunena.notify.4', '6');
	late.send({ enabled: true, items: [item(6), item(7)], cursor: 7 });
	await settle();
	assert.deepEqual(page.texts('.kunena-notify-title'), ['Reply 7']);
});

test('notifications: they work without the storage of the browser', async () => {
	const page = await notified([{ enabled: true, items: [], cursor: 5 }, { enabled: true, items: [item(6)], cursor: 6 }], { blocked: true });

	await page.wait(10000);
	assert.equal(page.requests[1].query.after, '5');
	assert.deepEqual(page.texts('.kunena-notify-title'), ['Reply 6']);
});

test('notifications: one goes by itself, not while the pointer is on it', async () => {
	const page = await notified([{ enabled: true, items: [item(6), item(7)], cursor: 7 }]);
	const [first, second] = page.all('.kunena-notify-toast');

	page.fire(second, 'mouseenter');
	await page.wait(10300);
	assert.deepEqual([first.isConnected, second.isConnected], [false, true]);
	page.fire(second, 'mouseleave');
	await page.wait(10300);
	assert.equal(second.isConnected, false);
});

test('notifications: one stays while the keyboard is on it', async () => {
	const page = await notified([{ enabled: true, items: [item(6)], cursor: 6 }]);
	const link = page.find('.kunena-notify-toast a');

	link.focus();
	page.fire(page.find('.kunena-notify-toast'), 'mouseenter');
	page.fire(page.find('.kunena-notify-toast'), 'mouseleave');
	await page.wait(20000);
	assert.equal(link.isConnected, true);
	link.blur();
	await page.wait(10300);
	assert.equal(link.isConnected, false);
});

/** A page with one popup, with this time of the option "Hide after"; the poll is slower than the test. */
const hiddenAfter = (hideAfter, more = {}) => notified([{ enabled: true, items: [item(6)], cursor: 6, ...more }], {
	options: { 'com_kunena.notifications': { url: '/notify?x=1', interval: 3600, hideAfter, userid: 4, labels: { more: '%d more' } } },
});

test('notifications: without a valid time one goes after 10 seconds', async () => {
	for (const value of [undefined, null, '', 'x', -5]) {
		const page = await hiddenAfter(value);

		await page.wait(9999);
		assert.equal(page.all('.kunena-notify-toast:not(.kunena-notify-out)').length, 1, String(value));
		await page.wait(301);
		assert.equal(page.all('.kunena-notify-toast').length, 0, String(value));
	}
});

test('notifications: one goes after the time of the option', async () => {
	const page = await hiddenAfter(20);

	await page.wait(15000);
	assert.equal(page.all('.kunena-notify-toast:not(.kunena-notify-out)').length, 1);
	await page.wait(5300);
	assert.equal(page.all('.kunena-notify-toast').length, 0);
});

test('notifications: with 0 one stays until it is closed, the number of the others goes', async () => {
	for (const value of [0, '0']) {
		const page = await hiddenAfter(value, { more: 3 });
		const toast = page.find('.kunena-notify-toast');

		assert.deepEqual(page.texts('.kunena-notify-more'), ['3 more']);
		await page.wait(10000);
		assert.deepEqual(page.texts('.kunena-notify-more'), []);
		await page.wait(590000);
		assert.equal(page.all('.kunena-notify-toast:not(.kunena-notify-out)').length, 1);
		page.fire(toast, 'mouseenter');
		page.fire(toast, 'mouseleave');
		page.find('.kunena-notify-open').focus();
		page.find('.kunena-notify-open').blur();
		await page.wait(600000);
		assert.equal(page.all('.kunena-notify-toast:not(.kunena-notify-out)').length, 1);
		page.find('.kunena-notify-close').click();
		await page.wait(300);
		assert.equal(toast.isConnected, false);
	}
});

/* ---- The small ones ---- */

test('categoryanchor: the address goes to the category and opens its section first', async () => {
	const html = '<h2 id="category-header1">S</h2><div class="collapse" id="section1"><table><tbody><tr id="category7"><td>x</td></tr></tbody></table></div>';
	const opened = [];
	const page = openPage(html, { url: 'http://localhost/forum#7', globals: { bootstrap: { Collapse: { getOrCreateInstance: (body) => ({ show: () => opened.push(body.id) }) } } } }).run(js('categoryanchor'));
	const target = page.byId('category7');

	assert.deepEqual([opened, target.scrolled], [['section1'], undefined]);
	page.fire(page.byId('section1'), 'shown.bs.collapse');
	assert.equal(target.scrolled, 1);
	assert.equal(openPage(html, { url: 'http://localhost/forum#section1' }).run(js('categoryanchor')).byId('category-header1').scrolled, 1);

	const without = openPage(html, { url: 'http://localhost/forum#category7' }).run(js('categoryanchor'));

	assert.deepEqual([without.byId('section1').classList.contains('show'), without.byId('category7').scrolled], [true, 1]);
});

test('tooltips: the titles of the forum become tooltips or go away, others stay', () => {
	const html = `<a id="site" title="Site">x</a><div id="kunena"><a id="a" title="Profile"><img id="b" title="Avatar"></a>
		<button id="c" title="Menu" data-bs-toggle="dropdown"></button><div class="sceditor-container"><a id="d" title="Bold">b</a></div></div>`;
	const titles = (on) => {
		const made = [];
		const page = openPage(html, { options: { 'com_kunena.tooltips': on }, globals: { bootstrap: { Tooltip: Object.assign(function () {}, { getOrCreateInstance: (element) => made.push(element.id) }) } } }).run(js('tooltips')).loaded();

		return [['site', 'a', 'b', 'c', 'd'].map((id) => page.byId(id).title), made];
	};

	assert.deepEqual(titles('1'), [['Site', 'Profile', '', 'Menu', 'Bold'], ['a']]);
	assert.deepEqual(titles('0'), [['Site', '', '', 'Menu', 'Bold'], []]);
});

test('search: the names of the users in their field, and the form folded over the results', () => {
	const calls = [];
	const globals = {
		KunenaUserAutocomplete: { attach: (input, { url }) => calls.push([input.id, url]) },
		bootstrap: { Collapse: { getOrCreateInstance: (form) => ({ hide: () => calls.push([form.id, 'hidden']) }) } },
	};
	const open = (result) => openPage(`<form id="search"><input id="kusersearch"></form>${result}`, { globals, options: { 'com_kunena.usersearch_url': '/users' } }).run(js('search'));

	open('');
	assert.deepEqual(calls, [['kusersearch', '/users']]);
	open('<div class="kunena-search-result">r</div>');
	assert.deepEqual(calls.at(-1), ['search', 'hidden']);
});

test('profile, offcanvas: Bootstrap opens the tab of the avatar when it is asked for, and knows the side menus', () => {
	const calls = [];
	const make = (name) => ({ getOrCreateInstance: (element) => {
		calls.push([name, element.id]);

		return { show() {} };
	} });
	const globals = { bootstrap: { Tab: make('tab'), Offcanvas: make('offcanvas') } };
	const html = '<div class="nav-tabs"><a id="t" href="#editavatar">A</a></div><div class="offcanvas" id="o"></div>';

	['false', undefined, '{broken'].forEach((avatartab) => openPage(html, { globals, options: { 'com_kunena.avatartab': avatartab } }).run(js('profile')));
	assert.deepEqual(calls, []);
	openPage(html, { globals, options: { 'com_kunena.avatartab': 'true' } }).run(js('profile')).run(js('offcanvas')).loaded();
	assert.deepEqual(calls, [['tab', 't'], ['offcanvas', 'o']]);
});

test('topic: a heading of the site template beside the forum stays', () => {
	const page = openPage('<div class="heading" id="site">News</div><div class="content" id="text">t</div><div id="kunena"><div><button class="heading heading-less" id="less" hidden>less</button><button class="heading" id="more">more</button><div class="content" hidden>c</div></div></div>').run(js('topic'));

	page.byId('site').click();
	assert.equal(page.visible(page.byId('site')), true);
	assert.equal(page.visible(page.byId('text')), true);
	page.byId('more').click();
	assert.equal(page.visible(page.byId('less')), true);
});

test('notifications: a cursor after the last message of the forum starts again', async () => {
	const page = await notified([{ enabled: true, items: [], cursor: 50 }, { enabled: true, items: [item(51)], cursor: 51 }], { stored: { 'kunena.notify.4': '900' } });

	await page.wait(10000);
	assert.equal(page.requests[1].query.after, '50');
	assert.deepEqual(page.texts('.kunena-notify-title'), ['Reply 51']);
});

test('notifications: another forum of the same host has its own cursor', async () => {
	const options = { 'com_kunena.notifications': { url: '/notify?x=1', interval: 10, userid: 4 }, 'system.paths': { root: '/forum' } };
	const page = await notified([{ enabled: true, items: [], cursor: 50 }], { options, stored: { 'kunena.notify.4': '900' } });

	assert.deepEqual(page.localStorage.values(), { 'kunena.notify.4': '900', 'kunena.notify.4/forum': '50' });
});
