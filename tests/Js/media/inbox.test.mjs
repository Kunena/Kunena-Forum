/**
 * The script of the inbox (src/plugins/plg_kunena_inbox/tmpl/inbox.php): its functions, taken out of the page. Run: npm run test:js
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const code = readFileSync(new URL('../../../src/plugins/plg_kunena_inbox/tmpl/inbox.php', import.meta.url), 'utf8').replace(/\r/g, '');

/** A function of the script: its code goes to the line with the brace of its own depth. */
const source = (name) => code.match(new RegExp(`^    function ${name}\\([\\s\\S]*?^    }$`, 'm'))[0];
const html = new Function(`${source('esc')}\n${source('html')}\nreturn html;`)();

test('a link in a message ends before the signs of the sentence', () => {
	const cases = {
		'See https://example.com/page.': ['https://example.com/page', '.'],
		'(https://example.com/page), yes': ['https://example.com/page', '), yes'],
		'"https://example.com/page"': ['https://example.com/page', '&quot;'],
		'<https://example.com/page>': ['https://example.com/page', '&gt;'],
		'https://en.wikipedia.org/wiki/Joomla_(CMS)': ['https://en.wikipedia.org/wiki/Joomla_(CMS)', ''],
		'https://example.com/?a=1&b=2!': ['https://example.com/?a=1&amp;b=2', '!'],
	};

	for (const [text, [address, after]] of Object.entries(cases)) {
		assert.ok(html(text).endsWith(`href="${address}">${address}</a>${after}`), `${text}: ${html(text)}`);
	}
});

test('an answer leaves the new message which is not sent yet', () => {
	assert.doesNotMatch(source('send'), /kinbox-body/);
	assert.match(source('sendNew'), /kinbox-body'[^\n]*value = ''/);
});

test('a new entry leaves the list alone while messages are ticked', () => {
	const ticked = code.match(/'kunena-inbox:new', function \(\) \{([\s\S]*?)\n {4}\}\);/)[1];
	const loads = (selected) => {
		let count = 0;

		new Function('state', 'load', ticked)({ start: 20, selected }, () => { count += 1; });

		return count;
	};

	assert.equal(loads({}), 1);
	assert.equal(loads({ m5: false }), 1);
	assert.equal(loads({ m5: true }), 0);
});
