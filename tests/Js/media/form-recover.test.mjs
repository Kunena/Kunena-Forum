/** The recovery of a form (src/media/kunena/core/js/form-recover.js). Run: npm run test:js */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../support/page.mjs';

const FORM = `<form id="postform" name="postform">
	<input type="hidden" name="token" value="t"><input type="password" name="secret" id="secret">
	<input type="text" id="subject" name="subject" value="Old subject">
	<textarea id="message" name="message">Old text</textarea>
	<input type="checkbox" id="subscribe" name="subscribe">
	<input type="radio" id="icon1" name="icon" value="1" checked><input type="radio" id="icon2" name="icon" value="2">
	<input type="checkbox" id="tag1" name="tags[]" value="a"><input type="checkbox" id="tag2" name="tags[]" value="b">
	<select id="users" name="users" multiple><option value="5">A</option><option value="6">B</option><option value="7">C</option></select>
</form>`;

const open = (stored = {}, { options, ...more } = {}) => {
	const page = openPage(FORM, { stored, url: 'http://localhost/forum/edit?id=3', ...more }).run('src/media/kunena/core/js/form-recover.js');

	page.form = page.byId('postform');
	page.window.KunenaFormRecover.protect(page.form, options);

	return page;
};
const kept = (page, id, name = id) => page.localStorage.values()[`localhost/forum/edit?id=3[id=postform][name=postform][id=${id}][name=${name}]`];

test('what is written comes back when the page is opened again', async () => {
	const page = open();

	page.type(page.byId('subject'), 'New subject');
	page.type(page.byId('message'), 'New text');
	page.byId('subscribe').checked = true;
	page.byId('icon2').checked = true;
	page.byId('tag2').checked = true;
	page.byId('users').options[0].selected = true;
	page.byId('users').options[2].selected = true;
	page.fire(page.byId('users'), 'change');
	await page.wait(500);

	const again = open(page.localStorage.values());

	assert.equal(again.byId('subject').value, 'New subject');
	assert.equal(again.byId('message').value, 'New text');
	assert.equal(again.byId('subscribe').checked, true);
	assert.deepEqual([again.byId('icon1').checked, again.byId('icon2').checked], [false, true]);
	assert.deepEqual([again.byId('tag1').checked, again.byId('tag2').checked], [false, true]);
	assert.deepEqual(again.byId('users').selectedOptions.map((option) => option.value), ['5', '7']);
});

test('a password and a hidden field are never kept', async () => {
	const page = open();

	page.type(page.byId('secret'), 'geheim');
	await page.wait(500);
	assert.equal(kept(page, 'subject'), 'Old subject');
	assert.doesNotMatch(JSON.stringify(page.localStorage.values()), /geheim|token/);
});

test('a form which nobody changed is not kept: its text can be changed elsewhere before the next visit', async () => {
	const page = open({}, { options: { timeout: 5 } });

	await page.wait(20000);
	page.fire(page.window, 'pagehide');
	assert.deepEqual(page.localStorage.values(), {});
});

test('a text of SCEditor is kept without an event of the form, an unchanged one is not', async () => {
	let text = 'Old  text';
	const editor = { val: (value) => (value === undefined ? text : (text = value)), updateOriginal: () => { page.byId('message').value = text; } };
	const page = open({}, { options: { timeout: 5 }, globals: { sceditor: { instance: () => editor } } });

	await page.wait(5000);
	assert.deepEqual(page.localStorage.values(), {}, 'the editor wrote the text in its own way, the user wrote nothing');
	text = 'Written in the editor';
	await page.wait(5000);
	assert.equal(kept(page, 'message'), 'Written in the editor');
});

test('a text of CKEditor is kept at its change and put back into it', async () => {
	let change;
	let data = 'Old text';
	const editor = { on: (name, callback) => { change = callback; }, getData: () => data, setData: (value) => { data = value; } };
	const globals = { KunenaEditor: { ready: (id, callback) => callback(editor) } };
	const page = open({}, { globals });

	page.byId('message').value = 'From CKEditor';
	change();
	await page.wait(500);
	assert.equal(kept(page, 'message'), 'From CKEditor');
	open(page.localStorage.values(), { globals });
	assert.equal(data, 'From CKEditor');
});

test('a submit and a reset remove what is kept, and leaving the page afterwards keeps nothing', async () => {
	for (const type of ['submit', 'reset']) {
		const page = open();

		page.type(page.byId('subject'), 'New subject');
		await page.wait(500);
		page.fire(page.form, type);
		page.fire(page.window, 'pagehide');
		await page.wait(1000);
		assert.deepEqual(page.localStorage.values(), {}, type);
	}
});

test('the first text which an editor puts back after a reset is not kept', async () => {
	let change;
	const page = open({}, { globals: { KunenaEditor: { ready: (id, callback) => callback({ on: (name, listener) => { change = listener; }, getData: () => '', setData() {} }) } } });

	page.byId('message').value = 'Changed';
	change();
	page.fire(page.form, 'reset');
	page.window.setTimeout(change, 0);
	await page.wait(10);
	page.fire(page.window, 'pagehide');
	assert.deepEqual(page.localStorage.values(), {});
	await page.wait(100);
	change();
	await page.wait(500);
	assert.notDeepEqual(page.localStorage.values(), {}, 'what is written afterwards is kept again');
});

test('a text which came back is not sent yet: leaving the form asks first', async () => {
	const page = open();

	assert.equal(page.form.hasAttribute('data-kunena-unsent'), false);
	page.type(page.byId('message'), 'New text');
	await page.wait(500);
	assert.equal(open(page.localStorage.values()).form.hasAttribute('data-kunena-unsent'), true);
});

test('an older copy does not replace the text of a post which the server refused', async () => {
	const older = open();

	older.type(older.byId('message'), 'Older text');
	await older.wait(500);

	const page = openPage(FORM.replace('name="postform"', 'name="postform" data-kunena-unsent="1"').replace('Old text', 'Refused reply'), { stored: older.localStorage.values(), url: 'http://localhost/forum/edit?id=3' })
		.run('src/media/kunena/core/js/form-recover.js');

	page.window.KunenaFormRecover.protect(page.byId('postform'));
	assert.equal(page.byId('message').value, 'Refused reply');
	assert.equal(open(older.localStorage.values()).byId('message').value, 'Older text');
});

test('leaving the page keeps what was written a moment ago', () => {
	const page = open();

	page.type(page.byId('subject'), 'New subject');
	page.fire(page.window, 'pagehide');
	assert.equal(kept(page, 'subject'), 'New subject');
});

test('a browser which blocks its storage does not break the form', async () => {
	const page = open({}, { blocked: true });

	page.type(page.byId('subject'), 'New subject');
	await page.wait(500);
	page.form.requestSubmit();
	assert.ok(page.form.submitted);
});
