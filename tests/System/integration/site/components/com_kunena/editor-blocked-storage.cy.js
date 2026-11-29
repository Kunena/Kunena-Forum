// A browser which blocks the data of the site (the storage of the page throws at every access) can post: the form of a new topic
// read the text which "Go to editor" copies from the storage first, and the error stopped the set up of the editor. With CKEditor
// the button "Submit" stayed disabled; with SCEditor there was no editor at all.
describe('Kunena editor: a browser which blocks the storage of the site', () => {
  const base = '/index.php?option=com_kunena';
  const blockStorage = (win) => {
    Object.defineProperty(win, 'localStorage', {
      configurable: true,
      get() {
        throw new win.DOMException('The storage is blocked', 'SecurityError');
      },
    });
  };

  beforeEach(() => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    // The debug bar of Joomla on the test site uses the storage too and throws: the test checks the editor of the forum.
    cy.on('uncaught:exception', () => false);
  });

  it('sets up CKEditor and can submit', () => {
    cy.visit(`${base}&view=topic&layout=create&catid=3`, { onBeforeLoad: blockStorage });
    cy.editor_ready();
    cy.get('#subject').type('A subject');
    cy.editor_instance().then((editor) => editor.setData('A text'));
    cy.get('#form_submit_button').should('not.be.disabled');
  });

  describe('with SCEditor', () => {
    before(() => cy.editor_useSceditor());
    after(() => cy.editor_restore());

    it('makes the editor', () => {
      cy.visit(`${base}&view=topic&layout=create&catid=3`, { onBeforeLoad: blockStorage });
      cy.get('.sceditor-container').should('exist');
    });
  });
});
