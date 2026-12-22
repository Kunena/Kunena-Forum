/**
 * Kunena Component
 *
 * Every JavaScript file of Kunena can be read by the browser (or by Node, for the tools): a file with one mistake does nothing at
 * all, and no PHP test sees it (the suggestions of user names in the search of 7.1.2).
 *
 * Run: node --test tests/Js
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { readdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';
import { Script } from 'node:vm';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');

const files = [
	...readdirSync(root).filter((name) => /\.[cm]?js$/.test(name)),
	...['src', 'editor', 'tests', 'factory'].flatMap((folder) => readdirSync(join(root, folder), { recursive: true })
		.map((name) => join(folder, name))
		.filter((name) => /\.[cm]?js$/.test(name) && !/[\\/]node_modules[\\/]/.test(name)
			// The folder with the screenshots of a failed spec has the name of the spec.
			&& !/^tests[\\/]System[\\/]output[\\/]/.test(name))),
];

// A module is checked by Node itself (one process for a file), a script here: that takes a second for all of them.
const isModule = (name, source) => name.endsWith('.mjs') || /^(import|export)\s/m.test(source);

test('the scripts have no syntax error', () => {
	const wrong = [];
	let scripts = 0;

	for (const name of files) {
		const source = readFileSync(join(root, name), 'utf8');

		if (isModule(name, source)) {
			continue;
		}

		scripts++;

		try {
			new Script(source.replace(/^#!.*/, ''), { filename: name });
		} catch (error) {
			wrong.push(error.stack.split('\n').slice(0, 5).join('\n'));
		}
	}

	assert.ok(scripts > 100, `${scripts} scripts found`);
	assert.deepEqual(wrong, []);
});

test('the modules have no syntax error', async () => {
	const modules = files.filter((name) => isModule(name, readFileSync(join(root, name), 'utf8')));
	const check = promisify(execFile);
	const wrong = [];

	assert.ok(modules.length > 10, `${modules.length} modules found`);

	await Promise.all(Array.from({ length: 4 }, async () => {
		while (modules.length) {
			await check(process.execPath, ['--check', join(root, modules.pop())]).catch((error) => wrong.push(error.stderr));
		}
	}));

	assert.deepEqual(wrong, []);
});
