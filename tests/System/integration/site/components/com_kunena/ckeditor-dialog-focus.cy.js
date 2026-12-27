// The editor has the focus again after a dialog of CKEditor inserted its text (issue #10564): the dialogs focused the editor while
// the modal of Bootstrap was still open, which took the focus back, so after an emoticon the space key scrolled the page and the typed
// text was lost. The emoticons, the map and the video share the code; the JavaScript tests cover each of them. Nothing is posted.
describe('Kunena CKEditor: the focus after a dialog', () => {
  const base = '/index.php?option=com_kunena';
  const params = `${Cypress.expose('cmsPath')}/components/com_kunena/template/agora/config/params.ini`;
  const old = {};

  // A line of the ini file of the template Agora.
  const set = (text, name, value) => {
    const line = `${name}="${value}"`;
    const pattern = new RegExp(`^${name}=.*$`, 'm');

    return pattern.test(text) ? text.replace(pattern, line) : `${text.trimEnd()}\n${line}\n`;
  };

  before(() => {
    cy.kunena_setOption('template', 'agora').then((value) => {
      old.template = value;
    });
    cy.readFile(params).then((text) => {
      old.params = text;
      cy.writeFile(params, set(set(text, 'editorType', 'ckeditor'), 'editorButtons', ''));
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  after(() => {
    cy.then(() => {
      if (old.params !== undefined) {
        cy.writeFile(params, old.params);
      }
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
    cy.then(() => cy.kunena_setOption('template', old.template ?? null));
  });

  it('continues in the message after an emoticon, without a click', () => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.visit(`${base}&view=topic&layout=create&catid=3`);
    cy.editor_ready();

    // The cursor is between the two words.
    cy.editor_instance().then(({ editor }) => {
      editor.editing.view.focus();
      editor.model.change((writer) => {
        const paragraph = editor.model.document.getRoot().getChild(0);

        writer.insertText('beforeafter', paragraph);
        writer.setSelection(paragraph, 'before'.length);
      });
    });

    // Bootstrap ignores hide() while the modal is still opening: the emoticon is chosen when it is shown.
    cy.document().then((doc) => doc.addEventListener('shown.bs.modal', cy.stub().as('shown')));
    cy.editor_button('emoticons').click();
    cy.get('@shown').should('have.been.calledOnce');
    cy.get('.kunena-editor-dialog.show .kunena-emoticons button').first().then(($button) => {
      const code = $button.attr('title');

      cy.wrap($button).click();
      cy.get('.kunena-editor-dialog').should('not.exist');
      cy.editor_editable().should(($editable) => {
        expect($editable[0].ownerDocument.activeElement, 'the element with the focus').to.equal($editable[0]);
      });

      // A space before the code: the forum shows no emoticon right after a word. type() clicks only an element without the focus.
      cy.focused().type('typed on ');
      cy.editor_data().should('eq', `before ${code} typed on after`);
    });
  });
});
