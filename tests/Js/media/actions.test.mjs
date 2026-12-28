/** What the buttons, links and fields do by their attributes (src/media/kunena/core/js/actions.js). Run: npm run test:js */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../support/page.mjs';

const open = (html, more = {}) => {
	const calls = [];
	const call = (name) => (...args) => { calls.push([name, ...args]); };
	const page = openPage(html, more);

	for (const name of ['submitbutton', 'listItemTask', 'checkAll', 'isChecked', 'submitform']) {
		page.window.Joomla[name] = call(name);
	}

	page.calls = calls;
	page.run('src/media/kunena/core/js/actions.js');
	page.loaded();

	return page;
};

const answer = (page, yes) => {
	const asked = [];

	page.window.confirm = (text) => {
		asked.push(text);

		return yes;
	};

	return asked;
};

test('a link asks first: no stops it, yes lets it go', () => {
	for (const yes of [false, true]) {
		const page = open('<a id="a" href="/delete" data-kunena-confirm="Delete &quot;it&quot;?"><span id="inner">x</span></a>');
		const asked = answer(page, yes);

		page.byId('inner').click();
		assert.deepEqual(asked, ['Delete "it"?']);
		assert.equal(page.byId('inner').clicked.defaultPrevented, !yes);
	}
});

test('a task with a question is sent only after yes', () => {
	const page = open('<button id="b" type="button" data-kunena-confirm="Sure?" data-kunena-task="user.remove">x</button>');

	answer(page, false);
	page.byId('b').click();
	assert.deepEqual(page.calls, []);
	answer(page, true);
	page.byId('b').click();
	assert.deepEqual(page.calls, [['submitbutton', 'user.remove']]);
});

test('a form asks when it is sent, once, and a click in it asks nothing', () => {
	for (const yes of [false, true]) {
		const page = open('<form id="f" data-kunena-confirm="Sure?"><input id="i" name="i"><button id="b" type="submit">x</button></form>');
		const asked = answer(page, yes);

		page.byId('i').click();
		assert.deepEqual(asked, []);
		page.byId('b').click();
		assert.deepEqual(asked, ['Sure?']);
		assert.equal(Boolean(page.byId('f').submitted), yes);
	}
});

test('a list asks before a task which deletes for good, and before no other', () => {
	for (const [task, yes, sent, questions] of [['permdel', false, false, 1], ['permdel', true, true, 1], ['move', false, true, 0]]) {
		const page = open(`<form id="f"><select id="s" name="task" data-kunena-confirm-for="permdel permdel_posts" data-kunena-confirm-text="For good?">
			<option value="none">-</option><option value="move">m</option><option value="permdel">d</option></select><button id="b" type="submit">Go</button></form>`);
		const asked = answer(page, yes);

		page.byId('s').value = task;
		page.byId('b').click();
		assert.deepEqual(asked, Array(questions).fill('For good?'), task);
		assert.equal(Boolean(page.byId('f').submitted), sent, task);
	}
});

test('back goes one page back: a link does not go to #', () => {
	const page = open('<a id="a" href="#" data-kunena-back>x</a><input id="i" type="button" data-kunena-back>');
	let back = 0;

	page.window.history.back = () => { back++; };
	page.byId('a').click();
	page.byId('i').click();
	assert.equal(back, 2);
	assert.equal(page.byId('a').clicked.defaultPrevented, true);
});

test('the task of one row, and the boxes of the rows', () => {
	const page = open(`<a id="a" href="#" data-kunena-item="cb3" data-kunena-item-task="publish">x</a>
		<input id="all" type="checkbox" data-kunena-check-all><input id="cb3" type="checkbox" data-kunena-checked>`);

	page.byId('a').click();
	page.byId('all').click();
	page.byId('cb3').click();
	page.byId('cb3').click();
	assert.equal(page.byId('a').clicked.defaultPrevented, true);
	assert.deepEqual(page.calls, [['listItemTask', 'cb3', 'publish'], ['checkAll', page.byId('all')], ['isChecked', true], ['isChecked', false]]);
});

test('a head of a column sorts the list of its form', () => {
	const page = open(`<form id="list"><input name="filter_order" value="id"><input name="filter_order_Dir" value="asc">
		<a id="a" href="#" data-kunena-sort="posts" data-kunena-direction="desc" data-kunena-form="list">x</a></form>
		<a id="lost" href="#" data-kunena-sort="posts" data-kunena-direction="desc" data-kunena-form="none">x</a>`);

	page.byId('lost').click();
	assert.equal(page.byId('list').submitted, undefined);
	page.byId('a').click();
	assert.equal(page.find('[name="filter_order"]').value, 'posts');
	assert.equal(page.find('[name="filter_order_Dir"]').value, 'desc');
	assert.ok(page.byId('list').submitted);
});

test('back in a tab of its own goes to the page which opened it', () => {
	const page = open('<input id="i" type="button" data-kunena-back>');

	page.window.history.length = 1;
	page.document.referrer = 'http://localhost/forum/topic';
	page.byId('i').click();
	assert.equal(page.location.href, 'http://localhost/forum/topic');
	assert.deepEqual(page.history, []);
});

test('another page of a list of the backend, also the first (0)', () => {
	const page = open(`<form id="adminForm"><input name="limitstart" value="40"></form>
		<a id="a" href="#" data-kunena-start="0" data-kunena-start-field="limitstart">1</a>`);

	page.byId('a').click();
	assert.equal(page.find('[name="limitstart"]').value, '0');
	assert.deepEqual(page.calls, [['submitform']]);
});

test('a choice in a list sends its form; another list does not', () => {
	const page = open(`<form id="f"><select id="s" data-kunena-submit><option value="1">1</option><option value="2">2</option></select>
		<select id="t"><option value="1">1</option><option value="2">2</option></select></form>`);

	page.choose(page.byId('t'), '2');
	assert.equal(page.byId('f').submitted, undefined);
	page.choose(page.byId('s'), '2');
	assert.ok(page.byId('f').submitted);
});

test('the field of a form gets the focus, unless somebody is in a field already', () => {
	const html = '<input id="other"><form data-kunena-focus="subject"><input id="s" name="subject"></form>';
	const page = open(html);

	assert.equal(page.document.activeElement, page.byId('s'));

	const busy = openPage(html);

	busy.byId('other').focus();
	busy.run('src/media/kunena/core/js/actions.js').loaded();
	assert.equal(busy.document.activeElement, busy.byId('other'));
});

test('a disabled button and an element without an attribute do nothing', () => {
	const page = open('<button id="b" type="button" disabled data-kunena-task="x">x</button><a id="a" href="/x">x</a><p id="p">x</p>');

	['b', 'a', 'p'].forEach((id) => page.byId(id).click());
	assert.deepEqual(page.calls, []);
	assert.equal(page.byId('a').clicked.defaultPrevented, false);
});
