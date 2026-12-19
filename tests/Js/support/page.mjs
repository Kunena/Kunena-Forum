/**
 * A page of the forum for a test of its scripts: its HTML (dom.mjs), the options and the texts of Joomla, a server and a clock of the
 * test. Nothing runs by itself: the test moves the clock and answers the requests.
 *
 *   const page = openPage('<input id="a">', {options: {...}, server: (request) => answer});
 *   page.run('src/media/kunena/core/js/poll.js');
 *   await page.wait(500);
 */

import { readFileSync } from 'node:fs';
import { createContext, Script } from 'node:vm';
import { classes, Document, Event, EventTarget } from './dom.mjs';

const root = new URL('../../../', import.meta.url);
const scripts = new Map();

const compile = (file) => {
	if (!scripts.has(file)) {
		scripts.set(file, new Script(readFileSync(new URL(file, root), 'utf8'), { filename: file }));
	}

	return scripts.get(file);
};

/** The storage of the browser; a blocked one throws at every access. */
const createStorage = (values, blocked) => {
	const map = new Map(Object.entries(values));
	const guard = (action) => (...args) => {
		if (blocked) {
			throw new Error('The storage is blocked.');
		}

		return action(...args);
	};

	return {
		getItem: guard((key) => map.get(key) ?? null),
		setItem: guard((key, value) => { map.set(key, String(value)); }),
		removeItem: guard((key) => { map.delete(key); }),
		key: guard((index) => [...map.keys()][index] ?? null),
		get length() { return map.size; },
		values: () => Object.fromEntries(map),
	};
};

/** The address of the page: a script goes to another one with href. */
class Location {
	constructor(url) {
		this.url = new URL(url);
		this.visited = [];
	}

	get href() { return this.url.href; }

	set href(url) {
		this.url = new URL(url, this.url);
		this.visited.push(this.url.href);
	}

	get hostname() { return this.url.hostname; }

	get origin() { return this.url.origin; }

	get pathname() { return this.url.pathname; }

	get search() { return this.url.search; }

	get hash() { return this.url.hash; }

	set hash(hash) { this.url.hash = hash; }

	reload() { this.visited.push('reload'); }

	toString() { return this.url.href; }
}

/** Lets every promise which can go on do so. */
export const settle = async () => {
	for (let i = 0; i < 4; i++) {
		await new Promise(setImmediate);
	}
};

/** An answer which comes when the test says so: {answer (a promise), send(value)}. */
export const lateAnswer = () => {
	let send;
	const answer = new Promise((resolve) => { send = resolve; });

	return { answer, send };
};

export function openPage(html, { options = {}, texts = {}, url = 'http://localhost/forum', stored = {}, blocked = false, globals = {}, server = () => ({}) } = {}) {
	const document = new Document(html);
	const window = new EventTarget();
	const location = new Location(url);
	const timers = new Map();
	const requests = [];
	let now = 0;
	let timer = 0;

	const later = (callback, delay = 0, every = 0) => {
		timers.set(++timer, { callback, at: now + Number(delay || 0), every });

		return timer;
	};
	const page = {
		document,
		window,
		location,
		requests,
		localStorage: createStorage(stored, blocked),
		sessionStorage: createStorage(stored, blocked),
		/** The answer to the next questions (window.confirm()), and the questions. */
		confirms: true,
		questions: [],
		history: [],
		byId: (id) => document.getElementById(id),
		find: (selector) => document.querySelector(selector),
		all: (selector) => document.querySelectorAll(selector),
		texts: (selector) => document.querySelectorAll(selector).map((element) => element.textContent.trim()),
		visible: (element) => element.getClientRects().length > 0,
		/** Runs a script of the checkout in the page. */
		run(file) {
			compile(file).runInContext(context);

			return page;
		},
		/** More names for the scripts (a class of the browser which the page does not have), and the value of a name. */
		context(names) {
			Object.assign(context, names);

			return page;
		},
		global: (name) => context[name],
		/** The page is ready: the scripts which wait for it start. */
		loaded() {
			document.dispatchEvent(new Event('DOMContentLoaded', { bubbles: true }));

			return page;
		},
		/** Time passes: the timers which are due run in their order. */
		async wait(milliseconds) {
			const end = now + milliseconds;

			await settle();

			for (;;) {
				const [id, next] = [...timers].filter(([, one]) => one.at <= end).sort((a, b) => a[1].at - b[1].at || a[0] - b[0])[0] ?? [];

				if (!next) {
					break;
				}

				now = Math.max(now, next.at);

				if (next.every) {
					next.at += next.every;
				} else {
					timers.delete(id);
				}

				next.callback();
				await settle();
			}

			now = end;
		},
		/** A text is typed into a field. */
		type(element, text) {
			element.focus();
			element.value = text;
			page.fire(element, 'input');
		},
		choose(select, value) {
			select.value = value;
			page.fire(select, 'change');
		},
		/** A key is pressed: the event says whether the browser still does its own work. */
		press: (element, key, more = {}) => page.fire(element, 'keydown', { key, ...more }),
		fire(target, type, more = {}) {
			const event = new Event(type, { bubbles: true, cancelable: true, ...more });

			target.dispatchEvent(event);

			return event;
		},
		/** The tab goes to the background, or comes back. */
		hide(hidden) {
			document.hidden = hidden;
			page.fire(document, 'visibilitychange');
		},
	};

	/**
	 * A request: the server of the test gives the answer (an object, a text, or a promise of one: a late answer). A number is the status
	 * of a failed request, an Error a network which fails.
	 */
	const fetch = (address, init = {}) => new Promise((resolve, reject) => {
		const target = new URL(String(address), location.href);
		const request = {
			url: target.href, path: target.pathname, query: Object.fromEntries(target.searchParams),
			headers: init.headers ?? {}, fields: [...(init.body ?? [])], method: init.method ?? 'GET',
		};

		requests.push(request);
		init.signal?.addEventListener('abort', () => reject(Object.assign(new Error('aborted'), { name: 'AbortError' })));
		Promise.resolve(server(request)).then((answer) => {
			if (answer instanceof Error) {
				throw answer;
			}

			const status = typeof answer === 'number' ? answer : answer?.status ?? 200;

			resolve({
				ok: status < 400,
				status,
				statusText: '',
				json: async () => (typeof answer === 'string' ? JSON.parse(answer) : answer),
				// {body: a promise}: the headers are there, the text comes later.
				text: async () => String(await (answer?.body ?? answer)),
			});
		}).catch(reject);
	});

	document.defaultView = window;
	document.baseURI = location.href;
	Object.assign(window, {
		localStorage: page.localStorage,
		sessionStorage: page.sessionStorage,
		location,
		scrollY: 0,
		history: { pushState: (state, title, to) => page.history.push(String(to)), back: () => page.history.push('back') },
		confirm: (question) => {
			page.questions.push(question);

			return page.confirms;
		},
		matchMedia: () => Object.assign(new EventTarget(), { matches: true }),
		setTimeout: later,
		setInterval: (callback, delay) => later(callback, delay, delay),
		clearTimeout: (id) => timers.delete(id),
		requestAnimationFrame: (callback) => later(callback),
		Joomla: { Text: { _: (key, fallback) => texts[key] ?? fallback ?? key }, getOptions: (key, fallback) => options[key] ?? fallback },
		fetch,
		document,
		...globals,
	});

	const context = createContext(Object.assign(Object.create(null), classes, {
		URL,
		URLSearchParams,
		AbortController,
		Image: class {},
		CSS: { escape: (text) => String(text).replace(/[^\w-]/g, '\\$&') },
		Date: class extends Date {
			static now() { return now; }
		},
		getComputedStyle: (element) => ({
			display: element.style.display || (element.hidden ? 'none' : 'block'),
			direction: document.documentElement.getAttribute('dir') ?? 'ltr',
			position: 'static',
			getPropertyValue: () => '',
		}),
		console: { error() {}, log() {} },
		window,
	}));

	// A name of the window is a name of the script too (window.sceditor and sceditor), also one which is set later. A name which the
	// window does not have is not defined in the script.
	['localStorage', 'sessionStorage', 'location', 'setTimeout', 'clearTimeout', 'fetch', 'document', 'Joomla', 'bootstrap', 'KunenaEditor', 'KunenaUploader',
		'sceditor', 'alert', 'kunena_url_ajax'].forEach((name) => {
		Object.defineProperty(context, name, { get: () => window[name], configurable: true });
	});

	return page;
}
