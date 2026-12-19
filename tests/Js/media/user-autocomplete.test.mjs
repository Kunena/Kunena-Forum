/** The names of the users while a name is typed (src/media/kunena/core/js/user-autocomplete.js). Run: npm run test:js */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { lateAnswer, openPage, settle } from '../support/page.mjs';

const USERS = [{ name: 'Anna' }, { name: 'Anton' }, { name: 'Anna' }, { id: 4 }];

const open = (server = () => USERS) => {
	const page = openPage('<form><input id="user"></form>', { server }).run('src/media/kunena/core/js/user-autocomplete.js');

	page.input = page.byId('user');
	page.window.KunenaUserAutocomplete.attach(page.input, { url: '/users?task=x' });
	page.list = page.find('ul');

	return page;
};
const typed = async (page, text) => {
	page.type(page.input, text);
	await page.wait(250);
};

test('the names come once each, after a pause in the typing', async () => {
	const page = open();

	page.type(page.input, 'a&');
	await page.wait(100);
	await typed(page, 'a&n');
	assert.deepEqual(page.requests.map((request) => request.query), [{ task: 'x', usersearch: 'a&n' }]);
	assert.deepEqual(page.texts('li'), ['Anna', 'Anton']);
	assert.equal(page.input.getAttribute('aria-expanded'), 'true');
});

test('one letter asks nothing and closes the list', async () => {
	const page = open();

	await typed(page, 'an');
	await typed(page, 'a');
	assert.equal(page.requests.length, 1);
	assert.equal(page.list.hidden, true);
});

test('the arrows go round, Enter takes the name and does not send the form', async () => {
	const page = open();
	let changes = 0;

	page.input.addEventListener('change', () => changes++);
	await typed(page, 'an');
	assert.equal(page.press(page.input, 'Enter').defaultPrevented, false, 'without a chosen name Enter sends the form');
	page.press(page.input, 'ArrowUp');
	assert.equal(page.input.getAttribute('aria-activedescendant'), page.all('li')[1].id);
	page.press(page.input, 'ArrowDown');
	assert.deepEqual(page.all('li').map((item) => item.getAttribute('aria-selected')), ['true', 'false']);
	assert.equal(page.press(page.input, 'Enter').defaultPrevented, true);
	assert.equal(page.input.value, 'Anna');
	assert.equal(page.list.hidden, true);
	assert.equal(changes, 1);
});

test('the Enter of an input method takes no name', async () => {
	const page = open();

	await typed(page, 'an');
	page.press(page.input, 'ArrowDown');
	page.press(page.input, 'Enter', { isComposing: true });
	page.press(page.input, 'Enter', { keyCode: 229 });
	assert.equal(page.input.value, 'an');
});

test('a click takes a name, and the press before it leaves the focus in the field', async () => {
	const page = open();

	await typed(page, 'an');
	assert.equal(page.fire(page.all('button')[1], 'mousedown').defaultPrevented, true);
	page.all('button')[1].click();
	assert.equal(page.input.value, 'Anton');
});

test('the list stays closed after a choice or Escape while a search is still waiting', async () => {
	for (const key of ['Enter', 'Escape']) {
		const page = open();

		await typed(page, 'an');
		page.press(page.input, 'ArrowDown');
		page.type(page.input, 'ann');
		page.press(page.input, key);
		await page.wait(1000);
		assert.equal(page.list.hidden, true, key);
	}
});

test('a late answer of an older search is not shown', async () => {
	const first = lateAnswer();
	const page = open((request) => (request.query.usersearch === 'an' ? first.answer : [{ name: 'Bob' }]));

	await typed(page, 'an');
	await typed(page, 'bo');
	first.send(USERS);
	await settle();
	assert.deepEqual(page.texts('li'), ['Bob']);
});

test('no list when the field has lost the focus, when nobody is found or when the server fails', async () => {
	const late = lateAnswer();
	const left = open(() => late.answer);

	await typed(left, 'an');
	left.input.blur();
	late.send(USERS);
	await settle();
	assert.equal(left.list.hidden, true);

	for (const answer of [[], 500, new Error('network'), { error: 'x' }]) {
		const page = open(() => answer);

		await typed(page, 'an');
		assert.equal(page.list.hidden, true);
	}
});

test('a name is a text, never markup', async () => {
	const page = open(() => [{ name: '<img src=x onerror=alert(1)>' }]);

	await typed(page, 'an');
	assert.equal(page.all('img').length, 0);
	assert.deepEqual(page.texts('li'), ['<img src=x onerror=alert(1)>']);
});
