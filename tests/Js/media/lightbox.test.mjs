/** The images over the page (src/media/kunena/core/js/lightbox.js). Run: npm run test:js */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../support/page.mjs';

const open = (more = {}) => {
	const page = openPage(`
		<a id="a" href="/a.jpg" data-kunena-lightbox="1" title="Title A" data-kunena-download="/get?id=1" data-kunena-filename="photo.jpg"><img alt="x"></a>
		<a id="a2" href="/a.jpg" data-kunena-lightbox="1">the same image</a>
		<a id="b" href="https://example.org/b.jpg" data-fancybox="1"><img alt="Alt B"></a>
		<a id="c" href="/c.jpg" data-kunena-lightbox="1"><span id="inner"></span></a>
		<a id="other" href="/other.jpg" data-kunena-lightbox="2">other message</a>`, more).run('src/media/kunena/core/js/lightbox.js');

	page.show = (id) => {
		page.byId(id).focus();
		page.byId(id).click();
		page.dialog = page.find('dialog');

		return page;
	};
	page.image = () => page.find('.kunena-lightbox__image').src;
	page.counter = () => page.find('.kunena-lightbox__counter');

	return page;
};

test('a click opens the image, with the other images of the same group once each', () => {
	const page = open().show('a');

	assert.equal(page.byId('a').clicked.defaultPrevented, true);
	assert.equal(page.dialog.open, true);
	assert.equal(page.image(), 'http://localhost/a.jpg');
	assert.equal(page.counter().textContent, 'Image 1 of 3');
	assert.equal(page.find('figcaption').textContent, 'Title A');
	assert.equal(page.find('.kunena-lightbox__previous').disabled, true);
	page.find('.kunena-lightbox__next').click();
	assert.equal(page.image(), 'https://example.org/b.jpg');
	assert.equal(page.find('figcaption').textContent, 'Alt B');
});

test('a click inside the link opens it; an image alone has no buttons to go on', () => {
	const page = open();

	page.byId('inner').click();
	assert.equal(page.image(), 'http://localhost/c.jpg');
	page.find('dialog').close();
	page.show('other');
	assert.equal(page.counter().hidden, true);
	assert.equal(page.find('.kunena-lightbox__next').hidden, true);
});

test('a click for a new tab is left to the browser', () => {
	for (const how of [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { button: 1 }]) {
		const page = open();

		page.byId('a').click(how);
		assert.equal(page.byId('a').clicked.defaultPrevented, false);
		assert.equal(page.find('dialog'), null);
	}
});

test('the keys go through the images and stop at the ends, the arrows turned round from right to left', () => {
	const page = open().show('a');

	page.press(page.dialog, 'ArrowLeft');
	assert.equal(page.image(), 'http://localhost/a.jpg');
	page.press(page.dialog, 'End');
	assert.equal(page.image(), 'http://localhost/c.jpg');
	page.press(page.dialog, 'Home');
	page.document.documentElement.setAttribute('dir', 'rtl');
	page.press(page.dialog, 'ArrowLeft');
	assert.equal(page.image(), 'https://example.org/b.jpg');
	assert.equal(page.press(page.dialog, 'Tab').defaultPrevented, false);
});

test('a swipe goes on, a short or a vertical one and the mouse do not', () => {
	const page = open().show('a');
	const swipe = (x, y, pointerType = 'touch') => {
		page.fire(page.dialog, 'pointerdown', { pointerType, clientX: 200, clientY: 200 });
		page.fire(page.dialog, 'pointerup', { pointerType, clientX: 200 + x, clientY: 200 + y });

		return page.counter().textContent;
	};

	assert.equal(swipe(-40, 0), 'Image 1 of 3');
	assert.equal(swipe(-80, 90), 'Image 1 of 3');
	assert.equal(swipe(-80, 0, 'mouse'), 'Image 1 of 3');
	assert.equal(swipe(-80, 10), 'Image 2 of 3');
	assert.equal(swipe(80, 10), 'Image 1 of 3');
});

test('a file of the site is downloaded by its name, an image of another site opens in a new tab', () => {
	const page = open().show('a');
	const link = page.find('.kunena-lightbox__download');

	assert.deepEqual([link.href, link.getAttribute('download'), link.getAttribute('target')], ['http://localhost/get?id=1', 'photo.jpg', null]);
	page.press(page.dialog, 'ArrowRight');
	assert.deepEqual([link.href, link.getAttribute('download'), link.target, link.rel], ['https://example.org/b.jpg', null, '_blank', 'noopener noreferrer']);
	page.press(page.dialog, 'ArrowLeft');
	assert.deepEqual([link.getAttribute('download'), link.getAttribute('target'), link.getAttribute('rel')], ['photo.jpg', null, null]);
});

test('an address which is no web page gets no download link', () => {
	const page = open();

	page.byId('other').setAttribute('data-kunena-download', 'javascript:alert(1)');
	page.show('other');
	assert.equal(page.find('.kunena-lightbox__download').hidden, true);
});

test('a click beside the image closes it, one on the image does not; the focus goes back to the link', () => {
	const page = open().show('b');

	page.find('.kunena-lightbox__image').click();
	assert.equal(page.dialog.open, true);
	page.find('.kunena-lightbox__close').focus();
	page.find('figure').click();
	assert.equal(page.dialog.open, false);
	assert.equal(page.document.activeElement, page.byId('b'));
	assert.equal(page.document.documentElement.classList.contains('kunena-lightbox-open'), false);
});

test('an image which cannot be loaded says so, the next one starts again', () => {
	const page = open().show('a');
	const image = page.find('.kunena-lightbox__image');
	const status = page.find('.kunena-lightbox__status');

	image.onerror();
	assert.equal(status.textContent, 'The image could not be loaded.');
	page.press(page.dialog, 'ArrowRight');
	assert.equal(page.dialog.classList.contains('is-error'), false);
	image.onload();
	assert.equal(status.textContent, '');
});
