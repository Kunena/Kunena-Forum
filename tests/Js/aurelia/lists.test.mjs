/**
 * The lists of the forum (src/site/template/aurelia/assets/js): topiclist.js, categorylist.js, modlog.js, main.js, whoisonline.js.
 * Run: npm run test:js
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { lateAnswer, openPage, settle } from '../support/page.mjs';

const js = (name) => `src/site/template/aurelia/assets/js/${name}.js`;

/* ---- topiclist.js ---- */

const row = (id, post, text = `Topic ${id}`, more = '') => `<tr data-topic-id="${id}" data-last-post="${post}"><td><input type="checkbox" class="kcheck">${text}${more}</td></tr>`;
const topics = (rows, { count = 2, unread = 1 } = {}) => `
	<form id="ktopicsfilter" action="/forum/recent?old=1"><input type="search" name="subject" id="subject"><input name="author">
		<select name="catid" id="catid"><option value="0">All</option><option value="3">News</option></select>
		<select name="lang" id="lang" data-default="nl"><option value="">All</option><option value="nl">NL</option></select>
		<a id="reset" data-ktopics-reset href="/forum/recent">Reset</a></form>
	<span data-ktopics-count>${count}</span><span data-ktopics-unread>${unread}</span>
	<div data-ktopics-pagination><a id="page2" href="/forum/recent?start=20">2</a></div>
	<form id="ktopicsform"><table><tbody class="topic-list">${rows.join('')}</tbody></table></form>`;

const topicList = (rows, fresh = rows, more = {}) => {
	const page = openPage(topics(rows), { server: () => topics(fresh(), { count: 9, unread: 7 }), options: { 'com_kunena.topiclist': { interval: 30 } }, ...more }).run(js('topiclist'));

	page.blinking = () => page.all('.kunena-topic-blink').map((one) => one.dataset.topicId);

	return page;
};

test('topiclist: a new topic and a topic with a new message blink', async () => {
	const page = topicList([row(1, 10), row(2, 20)], () => [row(3, 30), row(1, 11), row(2, 20)]);

	await page.wait(29000);
	assert.equal(page.requests.length, 0);
	await page.wait(1000);
	assert.equal(page.requests[0].headers['X-Kunena-Background'], '1', 'a refresh is no visit of the member');
	assert.deepEqual(page.all('tr').map((one) => one.dataset.topicId), ['3', '1', '2']);
	assert.deepEqual(page.blinking(), ['3', '1']);
	assert.equal(page.find('[data-ktopics-unread]').textContent, '7');
});

test('topiclist: without news only the times move on, and nothing blinks', async () => {
	const page = topicList([row(1, 10, 'now'), row(2, 20, 'then')], () => [row(1, 10, '1 minute ago'), row(2, 20, 'then')]);
	const second = page.all('tr')[1];

	await page.wait(30000);
	assert.deepEqual(page.texts('tr'), ['1 minute ago', 'then']);
	assert.equal(page.all('tr')[1], second, 'a row which is the same stays');
	assert.deepEqual(page.blinking(), []);
});

test('topiclist: no refresh while somebody uses the list or the tab is in the background', async () => {
	const page = topicList([row(1, 10)], () => [row(1, 11)]);
	const box = page.find('.kcheck');

	box.checked = true;
	await page.wait(30000);
	box.checked = false;
	page.byId('subject').focus();
	await page.wait(30000);
	page.byId('subject').blur();
	page.hide(true);
	await page.wait(30000);
	assert.equal(page.requests.length, 0);
	page.hide(false);
	await settle();
	assert.equal(page.requests.length, 1, 'a tab which comes back asks at once');
});

test('topiclist: a box which is checked while the list is on its way keeps the list', async () => {
	const late = lateAnswer();
	const page = topicList([row(1, 10)], () => [], { server: () => late.answer });

	await page.wait(30000);
	page.find('.kcheck').checked = true;
	late.send(topics([row(2, 20)]));
	await settle();
	assert.deepEqual(page.all('tr').map((one) => one.dataset.topicId), ['1']);
});

test('topiclist: the filters load the list of their address, with the empty ones left out', async () => {
	const page = topicList([row(1, 10)], () => [row(5, 50)]);

	page.type(page.byId('subject'), ' hello ');
	page.type(page.byId('subject'), ' hello & ');
	await page.wait(400);
	assert.deepEqual(page.requests.map((request) => request.url), ['http://localhost/forum/recent?subject=hello+%26']);
	page.choose(page.byId('catid'), '3');
	await settle();
	assert.equal(page.requests.at(-1).url, 'http://localhost/forum/recent?subject=hello+%26&catid=3');
	assert.deepEqual(page.history, page.requests.map((request) => request.url));
	assert.deepEqual([page.find('tr').dataset.topicId, page.find('[data-ktopics-count]').textContent], ['5', '9']);
});

test('topiclist: another period keeps the filters', async () => {
	const page = openPage('<form name="timeselect" action="/forum/recent"></form>' + topics([row(1, 10)]), {
		server: () => topics([row(5, 50)]), options: { 'com_kunena.topiclist': { interval: 30 } },
	}).run(js('topiclist'));

	page.choose(page.byId('catid'), '3');
	await settle();
	assert.equal(page.find('form[name="timeselect"]').getAttribute('action'), page.requests.at(-1).url);
	assert.equal(page.requests.at(-1).query.catid, '3');

	page.byId('page2').click();
	await settle();
	assert.match(page.requests.at(-1).url, /start=/);
	assert.doesNotMatch(page.find('form[name="timeselect"]').getAttribute('action'), /start=/);
});

test('topiclist: a refresh which ends while a filter is on its way does not let the next one start', async () => {
	const answers = [lateAnswer(), lateAnswer()];
	let asked = 0;
	const page = topicList([row(1, 10)], () => [], { server: () => answers[asked++]?.answer ?? topics([row(1, 10), row(2, 20)]) });

	await page.wait(60000);
	page.choose(page.byId('catid'), '3');
	page.byId('catid').blur();
	answers[0].send(topics([row(1, 10)]));
	await settle();
	await page.wait(60000);
	assert.equal(page.requests.length, 2);
	answers[1].send(topics([row(7, 70)]));
	await settle();
	assert.deepEqual(page.all('tr[data-topic-id]').map((line) => line.dataset.topicId), ['7']);
});

test('topiclist: another page is not ticked, nor the box for all its topics', async () => {
	const page = topicList([row(1, 10)], () => [row(5, 50)], { server: () => topics([row(5, 50)]).replace('<table>', '<input type="checkbox" class="kcheckall"><table>') });
	const all = Object.assign(page.document.createElement('input'), { type: 'checkbox', className: 'kcheckall', checked: true });

	page.byId('ktopicsform').append(all);
	page.byId('page2').click();
	await settle();
	assert.equal(page.find('tr').dataset.topicId, '5');
	assert.equal(all.checked, false);
});

test('topiclist: only the list of the newest filter is shown', async () => {
	const late = lateAnswer();
	const page = topicList([row(1, 10)], () => [], { server: (request) => (request.query.catid ? topics([row(3, 30)]) : late.answer) });

	page.type(page.byId('subject'), 'slow');
	await page.wait(400);
	page.choose(page.byId('catid'), '3');
	await settle();
	late.send(topics([row(2, 20)]));
	await settle();
	assert.equal(page.find('tr').dataset.topicId, '3');
	assert.equal(page.history.length, 1);
});

test('topiclist: Reset, a page of the list, and Back', async () => {
	const page = topicList([row(1, 10)], () => [row(5, 50)]);

	page.byId('subject').value = 'x';
	page.byId('catid').value = '3';
	page.byId('reset').click();
	await settle();
	assert.deepEqual([page.byId('subject').value, page.byId('catid').value, page.byId('lang').value], ['', '0', 'nl']);
	assert.equal(page.requests.at(-1).url, 'http://localhost/forum/recent');
	page.byId('page2').click();
	await settle();
	assert.equal(page.requests.at(-1).query.start, '20');
	page.byId('page2').click({ ctrlKey: true });
	assert.equal(page.byId('page2').clicked.defaultPrevented, false);
	page.location.href = '/forum/recent?subject=back&catid=3';
	page.fire(page.window, 'popstate');
	await settle();
	assert.deepEqual([page.byId('subject').value, page.byId('catid').value], ['back', '3']);
	assert.equal(page.history.length, 2, 'Back adds no page to the history');
});

test('topiclist: a link to a place of the page keeps the list and the topics which are ticked', async () => {
	const page = topicList([row(1, 10)], () => [row(5, 50)]);

	page.find('.kcheck').checked = true;
	page.location.href = page.location.href.split('#')[0] + '#forumbottom';
	page.fire(page.window, 'popstate');
	await settle();
	assert.equal(page.requests.length, 0);
	assert.equal(page.find('.kcheck').checked, true);
});

test('topiclist, categorylist: the tooltip of a row which is replaced goes with it', async () => {
	const tip = '<a data-bs-toggle="tooltip" href="/t">t</a>';

	for (const script of ['topiclist', 'categorylist']) {
		const shown = new Map();
		const Tooltip = class {
			constructor(element) { shown.set(element, this); }

			dispose() { shown.forEach((one, element) => one === this && shown.delete(element)); }

			static getInstance(element) { return shown.get(element) ?? null; }
		};
		const html = (time) => (script === 'topiclist' ? topics([row(1, 10, time, tip)]) : index(category(1, 1, 'a', time + tip)));
		const page = openPage(html('now'), { server: () => html('1 minute ago'), options: { ['com_kunena.' + script]: { interval: 30 } }, globals: { bootstrap: { Tooltip } } }).run(js(script));

		new Tooltip(page.find('[data-bs-toggle]'));
		await page.wait(30000);
		assert.deepEqual([...shown.keys()], page.all('[data-bs-toggle]'), script);
	}
});

test('topiclist, categorylist: the focus of the keyboard stays on the link of a row which is loaded again', async () => {
	const links = (id) => `<a id="a${id}" href="/a${id}">a</a><a id="b${id}" href="/b${id}">b</a>`;

	for (const script of ['topiclist', 'categorylist']) {
		for (const post of [10, 11]) {
			const html = (last, time) => (script === 'topiclist' ? topics([row(1, 10, 'x', links(1)), row(2, last, time, links(2))]) : index(category(1, 1, 'a', links(1)) + category(2, last, 'b' + last, time + links(2))));
			const page = openPage(html(10, 'now'), { server: () => html(post, '1 minute ago'), options: { ['com_kunena.' + script]: { interval: 30 } } }).run(js(script));

			page.byId('b2').focus();
			await page.wait(30000);
			assert.equal(page.requests.length, 1, script);
			assert.match(page.byId('b2').parentElement.textContent, /1 minute ago/, script);
			assert.equal(page.document.activeElement, page.byId('b2'), script + ' ' + post);
		}
	}
});

test('topiclist, categorylist: a new row has no tooltip and no title when the tooltips are off', async () => {
	const tip = '<a data-bs-toggle="tooltip" title="Text" href="/t">t</a>';

	for (const script of ['topiclist', 'categorylist']) {
		const tips = [];
		const html = (time) => (script === 'topiclist' ? topics([row(1, 10, time, tip)]) : index(category(1, 1, 'a', time + tip)));
		const page = openPage(html('now'), {
			server: () => html('1 minute ago'),
			options: { ['com_kunena.' + script]: { interval: 30 }, 'com_kunena.tooltips': '0' },
			globals: { bootstrap: { Tooltip: class { constructor(element) { tips.push(element); } static getInstance() { return null; } } } },
		}).run(js(script));

		await page.wait(30000);
		assert.equal(page.requests.length, 1, script);
		assert.deepEqual(tips, [], script);
		assert.equal(page.find('[data-bs-toggle]').getAttribute('title') ?? '', '', script);
		assert.equal(page.find('[data-bs-toggle]').getAttribute('data-original-title'), 'Text', script);
	}
});

test('topiclist: a filter which the server refuses opens its address', async () => {
	const page = topicList([row(1, 10)], () => [], { server: () => 500 });

	page.choose(page.byId('catid'), '3');
	await settle();
	assert.deepEqual(page.location.visited, ['http://localhost/forum/recent?catid=3']);
});

test('topiclist, modlog: an older filter which fails does not leave the page of the newer one', async () => {
	for (const [script, html, text, select, value] of [['topiclist', topics([row(1, 10)]), 'subject', 'catid', '3'], ['modlog', log('old'), 'q', 'fcat', '4']]) {
		const late = lateAnswer();
		const page = openPage(html, { server: (request) => (request.query[select] ? html : late.answer) , options: { 'com_kunena.topiclist': { interval: 30 } } }).run(js(script));

		page.type(page.byId(text), 'slow');
		await page.wait(400);
		page.choose(page.byId(select), value);
		late.send(new Error('offline'));
		await settle();
		assert.deepEqual(page.location.visited, [], script);
	}
});

test('topiclist, modlog: a text and a category chosen right after it are one page in the history', async () => {
	for (const [script, html, text, select, value] of [['topiclist', topics([row(1, 10)]), 'subject', 'catid', '3'], ['modlog', log('old'), 'q', 'fcat', '4']]) {
		const page = openPage(html, { server: () => html , options: { 'com_kunena.topiclist': { interval: 30 } } }).run(js(script));

		page.type(page.byId(text), 'spam');
		page.choose(page.byId(select), value);
		await page.wait(1000);
		assert.equal(page.history.length, 1, script);
	}
});

test('topiclist, modlog: a list whose text comes after the one of a newer filter is not shown', async () => {
	for (const [script, html, text, select, value] of [['topiclist', (id) => topics([row(1, 10, id)]), 'subject', 'catid', '3'], ['modlog', log, 'q', 'fcat', '4']]) {
		const late = lateAnswer();
		const page = openPage(html('old'), {
			server: (request) => (request.query[select] ? html('newer') : { body: late.answer }), options: { 'com_kunena.topiclist': { interval: 30 } },
		}).run(js(script));

		page.type(page.byId(text), 'slow');
		await page.wait(400);
		page.choose(page.byId(select), value);
		await settle();
		late.send(html('older'));
		await settle();
		assert.match(page.document.body.textContent, /newer/, script);
		assert.equal(page.history.length, 1, script);
		assert.deepEqual(page.location.visited, [], script);
	}
});

test('topiclist: a refresh does not start while another load is on its way, and works again after it', async () => {
	const answers = [lateAnswer(), lateAnswer()];
	let asked = 0;
	const page = topicList([row(1, 10)], () => [], { server: () => answers[asked++]?.answer ?? topics([row(4, 40)]) });

	// A refresh.
	await page.wait(60000);
	assert.equal(page.requests.length, 1);
	answers[0].send(500);
	await settle();

	// A filter: the list is grey until it is there.
	page.choose(page.byId('catid'), '3');
	page.byId('catid').blur();
	assert.equal(page.find('.topic-list').style.opacity, '.5');
	await page.wait(60000);
	assert.equal(page.requests.length, 2);
	answers[1].send(topics([row(2, 20)]));
	await settle();
	assert.equal(page.find('.topic-list').style.opacity, '');
	await page.wait(30000);
	assert.equal(page.requests.length, 3);
	assert.equal(page.find('tr').dataset.topicId, '4');
});

test('topiclist: the list stays while a filter has the focus, and a new list has its tooltips and pages', async () => {
	const tips = [];
	const tip = '<a data-bs-toggle="tooltip" href="/t">t</a>';
	const page = topicList([row(1, 10)], () => [], { server: () => topics([row(1, 11, 'Topic', tip)]).replace('<table>', '<input type="checkbox" class="kcheckall"><table>'), globals: { bootstrap: { Tooltip: class { constructor(element) { tips.push(element); } static getInstance() { return null; } } } } });

	page.byId('catid').focus();
	await page.wait(30000);
	page.byId('catid').blur();
	assert.equal(page.requests.length, 0);

	// A box which checks all is no choice of a topic, and the focus on a link of the list is no typing.
	page.byId('ktopicsform').append(Object.assign(page.document.createElement('input'), { type: 'checkbox', className: 'kcheckall', checked: true }));
	await page.wait(30000);
	assert.equal(page.requests.length, 1);
	assert.deepEqual(tips, page.all('[data-bs-toggle]'));
	page.find('[data-ktopics-pagination]').replaceChildren();
	page.byId('ktopicsfilter').requestSubmit();
	await settle();
	assert.equal(page.all('#page2').length, 1);
	assert.equal(tips.length, 2);
	assert.deepEqual(page.history, ['http://localhost/forum/recent'], 'the empty filters are left out');
});

test('topiclist: the same topics in another order are the new list, without a blink', async () => {
	const page = topicList([row(1, 10), row(2, 20)], () => [row(2, 20), row(1, 10)]);

	await page.wait(30000);
	assert.deepEqual(page.all('tr').map((one) => one.dataset.topicId), ['2', '1']);
	assert.deepEqual(page.blinking(), []);
});

test('topiclist: an answer without a list, and Back without filters', async () => {
	const page = topicList([row(1, 10)], () => [], { server: () => '<p>Please log in</p>' });

	await page.wait(30000);
	assert.equal(page.all('tr').length, 1);
	page.byId('subject').value = 'x';
	page.byId('catid').value = '3';
	page.location.url = new URL('http://localhost/forum/recent');
	page.fire(page.window, 'popstate');
	await settle();
	assert.deepEqual([page.byId('subject').value, page.byId('catid').value, page.byId('lang').value], ['', '0', 'nl']);
	assert.deepEqual(page.location.visited, ['http://localhost/forum/recent']);
});

test('topiclist: a list with boxes for a moderator comes with its actions, so with its page', async () => {
	const boxes = topics([row(5, 50)]).replace('<table>', '<input type="checkbox" class="kcheckall"><table>');
	const page = topicList([row(1, 10)], () => [], { server: () => boxes });

	await page.wait(30000);
	assert.equal(page.find('tr').dataset.topicId, '1');
	page.choose(page.byId('catid'), '3');
	await settle();
	assert.deepEqual(page.location.visited, ['http://localhost/forum/recent?catid=3']);
});

test('topiclist: a list with boxes becomes empty, and an empty list gets its first topics', async () => {
	const boxes = (...rows) => topics(rows).replace('<table>', '<input type="checkbox" class="kcheckall"><table>');
	const empty = topics(['<tr><td>No topics</td></tr>']);
	const open = (before, after) => openPage(before, { server: () => after, options: { 'com_kunena.topiclist': { interval: 30 } } }).run(js('topiclist'));

	// The last topic was handled elsewhere.
	let page = open(boxes(row(1, 10)), empty);
	await page.wait(30000);
	assert.deepEqual(page.texts('tbody tr'), ['No topics']);
	assert.deepEqual(page.location.visited, []);

	// A filter without results, and the next one with results.
	const answers = [empty, boxes(row(2, 20))];
	page = openPage(boxes(row(1, 10)), { server: () => answers.shift(), options: { 'com_kunena.topiclist': { interval: 30 } } }).run(js('topiclist'));
	page.type(page.byId('subject'), 'instal');
	await page.wait(400);
	assert.deepEqual(page.texts('tbody tr'), ['No topics']);
	page.type(page.byId('subject'), 'inst');
	await page.wait(400);
	assert.equal(page.find('tr').dataset.topicId, '2');
	assert.deepEqual(page.location.visited, [], 'the page itself is not loaded again');

	// The first topic of an empty list: its boxes and actions come with the page.
	page = open(empty, boxes(row(7, 70)));
	await page.wait(30000);
	assert.deepEqual(page.location.visited, ['reload']);
});

test('topiclist, categorylist: a page without a list or without the option does nothing', async () => {
	const pages = [
		['topiclist', topics([row(1, 10)]), {}], ['topiclist', '<p>No list</p>', { 'com_kunena.topiclist': { interval: 30 } }],
		['categorylist', index(category(1, 1, 'a', 'one')), {}], ['categorylist', '<p>No list</p>', { 'com_kunena.categorylist': { interval: 30 } }],
	];

	for (const [script, html, options] of pages) {
		const page = openPage(html, { options }).run(js(script));

		await page.wait(60000);
		assert.equal(page.requests.length, 0, script);
		assert.equal(page.all('style').length, 0, script);
	}
});

/* ---- categorylist.js ---- */

const category = (id, post, sig, text) => `<tr class="category" data-category-id="${id}" data-last-post="${post}" data-sig="${sig}"><td>${text}</td></tr>`;
const index = (...rows) => `<span id="ksection-count1">${rows.length}</span><table><tbody>${rows.join('')}</tbody></table>`;

const categoryList = async (before, after) => {
	const page = openPage(before, { server: () => after, options: { 'com_kunena.categorylist': { interval: 5 } } }).run(js('categorylist'));

	await page.wait(10000);
	assert.equal(page.requests.length, 1, 'never faster than every ten seconds');

	return page;
};

test('categorylist: a category with a new message blinks, one with a new count or time does not', async () => {
	const page = await categoryList(index(category(1, 1, 'a', 'one'), category(2, 2, 'b', 'two'), category(3, 3, 'c', 'now')),
		index(category(1, 9, 'x', 'ONE'), category(2, 2, 'y', 'TWO'), category(3, 3, 'c', '1 minute ago')));

	assert.deepEqual(page.texts('tr'), ['ONE', 'TWO', '1 minute ago']);
	assert.deepEqual(page.texts('.kunena-topic-blink'), ['ONE']);
});

test('categorylist: a category which is new or gone waits for the next page', async () => {
	const page = await categoryList(index(category(1, 1, 'a', 'one'), category(2, 2, 'b', 'two')), index(category(1, 9, 'x', 'ONE'), category(3, 2, 'b', 'three')));

	assert.deepEqual(page.texts('tr'), ['one', 'two']);
});

test('categorylist: a row which is the same stays, and the number of topics moves on', async () => {
	const before = index(category(1, 1, 'a', 'one'));
	const page = openPage(before, { server: () => before.replace('>1<', '> 5 <'), options: { 'com_kunena.categorylist': { interval: 30 } } }).run(js('categorylist')).run(js('categorylist'));
	const kept = page.find('tr');

	assert.equal(page.all('#kunena-blink-style').length, 1, 'the style is there once');
	await page.wait(30000);
	assert.equal(page.find('tr'), kept);
	assert.equal(page.byId('ksection-count1').textContent, '5');
});

test('categorylist: one refresh at a time, none in the background, and again after one which fails', async () => {
	const late = lateAnswer();
	let asked = 0;
	const page = openPage(index(category(1, 1, 'a', 'one')), {
		server: () => (asked++ ? index(category(1, 2, 'b', 'two')) : late.answer), options: { 'com_kunena.categorylist': { interval: 30 } },
	}).run(js('categorylist'));

	await page.wait(60000);
	assert.equal(page.requests.length, 1);
	late.send(new Error('offline'));
	await settle();
	page.hide(true);
	await page.wait(60000);
	assert.equal(page.requests.length, 1);
	page.hide(false);
	await settle();
	assert.deepEqual(page.texts('tr'), ['two']);
});

/* ---- modlog.js ---- */

const log = (text) => `<form id="kmodlog-filter" action="/log"><input type="search" name="q" id="q"><select name="fcat" id="fcat"><option value="0">All</option><option value="4">News</option></select>
	<a id="reset" data-kmodlog-reset href="/log">Reset</a></form><div id="kmodlog-results">${text}<div data-kmodlog-pagination><a id="next" href="/log?start=20">2</a></div></div>`;

test('modlog: the filters, their reset and the pages change the list without a new page', async () => {
	const page = openPage(log('old'), { server: (request) => log(request.url) }).run(js('modlog'));

	page.type(page.byId('q'), 'spam');
	await page.wait(400);
	assert.match(page.byId('kmodlog-results').textContent, /\/log\?q=spam2$/);
	page.choose(page.byId('fcat'), '4');
	await settle();
	page.byId('next').click();
	await settle();
	page.byId('reset').click();
	await settle();
	assert.deepEqual([page.byId('q').value, page.byId('fcat').value], ['', '0']);
	assert.deepEqual(page.history, ['http://localhost/log?q=spam', 'http://localhost/log?q=spam&fcat=4', 'http://localhost/log?start=20', 'http://localhost/log']);
	assert.equal(page.byId('kmodlog-results').style.opacity, '');
});

test('topiclist, modlog: another page of the list starts at its start, a filter does not move the page', async () => {
	const lists = topicList([row(1, 10)], () => [row(5, 50)]);
	const head = lists.find('[data-ktopics-pagination]');

	lists.byId('reset').click();
	await settle();
	assert.equal(head.scrolled, undefined);
	lists.byId('page2').click();
	await settle();
	assert.equal(head.scrolled, 1);
	assert.equal(lists.document.activeElement, head);

	const page = openPage(log('old'), { server: (request) => log(request.url) }).run(js('modlog'));

	page.byId('next').click();
	await settle();
	assert.equal(page.byId('kmodlog-results').scrolled, 1);
	assert.equal(page.document.activeElement, page.byId('kmodlog-results'));
});

test('modlog: an answer without a list opens its address', async () => {
	const page = openPage(log('old'), { server: () => '<p>Please log in</p>' }).run(js('modlog'));

	page.byId('kmodlog-filter').requestSubmit();
	await settle();
	assert.deepEqual(page.location.visited, ['http://localhost/log']);
});

/* ---- main.js ---- */

const bulk = (n) => `<form id="f${n}"><input type="checkbox" class="kcheckall" id="all${n}"><input type="checkbox" class="kcheck"><input type="checkbox" class="kcheck">
	<select id="kchecktask-${n}" class="kchecktask"><option value="">-</option><option value="move">Move</option><option value="status">Status</option></select>
	<select id="kchecktarget-${n}" class="d-none"></select><select id="kcheckstatus-${n}"></select></form>`;

test('main: a box checks the items of its own list', () => {
	const page = openPage(bulk(1) + bulk(2)).run(js('main'));

	page.byId('all1').click();
	assert.deepEqual(page.all('.kcheck').map((box) => box.checked), [true, true, false, false]);
	page.byId('all1').click();
	assert.deepEqual(page.all('.kcheck').map((box) => box.checked), [false, false, false, false]);
});

test('main: the files of the profile are deleted once, and again after the back button', () => {
	const page = openPage('<form id="adminForm"></form><button type="button" id="modaldeteleallsubmit">Delete</button>').run(js('main'));
	const form = page.byId('adminForm');
	let sent = 0;

	form.submit = () => { sent += 1; };
	page.byId('modaldeteleallsubmit').click();
	page.byId('modaldeteleallsubmit').click();
	assert.equal(sent, 1);
	page.fire(page.window, 'pageshow', { persisted: true });
	page.byId('modaldeteleallsubmit').click();
	assert.equal(sent, 2);
});

test('main: the destination and the status are shown for their own action', () => {
	const page = openPage(bulk(1) + bulk(2)).run(js('main'));
	const shown = () => ['kchecktarget-1', 'kcheckstatus-1', 'kchecktarget-2'].map((id) => !page.byId(id).disabled && !page.byId(id).classList.contains('d-none'));

	assert.deepEqual(shown(), [false, false, false]);
	page.choose(page.byId('kchecktask-1'), 'move');
	assert.deepEqual(shown(), [true, false, false]);
	page.choose(page.byId('kchecktask-1'), 'status');
	assert.deepEqual(shown(), [false, true, false]);
});

test('main: the avatars of a gallery, with their names as attributes', async () => {
	const value = '"><img src=x onerror=alert(1)>';
	const page = openPage('<select id="avatar_gallery_select"><option value="a b">A</option></select><ul id="gallery_list"><li>old</li></ul>', {
		server: () => [{ value, url: '/a.png' }], options: { 'com_kunena.avatar_gallery_url': '/gallery?x=1' },
	}).run(js('main'));

	page.choose(page.byId('avatar_gallery_select'), 'a b');
	await settle();
	assert.deepEqual(page.requests[0].query, { x: '1', gallery_name: 'a b' });
	assert.equal(page.find('#gallery_list input').value, value);
	assert.equal(page.all('#gallery_list img').length, 1);
});

test('main: a late answer of the gallery before is not added to the list', async () => {
	const late = lateAnswer();
	const page = openPage('<select id="avatar_gallery_select"><option value="a">A</option><option value="b">B</option></select><ul id="gallery_list"></ul>', {
		server: (request) => (request.query.gallery_name === 'a' ? late.answer : [{ value: 'b/1.png', url: '/b.png' }]), options: { 'com_kunena.avatar_gallery_url': '/gallery' },
	}).run(js('main'));

	page.choose(page.byId('avatar_gallery_select'), 'a');
	page.choose(page.byId('avatar_gallery_select'), 'b');
	await settle();
	late.send([{ value: 'a/1.png', url: '/a.png' }]);
	await settle();
	assert.deepEqual(page.all('#gallery_list input').map((input) => input.value), ['b/1.png']);
});

test('main: a gallery which fails late does not empty the one chosen after it', async () => {
	const late = lateAnswer();
	const page = openPage('<select id="avatar_gallery_select"><option value="a">A</option><option value="b">B</option></select><ul id="gallery_list"></ul>', {
		server: (request) => (request.query.gallery_name === 'a' ? late.answer : [{ value: 'b/1.png', url: '/b.png' }]), options: { 'com_kunena.avatar_gallery_url': '/gallery' },
	}).run(js('main'));

	page.choose(page.byId('avatar_gallery_select'), 'a');
	page.choose(page.byId('avatar_gallery_select'), 'b');
	await settle();
	late.send(new Error('offline'));
	await settle();
	assert.deepEqual(page.all('#gallery_list input').map((input) => input.value), ['b/1.png']);
});

/* ---- whoisonline.js ---- */

test('whoisonline: a role shows its users with a comma between them, the same role again shows all', () => {
	const member = (role) => `<a class="kwho-member" data-kwho-role="${role}">${role}</a><span class="kwho-comma">,</span>`;
	const page = openPage(`<div id="kwho"><button class="kwho-filter active" data-kwho-roles="">All</button><button class="kwho-filter" id="mods" data-kwho-roles="mod gmod">Mods</button>
		<button class="kwho-filter" id="guests" data-kwho-roles="guest">Guests</button><div>${member('mod')}${member('user')}${member('gmod')}</div><p class="kwho-empty" hidden>None</p></div>`).run(js('whoisonline')).loaded();
	const shown = () => page.all('.kwho-member, .kwho-comma').filter((one) => !one.hidden).map((one) => one.textContent).join('');

	page.byId('mods').click();
	assert.equal(shown(), 'mod,gmod');
	assert.equal(page.byId('mods').getAttribute('aria-pressed'), 'true');
	page.byId('guests').click();
	assert.equal(shown(), '');
	assert.equal(page.find('.kwho-empty').hidden, false);
	page.byId('guests').click();
	assert.equal(shown(), 'mod,user,gmod');
	assert.equal(page.find('.kwho-empty').hidden, true);
});

test('main: a spoiler opens and closes on every page', () => {
	const page = openPage('<div><div class="kspoiler-expand"><input type="button" value="Expand"></div><div class="kspoiler-wrapper" style="display: none">secret</div></div>', {
		texts: { COM_KUNENA_LIB_BBCODE_SPOILER_EXPAND: 'Expand', COM_KUNENA_LIB_BBCODE_SPOILER_HIDE: 'Hide' },
	}).run('src/site/template/aurelia/assets/js/main.js');
	const button = page.find('input');
	const state = () => [button.value, page.visible(page.find('.kspoiler-wrapper'))];

	button.click();
	assert.deepEqual(state(), ['Hide', true]);
	button.click();
	assert.deepEqual(state(), ['Expand', false]);
});

test('modlog: Back just after a name was typed makes no new page', async () => {
	const page = openPage(log('old'), { url: 'http://localhost/log', server: (request) => log(request.url) }).run(js('modlog'));

	page.type(page.byId('q'), 'ab');
	page.fire(page.window, 'popstate');
	await page.wait(1000);
	assert.deepEqual(page.history, []);
});

test('topiclist: Back just after a word was typed makes no new page', async () => {
	const page = topicList([row(1, 10)], () => [row(5, 50)]);

	page.type(page.byId('subject'), 'ab');
	page.location.href = '/forum/recent?subject=back&catid=3';
	page.fire(page.window, 'popstate');
	await page.wait(1000);
	assert.equal(page.requests.length, 1);
	assert.deepEqual(page.history, []);
});
