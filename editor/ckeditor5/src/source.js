/**
 * Kunena Component
 *
 * The source view of CKEditor 5 (the BBCode as text): what our buttons and scripts write goes into its text field. The model of the
 * editor is hidden then and gets the text of the field when the view is left or the form is sent: a file, an emoticon or a tag which
 * was written into the model was never seen, and lost.
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 */

/** The text field of the source view, or null when the editor shows the formatted text. */
export function sourceArea(editor) {
	if (!editor.plugins.has('SourceEditing') || !editor.plugins.get('SourceEditing').isSourceEditingMode) {
		return null;
	}

	return editor.ui.view.element?.querySelector('.ck-source-editing-area textarea') ?? null;
}

/**
 * Change the text of the source view.
 *
 * @param {object} editor The editor.
 * @param {function(string, number, number): {value: string, start: number, end: number}} edit The text and the selection, before and after.
 * @return {boolean} False when the editor does not show the source: nothing was done.
 */
export function editSource(editor, edit) {
	const area = sourceArea(editor);

	if (!area) {
		return false;
	}

	const { value, start, end } = edit(area.value, area.selectionStart, area.selectionEnd);

	area.value = value;
	// CKEditor takes the text over from this event.
	area.dispatchEvent(new window.Event('input', { bubbles: true }));
	area.focus();
	area.setSelectionRange(start, end);

	return true;
}

/** Put a text in the place of the selection of the source view. */
export function insertIntoSource(editor, text) {
	return editSource(editor, (value, start, end) => ({
		value: value.slice(0, start) + text + value.slice(end), start: start + text.length, end: start + text.length,
	}));
}
