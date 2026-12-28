// The editor of a topic in the backend: its dialogs are modals of Bootstrap, which the administration did not load, so the buttons did nothing.
describe('Kunena backend: the dialogs of the topic editor', () => {
  it('opens the dialog of the emoticons', () => {
    cy.doAdministratorLogin();
    cy.task('queryDB', 'SELECT id FROM #__kunena_topics WHERE moved_id = 0 AND hold = 0 ORDER BY id LIMIT 1').then((rows) => {
      cy.visit(`/administrator/index.php?option=com_kunena&view=topic&layout=edit&id=${rows[0].id}`);
    });
    cy.get('.ck-toolbar button[data-cke-tooltip-text]').should('have.length.greaterThan', 5);
    cy.get('.ck-toolbar button[data-cke-tooltip-text*="moticon"]').first().click({ force: true });
    cy.get('.kunena-editor-dialog.show').should('be.visible');
  });
});
