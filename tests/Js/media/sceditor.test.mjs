/**
 * The BBCode of SCEditor (src/media/kunena/core/js/dev/sceditor/bbcode.js) with the changes of Kunena: its functions, taken out of the
 * script. Run: npm run test:js
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const code = readFileSync(new URL('../../../src/media/kunena/core/js/dev/sceditor/bbcode.js', import.meta.url), 'utf8').replace(/\r/g, '');

test('a mail link with a subject stays a link', () => {
	const source = code.match(/\n\t\turl: \{[\s\S]*?format: (function \(element, content\) \{[\s\S]*?\n\t{3}\}),/)[1];
	const format = new Function('attr', 'encodeUrlBrackets', `return ${source};`)((element, name) => element[name], (url) => url);

	assert.equal(format({ href: 'mailto:a@example.org' }, 'a'), '[email="a@example.org"]a[/email]');
	assert.equal(format({ href: 'mailto:a@example.org?subject=Hello' }, 'Write'), '[url=mailto:a@example.org?subject=Hello]Write[/url]');
});
