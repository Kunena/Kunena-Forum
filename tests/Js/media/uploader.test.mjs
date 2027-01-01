/** The sending of files (src/media/kunena/core/js/uploader.js) and the avatar (upload.avatar.js). Run: npm run test:js */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage, settle } from '../support/page.mjs';

/** A page with the uploader, whose requests (page.sent) the test answers. The images have the size of `image`. */
const open = (html, { image = { width: 100, height: 100 }, ...more } = {}) => {
	const page = openPage(html, more);

	page.sent = [];
	page.drawn = [];
	page.context({
		File: class {
			constructor(parts, name, { type = '', lastModified = 1 } = {}) {
				Object.assign(this, { parts, name, type, lastModified, size: parts.join('').length });
			}

			async arrayBuffer() { return Uint8Array.from(this.parts.join(''), (letter) => letter.charCodeAt(0)).buffer; }
		},
		createImageBitmap: async () => {
			if (!image) {
				throw new Error('no image');
			}

			return { ...image, close() {} };
		},
		XMLHttpRequest: class {
			constructor() {
				this.on = {};
				this.upload = { addEventListener: (type, listener) => { this.progress = listener; } };
				this.status = 200;
				this.statusText = '';
				page.sent.push(this);
			}

			open(method, url) { Object.assign(this, { method, url }); }

			setRequestHeader() {}

			addEventListener(type, listener) { this.on[type] = listener; }

			send(data) { this.fields = Object.fromEntries(data.fields); }

			async answer(text, status = 200) {
				Object.assign(this, { responseText: typeof text === 'string' ? text : JSON.stringify(text), status });
				this.on.load();
				await settle();
			}
		},
	});

	const create = page.document.createElement;

	page.document.createElement = (tag) => Object.assign(create(tag), tag === 'canvas' ? {
		getContext: () => ({ drawImage: (bitmap, ...box) => page.drawn.push(box) }),
		toBlob(done, type) { done({ type, size: 1, toString: () => 'small', ...more.blob }); },
	} : {});
	page.file = (name, type = 'text/plain', text = 'text') => new (page.global('File'))([text], name, { type });

	return page.run('src/media/kunena/core/js/uploader.js');
};

const attached = (options = {}, more = {}) => {
	const page = open('<input type="file" id="f" name="file">', more);

	page.calls = [];

	const note = (name) => (...args) => {
		page.calls.push([name, ...args]);

		return name === 'add' ? args[0].name : undefined;
	};

	page.uploader = page.window.KunenaUploader.attach(page.byId('f'), {
		url: '/upload', params: (file) => ({ filename: file.name }), done: note('done'), fail: note('fail'), progress: note('progress'), add: note('add'), preview: note('preview'), ...options,
	});

	return page;
};
const called = (page, name) => page.calls.filter((call) => call[0] === name).map((call) => call.slice(1));

test('every file is sent alone, with its fields, and its answer comes with its item', async () => {
	const page = attached();
	const files = [page.file('a.txt'), page.file('b.txt')];

	page.byId('f').files = files;
	page.fire(page.byId('f'), 'change');
	await settle();
	assert.deepEqual(page.sent.map(({ method, url, fields }) => [method, url, fields.filename, fields.file]), [['POST', '/upload', 'a.txt', files[0]], ['POST', '/upload', 'b.txt', files[1]]]);
	assert.equal(page.byId('f').value, '', 'the same file can be chosen again');
	await page.sent[1].answer({ success: true });
	assert.deepEqual(called(page, 'done').map(([answer, item]) => [{ ...answer }, item]), [[{ success: true }, 'b.txt']]);
});

test('two files of one name are two uploads', async () => {
	const page = attached();

	page.byId('f').files = [page.file('image.png'), page.file('image.png')];
	page.fire(page.byId('f'), 'change');
	await settle();

	const ids = page.sent.map((request) => request.fields.upload);

	assert.equal(ids.length, 2);
	assert.match(String(ids[0]), /^[0-9a-z]{8,}$/);
	assert.notEqual(ids[0], ids[1]);
});

test('an error of Kunena is an answer, an error page or a lost connection is a failure', async () => {
	const page = attached();

	page.uploader.add([page.file('a.txt'), page.file('b.txt'), page.file('c.txt')]);
	await settle();
	await page.sent[0].answer({ success: false, message: 'Too large' }, 413);
	await page.sent[1].answer('<html>', 500);
	page.sent[2].on.error();
	await settle();
	assert.equal(called(page, 'done')[0][0].message, 'Too large');
	assert.deepEqual(called(page, 'fail').map(([message, item]) => [message, item]), [['HTTP 500', 'b.txt'], ['Network error', 'c.txt']]);
});

test('the progress is the one of all the files on their way', async () => {
	const page = attached();

	page.uploader.add([page.file('a.txt'), page.file('b.txt')]);
	await settle();
	page.sent[0].progress({ loaded: 2, total: 4 });
	assert.deepEqual(called(page, 'progress').at(-1), [2, 8]);
});

test('accept() can refuse all the files or some of them', async () => {
	const none = attached({ accept: () => false });
	const one = attached({ accept: (files) => files.slice(1) });

	none.uploader.add([none.file('a.txt')]);
	one.uploader.add([one.file('a.txt'), one.file('b.txt')]);
	await settle();
	assert.equal(none.sent.length, 0);
	assert.deepEqual(one.sent.map((request) => request.fields.filename), ['b.txt']);
});

test('a large photo is made smaller, a GIF, an SVG and a small photo are sent as they are', async () => {
	const resize = { maxWidth: '800', maxHeight: 0 };
	const page = attached({ resize }, { image: { width: 1600, height: 400 } });
	const gif = page.file('a.gif', 'image/gif');
	const svg = page.file('a.svg', 'image/svg+xml');

	page.uploader.add([page.file('a.jpg', 'image/jpeg'), gif, svg]);
	await settle();

	const sent = Object.fromEntries(page.sent.map((request) => [request.fields.filename, request.fields.file]));

	assert.equal(sent['a.jpg'].type, 'image/jpeg');
	assert.deepEqual([...sent['a.jpg'].parts].join(), 'small');
	assert.ok(page.drawn.some((box) => box.join() === '0,0,800,200'));
	assert.equal(sent['a.gif'], gif);
	assert.equal(sent['a.svg'], svg);

	const small = attached({ resize }, { image: { width: 800, height: 5000 } });
	const photo = small.file('b.jpg', 'image/jpeg');

	small.uploader.add([photo]);
	await settle();
	assert.equal(small.sent[0].fields.file, photo);
});

test('a photo which did not get lighter, or which the browser wrote as another type, is sent as it is', async () => {
	for (const blob of [{ size: 1e6 }, { type: 'image/png' }]) {
		const page = attached({ resize: { maxWidth: 800 } }, { image: { width: 1600, height: 400 }, blob });
		const photo = page.file('a.webp', 'image/webp');

		page.uploader.add([photo]);
		await settle();
		await settle();
		assert.equal(page.sent[0].fields.file, photo);
	}
});

test('an animated PNG or WebP is sent as it is, a still one is made smaller', async () => {
	const part = (type, data) => `\0\0\0${String.fromCharCode(data.length)}${type}${data}CRC!`;
	const png = `\x89PNG\r\n\x1a\n${part('IHDR', '\0'.repeat(13))}`;
	const page = attached({ resize: { maxWidth: 800 } }, { image: { width: 1600, height: 400 } });
	const files = [
		page.file('moves.png', 'image/png', png + part('acTL', '\0'.repeat(8)) + part('IDAT', 'x')),
		page.file('moves.webp', 'image/webp', 'RIFF\0\0\0\0WEBPVP8X\x0a\0\0\0\x02\0\0\0'),
		page.file('still.png', 'image/png', png + part('IDAT', 'acTL')),
		page.file('still.webp', 'image/webp', 'RIFF\0\0\0\0WEBPVP8 \x0a\0\0\0\x02\0\0\0'),
	];

	page.uploader.add(files);
	await settle();
	await settle();

	const same = Object.fromEntries(page.sent.map((request) => [request.fields.filename, files.includes(request.fields.file)]));

	assert.deepEqual(same, { 'moves.png': true, 'moves.webp': true, 'still.png': false, 'still.webp': false });
});

test('an image which the browser cannot read is sent all the same', async () => {
	const page = attached({ resize: { maxWidth: 10 } }, { image: null });

	page.uploader.add([page.file('a.png', 'image/png')]);
	await settle();
	assert.equal(page.sent.length, 1);
	assert.equal(called(page, 'preview').length, 0);
});

test('a drop of files is taken, unless an editor took it or the field is disabled; a drop of text is left alone', async () => {
	const page = attached();
	const drop = (types, files = [page.file('a.txt')]) => page.fire(page.document, 'drop', { dataTransfer: { types, files } });

	assert.equal(drop(['text/plain']).defaultPrevented, false);
	assert.equal(drop(['Files']).defaultPrevented, true);
	page.byId('f').disabled = true;
	assert.equal(drop(['Files']).defaultPrevented, false);
	await settle();
	assert.equal(page.sent.length, 1);
});

test('an image is shown small before it is sent, another file is not', async () => {
	const page = attached({ previewWidth: 50, previewHeight: 50 }, { image: { width: 200, height: 100 } });

	page.uploader.add([page.file('a.png', 'image/png'), page.file('a.txt')]);
	await settle();
	assert.deepEqual(called(page, 'preview').map((call) => call[2]), ['a.png']);
	assert.ok(page.drawn.length > 0);
});

const avatar = async ({ server = () => ({}), userid = '7' } = {}) => {
	const page = open(`<form><input type="file" id="fileupload" name="file"><input id="kunena_userid" value="${userid}"><div id="files"></div><div id="progress"><div class="bar"></div></div>
		<button id="save" type="submit">Save</button></form>`, {
		server,
		options: {
			'com_kunena.avatar_delete': '<i class="icon"></i>', 'com_kunena.avatar_remove_url': '/remove?x=1', 'com_kunena.avatar_upload_url': '/avatar', 'com_kunena.avatar_preload_url': '/preload',
		},
	});

	page.run('src/media/kunena/core/js/upload.avatar.js');
	await settle();
	page.byId('fileupload').files = [page.file('me.png', 'image/png'), page.file('b.png', 'image/png')];

	return page;
};

test('the avatar of the user is shown and can be removed', async () => {
	const page = await avatar({ server: (request) => (request.path === '/preload' ? { name: 'now.png', path: '/now.png' } : {}) });

	assert.deepEqual(page.requests[0].fields, [['userid', '7']]);
	assert.equal(page.find('#files img').src, 'http://localhost/now.png');
	await page.find('#files button').click();
	await settle();
	assert.deepEqual(page.requests[1].query, { x: '1', userid: '7', avatar: 'now.png' });
	assert.equal(page.byId('files').children.length, 0);
});

test('one new avatar takes the place of the old one; the removal is offered for a saved one only', async () => {
	for (const success of [true, false]) {
		const page = await avatar({ server: () => ({ name: 'now.png', path: '/now.png' }) });

		page.fire(page.byId('fileupload'), 'change');
		await settle();
		assert.equal(page.sent.length, 1);
		assert.deepEqual(page.texts('#files span'), ['me.png']);
		assert.equal(page.byId('save').disabled, true, 'the page would be left while the file is on its way');
		await page.sent[0].answer({ success, message: success ? '' : '<b>Too large</b>' });
		// A refused one: the avatar which the user has is shown again, with its button. The refused picture has none (it removed the avatar).
		assert.deepEqual(page.byId('files').children.map((item) => [item.querySelector('span')?.textContent ?? item.querySelector('a').textContent, item.querySelectorAll('button').length]),
			success ? [['me.png', 1]] : [['me.png<b>Too large</b>', 0], ['now.png', 1]]);
		assert.equal(page.byId('save').disabled, false);
		assert.deepEqual(page.texts('.alert'), success ? [] : ['<b>Too large</b>']);
	}
});

test('the avatar of the user is back when the new one is lost, not when he removed it', async () => {
	const page = await avatar({ server: (request) => (request.path === '/preload' ? { name: 'now.png', path: '/now.png' } : {}) });
	const lose = async (number) => {
		page.byId('fileupload').files = [page.file('me.png', 'image/png')];
		page.fire(page.byId('fileupload'), 'change');
		await settle();
		page.sent[number].on.error();
		await settle();
	};

	await lose(0);
	assert.equal(page.find('#files img').src, 'http://localhost/now.png');
	await lose(1);
	assert.equal(page.all('#files img').length, 1);
	await page.find('#files button').click();
	await settle();
	await lose(2);
	assert.equal(page.all('#files img').length, 0);
});

test('of two avatars on their way the one which is saved is shown, whichever is refused', async () => {
	for (const good of [0, 1]) {
		const page = await avatar({ server: (request) => (request.path === '/preload' ? { name: 'now.png', path: '/now.png' } : {}) });

		page.fire(page.byId('fileupload'), 'change');
		await settle();
		page.byId('fileupload').files = [page.file('b.png', 'image/png')];
		page.fire(page.byId('fileupload'), 'change');
		await settle();

		for (const number of [0, 1]) {
			await page.sent[number].answer({ success: number === good, message: '' });
		}

		// The items with "Remove avatar".
		assert.deepEqual(page.byId('files').children.filter((item) => item.querySelector('button')).map((item) => item.querySelector('span').textContent), [['me.png', 'b.png'][good]]);
	}
});

test('of two avatars which are both saved the one which is saved last is shown, whichever was chosen first', async () => {
	for (const order of [[0, 1], [1, 0]]) {
		const page = await avatar();

		page.fire(page.byId('fileupload'), 'change');
		await settle();
		page.byId('fileupload').files = [page.file('b.png', 'image/png')];
		page.fire(page.byId('fileupload'), 'change');
		await settle();

		for (const number of order) {
			await page.sent[number].answer({ success: true });
		}

		assert.deepEqual(page.byId('files').children.map((item) => item.querySelector('span').textContent), [['me.png', 'b.png'][order[1]]]);
	}
});

test('Save waits for the last of two avatars', async () => {
	const page = await avatar();

	page.fire(page.byId('fileupload'), 'change');
	page.fire(page.byId('fileupload'), 'change');
	await settle();
	assert.equal(page.sent.length, 2);
	await page.sent[0].answer({ success: true });
	assert.equal(page.byId('save').disabled, true);
	await page.sent[1].answer({ success: true });
	assert.equal(page.byId('save').disabled, false);
});

test('with the gallery only the avatar is shown and can be removed too', async () => {
	const page = open('<input id="kunena_userid" value="7"><div id="files"></div>', {
		server: (request) => (request.path === '/preload' ? { name: 'gallery/a.png', path: '/a.png' } : {}),
		options: { 'com_kunena.avatar_delete': '', 'com_kunena.avatar_remove_url': '/remove?x=1', 'com_kunena.avatar_preload_url': '/preload' },
	});

	page.run('src/media/kunena/core/js/upload.avatar.js');
	await settle();
	assert.equal(page.find('#files img').src, 'http://localhost/a.png');
	await page.find('#files button').click();
	await settle();
	assert.equal(page.requests[1].path, '/remove');
	assert.equal(page.byId('files').children.length, 0);
});

test('an avatar which the server does not remove stays', async () => {
	for (const answer of [403, false]) {
		const page = await avatar({ server: (request) => (request.path === '/preload' ? { name: 'now.png', path: '/now.png' } : answer) });

		await page.find('#files button').click();
		await settle();
		await settle();
		assert.equal(page.byId('files').children.length, 1, String(answer));
		assert.deepEqual(page.texts('#files .alert'), ['JERROR_AN_ERROR_HAS_OCCURRED']);
	}
});

test('the files of an editor go to the uploads of the page', async () => {
	const page = open('<input type="file" id="avatar" name="avatar"><input type="file" id="fileupload" name="file">');
	const uploader = page.global('KunenaUploader');

	uploader.attach(page.byId('avatar'), { url: '/avatar', dropZone: null });
	assert.equal(uploader.add([page.file('a.txt')]), false);
	uploader.attach(page.byId('fileupload'), { url: '/upload' });
	assert.equal(uploader.add([page.file('a.txt')]), true);
	await settle();
	assert.deepEqual(page.sent.map((request) => request.url), ['/upload']);
	page.byId('fileupload').disabled = true;
	assert.equal(uploader.add([page.file('b.txt')]), false);
});

test('a failed upload is told in the language of the page, with the status of an error page', async () => {
	const page = attached({}, { texts: { COM_KUNENA_UPLOAD_ERROR_NOT_UPLOADED: 'Bestand niet geüpload.' } });

	page.uploader.add([page.file('a.txt'), page.file('b.txt')]);
	await settle();
	page.sent[0].statusText = 'Payload Too Large';
	await page.sent[0].answer('<html>', 413);
	page.sent[1].on.error();
	await settle();
	assert.deepEqual(called(page, 'fail').map(([message]) => message), ['Bestand niet geüpload. (HTTP 413)', 'Bestand niet geüpload.']);
});

test('a new avatar takes the place of the picture of the gallery which was chosen before it', async () => {
	const page = open(`<form><input type="file" id="fileupload" name="file"><input id="kunena_userid" value="7"><div id="files"></div>
		<input type="radio" name="avatar_gallery" id="g" value="gallery/a.png"></form>`, {
		server: () => ({}),
		options: { 'com_kunena.avatar_delete': '', 'com_kunena.avatar_remove_url': '/remove?x=1', 'com_kunena.avatar_upload_url': '/avatar', 'com_kunena.avatar_preload_url': '/preload' },
	});

	page.run('src/media/kunena/core/js/upload.avatar.js');
	await settle();
	page.byId('g').checked = true;
	page.byId('fileupload').files = [page.file('me.png', 'image/png')];
	page.fire(page.byId('fileupload'), 'change');
	await settle();
	await page.sent[0].answer({ success: true });
	assert.equal(page.all('#files button').length, 1);
	assert.equal(page.byId('g').checked, false, 'Save sends the picture of the gallery, which deletes the upload');
});

for (const oneByOne of [false, true]) {
	test(`the files are sent ${oneByOne ? 'one after the other (a guest), also after a failed one' : 'at once'}`, async () => {
		const page = attached({ oneByOne });

		page.uploader.add([page.file('a.txt'), page.file('b.txt'), page.file('c.txt')]);
		await settle();
		assert.equal(called(page, 'add').length, 3, 'all are in the list');
		assert.equal(page.sent.length, oneByOne ? 1 : 3);
		await page.sent[0].answer('<html>', 500);
		assert.equal(page.sent.length, oneByOne ? 2 : 3);
		await page.sent[1].answer({ success: true });
		assert.deepEqual(page.sent.map((request) => request.fields.filename), ['a.txt', 'b.txt', 'c.txt']);
	});
}

test('the form of a guest sends one file at a time', () => {
	const read = (file) => readFileSync(new URL('../../../src/' + file, import.meta.url), 'utf8');

	assert.match(read('site/template/aurelia/layouts/topic/edit/default.php'), /addScriptOptions\('com_kunena\.uploadOneByOne', !\$this->me->exists\(\)\)/);
	assert.match(read('media/kunena/core/js/upload.main.js'), /oneByOne: Boolean\(Joomla\.getOptions\('com_kunena\.uploadOneByOne'\)\)/);
});
