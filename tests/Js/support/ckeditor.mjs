/**
 * A stand-in of CKEditor 5 for the tests of our own source (editor/ckeditor5/src): the package is not in the checkout (the build gets
 * it), and what is tested is what our code asks of the editor. The text of this editor is one string; the BBCode itself is tested in
 * ckeditor5/bbcode.test.mjs.
 *
 * Import this file before a file of editor/ckeditor5/src (with a dynamic import), and give it a page with usePage().
 */

import { registerHooks } from 'node:module';
import { readFileSync } from 'node:fs';

/** The names which the source imports: every one of them is there, a name without a class of its own is an empty plugin. */
const source = readFileSync(new URL('../../../editor/ckeditor5/src/kunena-editor.js', import.meta.url), 'utf8');
const names = /import \{([^}]+)\} from 'ckeditor5'/.exec(source)[1].split(',').map((name) => name.trim()).filter(Boolean);

/** An object with the events of CKEditor. */
class Emitter {
	constructor() {
		this.listeners = {};
	}

	on(name, callback) {
		(this.listeners[name] ??= []).push(callback);
	}

	fire(name, ...data) {
		const event = { stopped: false, stop() { this.stopped = true; } };

		for (const callback of this.listeners[name] ?? []) {
			callback(event, ...data);

			if (event.stopped) {
				break;
			}
		}

		return event;
	}
}

class Plugin {
	constructor(editor) {
		this.editor = editor;
	}
}

class ButtonView extends Emitter {
	set(values) {
		Object.assign(this, values);
	}

	extendTemplate(template) {
		this.template = template;
	}
}

/** A command or the plugin of the source view: only what our code uses. */
class Command extends Emitter {
	constructor() {
		super();
		this.disabledBy = new Set();
	}

	forceDisabled(id) { this.disabledBy.add(id); }

	clearForceDisabled(id) { this.disabledBy.delete(id); }
}

class ClassicEditor {
	static created = [];

	static async create(element, config) {
		const editor = new ClassicEditor(element, config);

		ClassicEditor.created.push(editor);

		return editor;
	}

	constructor(element, config) {
		const pluginNames = new Set(config.plugins.map((plugin) => plugin.name));
		const pluginObjects = { ClipboardPipeline: new Emitter(), SourceEditing: { isSourceEditingMode: false, updates: 0, updateEditorData() { this.updates++; } } };
		const factory = new Map();

		this.config = config;
		this.text = element.value;
		this.focused = 0;
		this.data = {};
		this.commands = new Map([['bold', new Command()], ...(pluginNames.has('Mention') ? [['mention', new Command()]] : [])]);
		this.plugins = { has: (name) => pluginNames.has(name), get: (name) => pluginObjects[name] };
		this.editing = { view: { focus: () => { this.focused++; }, document: new Emitter() } };
		this.selected = '';
		this.model = {
			document: Object.assign(new Emitter(), {
				selection: { getRanges: () => [{ getItems: () => [{ is: (type) => type === '$textProxy', data: this.selected }, { is: () => false }] }] },
			}),
			change: (callback) => callback({ createText: (text) => text }),
			insertContent: (text, at) => {
				this.insertedAt = at;
				this.write(this.text + text);
			},
		};
		this.ui = { componentFactory: { add: (name, create) => factory.set(name, create) } };

		for (const PluginOfKunena of config.plugins.filter((plugin) => plugin.prototype instanceof Plugin && plugin.prototype.init)) {
			new PluginOfKunena(this).init();
		}

		this.button = (name) => this.ui.view.toolbar.items.find((view) => view.kunenaName === name);
		this.ui.view = { toolbar: { items: config.toolbar.items.filter((name) => factory.has(name)).map((name) => factory.get(name)()) } };
	}

	/** The text changes, as it does when somebody types. */
	write(text) {
		this.text = text;
		this.model.document.fire('change:data');
	}

	getData() { return this.text; }

	setData(text) { this.write(text); }
}

class HtmlDataProcessor {
	toView(html) { return html; }

	toData(html) { return html; }
}

globalThis.kunenaTestCKEditor = {
	...Object.fromEntries(names.map((name) => [name, { [name]: class {} }[name]])),
	Plugin, ButtonView, ClassicEditor, HtmlDataProcessor,
};

registerHooks({
	resolve: (specifier, context, next) => (specifier === 'ckeditor5' ? { url: 'test:ckeditor5', format: 'module', shortCircuit: true } : next(specifier, context)),
	load: (url, context, next) => (url === 'test:ckeditor5' ? {
		format: 'module', shortCircuit: true,
		source: names.map((name) => `export const ${name} = globalThis.kunenaTestCKEditor.${name};`).join('\n'),
	} : next(url, context)),
});

export { ClassicEditor };

/** The page in which the source runs: an ES module has the names of the process, not those of a context. */
export const usePage = (page) => {
	Object.assign(globalThis, { window: page.window, document: page.document, setTimeout: page.window.setTimeout });

	return page;
};
